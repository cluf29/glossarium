<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use OCA\Glossarium\Db\Progress;
use OCA\Glossarium\Db\ProgressMapper;
use OCA\Glossarium\Db\Word;

/**
 * Per-lesson and overall progress synthesis, plus the home screen summary.
 * Only words of lessons still accessible to the user are counted.
 */
class ProgressService {
	public function __construct(
		private readonly LibraryService $libraryService,
		private readonly ProgressMapper $progressMapper,
		private readonly SrsScheduler $srsScheduler,
		private readonly SessionService $sessionService,
		private readonly ExamService $examService,
		private readonly GamificationService $gamificationService,
	) {
	}

	/**
	 * @return array{lessons: list<array<string, mixed>>, totals: array<string, mixed>}
	 */
	public function getProgress(string $userId, ?string $today = null): array {
		$today ??= $this->srsScheduler->today();
		$library = $this->libraryService->getAccessibleLibrary($userId);
		$progressByWord = $this->indexProgress($this->progressMapper->findByUser($userId));
		$examStatuses = $this->examService->getExamStatuses($userId, $library, $progressByWord, $today);

		$lessons = [];
		$totals = [
			'total' => 0,
			'seen' => 0,
			'dueToday' => 0,
			'mastered' => 0,
			'byBox' => $this->emptyByBox(),
		];

		foreach ($library['lessons'] as $lesson) {
			$lessonId = (int)$lesson->getId();
			$words = $library['wordsByLesson'][$lessonId] ?? [];
			$summary = $this->summarizeWords($words, $progressByWord, $today);
			$role = $lesson->getOwnerUserId() === $userId ? LessonService::ROLE_OWNER : LessonService::ROLE_SHARED;
			$lessons[] = array_merge([
				'lessonId' => $lessonId,
				'title' => $lesson->getTitle(),
				'role' => $role,
			], $summary, [
				'exam' => $examStatuses[$lessonId] ?? [],
			]);

			$totals['total'] += $summary['total'];
			$totals['seen'] += $summary['seen'];
			$totals['dueToday'] += $summary['dueToday'];
			$totals['mastered'] += $summary['mastered'];
			foreach ($summary['byBox'] as $box => $count) {
				$totals['byBox'][$box] += $count;
			}
		}

		return [
			'lessons' => $lessons,
			'totals' => $totals,
		];
	}

	/**
	 * Home screen summary: due today, new words available in the current
	 * open lesson, current lesson (seen/total), totals, any open daily
	 * session, the first ready exam, the exam gate and the gamification
	 * snapshot.
	 *
	 * @return array<string, mixed>
	 */
	public function getHome(string $userId, ?string $today = null): array {
		$today ??= $this->srsScheduler->today();
		$library = $this->libraryService->getAccessibleLibrary($userId);
		$progressByWord = $this->indexProgress($this->progressMapper->findByUser($userId));
		$examStatuses = $this->examService->getExamStatuses($userId, $library, $progressByWord, $today);

		$dueToday = 0;
		$seenTotal = 0;
		$mastered = 0;
		$wordsTotal = 0;
		$byBox = $this->emptyByBox();
		$currentLesson = null;
		$newAvailable = 0;

		foreach ($library['lessons'] as $lesson) {
			$lessonId = (int)$lesson->getId();
			$words = $library['wordsByLesson'][$lessonId] ?? [];
			$locked = (bool)($examStatuses[$lessonId]['locked'] ?? false);
			$wordsTotal += count($words);
			$lessonSeen = 0;
			foreach ($words as $word) {
				$progress = $progressByWord[(int)$word->getId()] ?? null;
				if ($progress === null) {
					continue;
				}
				$lessonSeen++;
				$seenTotal++;
				$box = $progress->getBox();
				if (isset($byBox[$box])) {
					$byBox[$box]++;
				}
				if ($box === SrsScheduler::BOX_COUNT) {
					$mastered++;
				}
				if ($this->srsScheduler->isDue((string)$progress->getDueDate(), $today)) {
					$dueToday++;
				}
			}

			if ($currentLesson === null && !$locked && $lessonSeen < count($words)) {
				$role = $lesson->getOwnerUserId() === $userId ? LessonService::ROLE_OWNER : LessonService::ROLE_SHARED;
				$currentLesson = [
					'id' => $lessonId,
					'title' => $lesson->getTitle(),
					'role' => $role,
					'seen' => $lessonSeen,
					'total' => count($words),
				];
				$newAvailable = count($words) - $lessonSeen;
			}
		}

		$openSession = $this->sessionService->getOpenSessionState($userId);

		$gate = null;
		foreach ($library['lessons'] as $lesson) {
			$lessonId = (int)$lesson->getId();
			$status = $examStatuses[$lessonId] ?? null;
			if ($status === null) {
				continue;
			}
			if (($status['unlocked'] ?? false) !== true) {
				continue;
			}
			if (($status['locked'] ?? false) === true) {
				continue;
			}
			if (($status['validated'] ?? false) !== false) {
				continue;
			}
			$canRetry = (bool)($status['canRetry'] ?? false);
			$retryFrom = null;
			if (!$canRetry) {
				$retryFrom = (string)($status['retryFrom'] ?? $this->srsScheduler->addDays($today, 1));
			}
			$gate = [
				'lessonId' => $lessonId,
				'title' => (string)$lesson->getTitle(),
				'open' => (bool)($status['open'] ?? false),
				'canRetry' => $canRetry,
				'retryFrom' => $retryFrom,
			];
			break;
		}

		$examReady = null;
		foreach ($library['lessons'] as $lesson) {
			$lessonId = (int)$lesson->getId();
			$status = $examStatuses[$lessonId] ?? null;
			if ($status === null) {
				continue;
			}
			if (($status['unlocked'] ?? false) !== true) {
				continue;
			}
			if (($status['locked'] ?? false) === true) {
				continue;
			}
			if (($status['validated'] ?? false) !== false) {
				continue;
			}
			if (($status['canRetry'] ?? false) !== true) {
				continue;
			}
			$examReady = [
				'lessonId' => $lessonId,
				'title' => (string)$lesson->getTitle(),
				'open' => (bool)($status['open'] ?? false),
			];
			break;
		}

		return [
			'dueToday' => $dueToday,
			'newAvailable' => $newAvailable,
			'currentLesson' => $currentLesson,
			'totals' => [
				'lessons' => count($library['lessons']),
				'words' => $wordsTotal,
				'seen' => $seenTotal,
				'dueToday' => $dueToday,
				'mastered' => $mastered,
				'byBox' => $byBox,
			],
			'openSession' => $openSession,
			'upToDate' => $dueToday === 0 && $newAvailable === 0,
			'examReady' => $examReady,
			'gate' => $gate,
			'gamification' => $this->gamificationService->getSnapshot($userId, $today),
		];
	}

	/**
	 * @param Word[] $words
	 * @param array<int, Progress> $progressByWord
	 * @return array{total: int, seen: int, dueToday: int, mastered: int, byBox: array<int, int>}
	 */
	private function summarizeWords(array $words, array $progressByWord, string $today): array {
		$seen = 0;
		$dueToday = 0;
		$mastered = 0;
		$byBox = $this->emptyByBox();

		foreach ($words as $word) {
			$progress = $progressByWord[(int)$word->getId()] ?? null;
			if ($progress === null) {
				continue;
			}
			$seen++;
			$box = $progress->getBox();
			if (isset($byBox[$box])) {
				$byBox[$box]++;
			}
			if ($box === SrsScheduler::BOX_COUNT) {
				$mastered++;
			}
			if ($this->srsScheduler->isDue((string)$progress->getDueDate(), $today)) {
				$dueToday++;
			}
		}

		return [
			'total' => count($words),
			'seen' => $seen,
			'dueToday' => $dueToday,
			'mastered' => $mastered,
			'byBox' => $byBox,
		];
	}

	/**
	 * @return array<int, int>
	 */
	private function emptyByBox(): array {
		return [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
	}

	/**
	 * @param Progress[] $rows
	 * @return array<int, Progress>
	 */
	private function indexProgress(array $rows): array {
		$map = [];
		foreach ($rows as $progress) {
			$map[(int)$progress->getWordId()] = $progress;
		}
		return $map;
	}
}
