<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use DateTime;
use DateTimeZone;
use OCA\Glossarium\Db\Lesson;
use OCA\Glossarium\Db\Progress;
use OCA\Glossarium\Db\ProgressMapper;
use OCA\Glossarium\Db\Session;
use OCA\Glossarium\Db\SessionMapper;
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\ValidationException;

/**
 * Lesson exam lifecycle and derived exam status.
 *
 * An exam is a session of kind `exam` attached to a lesson. It is unlocked
 * once every word of the lesson has been seen, uses ExamComposer for its
 * queue, and may be retried the next local day after a failure. Validation is
 * derived from finished passing exam sessions, never stored on the lesson.
 */
class ExamService {
	public function __construct(
		private readonly SessionMapper $sessionMapper,
		private readonly ProgressMapper $progressMapper,
		private readonly LibraryService $libraryService,
		private readonly SessionService $sessionService,
		private readonly ExamComposer $examComposer,
		private readonly SrsScheduler $srsScheduler,
	) {
	}

	/**
	 * Creates a new exam attempt for the lesson or resumes its open attempt.
	 * Refuses an empty lesson, a lesson whose words have not all been seen,
	 * and a new attempt on the same local day after a failure.
	 *
	 * @return array{sessionId: int, lessonId: int, lessonTitle: string, question: ?array<string, mixed>, exam: array{passPercent: int, required: int, total: int}}
	 * @throws NotFoundException when the lesson does not exist or is not accessible
	 * @throws ValidationException when the lesson cannot be examined (yet)
	 */
	public function startExam(string $userId, int $lessonId, ?string $today = null): array {
		$today ??= $this->srsScheduler->today();
		$library = $this->libraryService->getAccessibleLibrary($userId);
		$lesson = $this->findLesson($library['lessons'], $lessonId);
		$words = $library['wordsByLesson'][$lessonId] ?? [];
		if ($words === []) {
			throw new ValidationException('Cette leçon est vide');
		}

		$finishedExams = $this->sessionMapper->findFinishedExamsByUser($userId);
		$lockedLessonIds = ExamGate::lockedLessonIds(
			$library['lessons'],
			$library['wordsByLesson'],
			ExamGate::validatedLessonIds($finishedExams),
		);
		if (($lockedLessonIds[$lessonId] ?? false) === true) {
			throw new ValidationException('Réussis d\'abord l\'examen de la leçon précédente');
		}

		$progressByWord = $this->indexProgress($this->progressMapper->findByUser($userId));
		$seen = 0;
		foreach ($words as $word) {
			if (isset($progressByWord[(int)$word->getId()])) {
				$seen++;
			}
		}
		if ($seen < count($words)) {
			throw new ValidationException('Découvre d\'abord tous les mots de la leçon');
		}

		$open = $this->sessionMapper->findOpenExamByUserAndLesson($userId, $lessonId);
		if ($open !== null) {
			$state = $this->sessionService->getSession($userId, (int)$open->getId(), $today);
			if (($state['finished'] ?? false) === false && ($state['question'] ?? null) !== null) {
				return $this->startResponse(
					(int)$open->getId(),
					$lesson,
					$state['question'],
					(int)($state['total'] ?? 0),
				);
			}
		}

		$lastFinished = $this->lastFinishedExamForLesson($finishedExams, $lessonId);
		if (
			$lastFinished !== null
			&& (int)($lastFinished->getPassed() ?? 0) !== 1
			&& $lastFinished->getFinishedAt() !== null
			&& $this->srsScheduler->localDate($lastFinished->getFinishedAt()) === $today
		) {
			throw new ValidationException('Tu as déjà passé cet examen aujourd\'hui. Réessaie demain.');
		}

		$queue = $this->examComposer->compose($words);
		$session = new Session();
		$session->setUserId($userId);
		$session->setKind(Session::KIND_EXAM);
		$session->setLessonId($lessonId);
		$session->setStartedAt($this->now());
		$session->setFinishedAt(null);
		$session->setQueue($queue);
		$session = $this->sessionMapper->insert($session);
		$sessionId = (int)$session->getId();

		$state = $this->sessionService->getSession($userId, $sessionId, $today);
		return $this->startResponse(
			$sessionId,
			$lesson,
			$state['question'] ?? null,
			(int)($state['total'] ?? count($queue)),
		);
	}

	/**
	 * Derived exam status for every accessible lesson, keyed by lesson id.
	 *
	 * @param array{lessons: list<Lesson>, wordsByLesson: array<int, list<Word>>} $library
	 * @param array<int, Progress> $progressByWord
	 * @return array<int, array<string, mixed>>
	 */
	public function getExamStatuses(
		string $userId,
		array $library,
		array $progressByWord,
		?string $today = null,
	): array {
		$today ??= $this->srsScheduler->today();
		$sessionsByLesson = [];
		$allSessions = [];
		foreach ($this->sessionMapper->findByUserAndKind($userId, Session::KIND_EXAM) as $session) {
			$allSessions[] = $session;
			$lessonId = $session->getLessonId();
			if ($lessonId === null) {
				continue;
			}
			$sessionsByLesson[(int)$lessonId][] = $session;
		}
		$lockedLessonIds = ExamGate::lockedLessonIds(
			$library['lessons'],
			$library['wordsByLesson'],
			ExamGate::validatedLessonIds($allSessions),
		);

		$statuses = [];
		foreach ($library['lessons'] as $lesson) {
			$lessonId = (int)$lesson->getId();
			$words = $library['wordsByLesson'][$lessonId] ?? [];
			$total = count($words);
			$seen = 0;
			foreach ($words as $word) {
				if (isset($progressByWord[(int)$word->getId()])) {
					$seen++;
				}
			}
			$unlocked = $total > 0 && $seen === $total;

			$open = false;
			$finished = [];
			foreach ($sessionsByLesson[$lessonId] ?? [] as $session) {
				if ($session->getFinishedAt() === null) {
					$open = true;
					continue;
				}
				$finished[] = $session;
			}
			usort($finished, static function (Session $a, Session $b): int {
				return [
					$a->getFinishedAt()?->getTimestamp() ?? 0,
					(int)$a->getId(),
				] <=> [
					$b->getFinishedAt()?->getTimestamp() ?? 0,
					(int)$b->getId(),
				];
			});

			$validated = false;
			$validatedAt = null;
			$bestPercent = null;
			$lastPercent = null;
			$lastAttemptAt = null;
			foreach ($finished as $session) {
				$percent = $this->examComposer->percent(
					(int)($session->getScoreCorrect() ?? 0),
					(int)($session->getScoreTotal() ?? 0),
				);
				$at = $session->getFinishedAt()?->format(DateTime::ATOM);
				$bestPercent = $bestPercent === null ? $percent : max($bestPercent, $percent);
				$lastPercent = $percent;
				$lastAttemptAt = $at;
				if (!$validated && (int)($session->getPassed() ?? 0) === 1) {
					$validated = true;
					$validatedAt = $at;
				}
			}

			$last = $finished !== [] ? $finished[count($finished) - 1] : null;
			$locked = $lockedLessonIds[$lessonId] ?? false;
			$failedToday = $last !== null
				&& (int)($last->getPassed() ?? 0) !== 1
				&& $last->getFinishedAt() !== null
				&& $this->srsScheduler->localDate($last->getFinishedAt()) === $today;
			$canRetry = $unlocked && !$locked && !$failedToday;
			$retryFrom = null;
			if (!$canRetry && $unlocked && !$locked) {
				$retryFrom = $this->srsScheduler->addDays($today, 1);
			}

			$statuses[$lessonId] = [
				'unlocked' => $unlocked,
				'locked' => $locked,
				'open' => $open,
				'validated' => $validated,
				'validatedAt' => $validatedAt,
				'attempts' => count($finished),
				'lastPercent' => $lastPercent,
				'lastAttemptAt' => $lastAttemptAt,
				'bestPercent' => $bestPercent,
				'canRetry' => $canRetry,
				'retryFrom' => $retryFrom,
				'required' => $this->examComposer->requiredCorrect($total),
				'passPercent' => ExamComposer::PASS_PERCENT,
			];
		}
		return $statuses;
	}

	/**
	 * @param array{lessons: list<Lesson>, wordsByLesson: array<int, list<Word>>} $library
	 * @throws NotFoundException
	 */
	private function findLesson(array $lessons, int $lessonId): Lesson {
		foreach ($lessons as $lesson) {
			if ((int)$lesson->getId() === $lessonId) {
				return $lesson;
			}
		}
		throw new NotFoundException('Leçon introuvable');
	}

	/**
	 * @param Session[] $sessions finished exam sessions of the user
	 */
	private function lastFinishedExamForLesson(array $sessions, int $lessonId): ?Session {
		$finished = [];
		foreach ($sessions as $session) {
			if ($session->getFinishedAt() === null) {
				continue;
			}
			if ((int)$session->getLessonId() !== $lessonId) {
				continue;
			}
			$finished[] = $session;
		}
		if ($finished === []) {
			return null;
		}
		usort($finished, static function (Session $a, Session $b): int {
			return [
				$a->getFinishedAt()?->getTimestamp() ?? 0,
				(int)$a->getId(),
			] <=> [
				$b->getFinishedAt()?->getTimestamp() ?? 0,
				(int)$b->getId(),
			];
		});
		return $finished[count($finished) - 1];
	}

	/**
	 * @return array{sessionId: int, lessonId: int, lessonTitle: string, question: ?array<string, mixed>, exam: array{passPercent: int, required: int, total: int}}
	 */
	private function startResponse(int $sessionId, Lesson $lesson, ?array $question, int $total): array {
		return [
			'sessionId' => $sessionId,
			'lessonId' => (int)$lesson->getId(),
			'lessonTitle' => (string)$lesson->getTitle(),
			'question' => $question,
			'exam' => [
				'passPercent' => ExamComposer::PASS_PERCENT,
				'required' => $this->examComposer->requiredCorrect($total),
				'total' => $total,
			],
		];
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

	private function now(): DateTime {
		return new DateTime('now', new DateTimeZone('UTC'));
	}
}
