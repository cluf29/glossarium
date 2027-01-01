<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use OCA\Glossarium\Db\Lesson;
use OCA\Glossarium\Db\Progress;
use OCA\Glossarium\Db\Word;

/**
 * Composes a quiz session queue: due words first (most overdue first, cap 10,
 * from every lesson even locked ones), then new words from the current open
 * lesson of each language pair (cap 8), total budget 15 questions (retries
 * excluded). A lesson is open for new words once all previous lessons of its
 * pair are validated by a passed exam. An empty result means "nothing to do".
 */
class QuizComposer {
	public const SESSION_SIZE = 15;
	public const MAX_DUE = 10;
	public const MAX_NEW = 8;

	public function __construct(
		private readonly ExerciseSelector $exerciseSelector,
		private readonly SrsScheduler $srsScheduler,
	) {
	}

	/**
	 * @param Lesson[] $lessons accessible lessons
	 * @param array<int, Word[]> $wordsByLesson lesson id => words (sort_order then id)
	 * @param array<int, Progress> $progressByWord word id => progress (absent = never seen)
	 * @param string $today local date YYYY-MM-DD
	 * @param array<int, true> $validatedLessonIds lessons validated by a passed exam
	 * @return list<array{word_id: int, exercise: string, option_ids?: list<int>, is_retry: bool}>
	 */
	public function compose(
		array $lessons,
		array $wordsByLesson,
		array $progressByWord,
		string $today,
		array $validatedLessonIds = [],
	): array {
		$orderedLessons = array_values($lessons);
		usort($orderedLessons, static function (Lesson $a, Lesson $b): int {
			return [$a->getSortOrder(), (int)$a->getId()] <=> [$b->getSortOrder(), (int)$b->getId()];
		});
		$lockedLessonIds = ExamGate::lockedLessonIds($orderedLessons, $wordsByLesson, $validatedLessonIds);

		/** @var array<string, list<Word>> $pools language pair => accessible words */
		$pools = [];
		$due = [];

		foreach ($orderedLessons as $lesson) {
			$lessonId = (int)$lesson->getId();
			$pairKey = $this->pairKey($lesson);
			$words = $wordsByLesson[$lessonId] ?? [];
			foreach ($words as $word) {
				$pools[$pairKey][] = $word;
				$progress = $progressByWord[(int)$word->getId()] ?? null;
				if ($progress === null) {
					continue;
				}
				if ($this->srsScheduler->isDue((string)$progress->getDueDate(), $today)) {
					$due[] = [
						'word' => $word,
						'progress' => $progress,
						'pairKey' => $pairKey,
						'dueDate' => (string)$progress->getDueDate(),
					];
				}
			}
		}

		usort($due, static function (array $a, array $b): int {
			return [$a['dueDate'], (int)$a['word']->getId()]
				<=> [$b['dueDate'], (int)$b['word']->getId()];
		});
		$selectedDue = array_slice($due, 0, self::MAX_DUE);

		$newLimit = min(self::MAX_NEW, self::SESSION_SIZE - count($selectedDue));
		$selectedNew = [];
		$pairHasCurrentLesson = [];
		if ($newLimit > 0) {
			foreach ($orderedLessons as $lesson) {
				if (count($selectedNew) >= $newLimit) {
					break;
				}
				$pairKey = $this->pairKey($lesson);
				if (isset($pairHasCurrentLesson[$pairKey])) {
					continue;
				}
				$lessonId = (int)$lesson->getId();
				if (($lockedLessonIds[$lessonId] ?? false) === true) {
					continue;
				}
				$words = $wordsByLesson[$lessonId] ?? [];
				usort($words, static function (Word $a, Word $b): int {
					return [$a->getSortOrder(), (int)$a->getId()] <=> [$b->getSortOrder(), (int)$b->getId()];
				});
				$unseen = [];
				foreach ($words as $word) {
					if (!isset($progressByWord[(int)$word->getId()])) {
						$unseen[] = $word;
					}
				}
				if ($unseen === []) {
					continue;
				}
				$pairHasCurrentLesson[$pairKey] = true;
				foreach ($unseen as $word) {
					if (count($selectedNew) >= $newLimit) {
						break;
					}
					$selectedNew[] = ['word' => $word, 'pairKey' => $pairKey];
				}
			}
		}

		$queue = [];
		foreach ($selectedDue as $entry) {
			$queue[] = $this->composeItem(
				$entry['word'],
				$entry['progress']->getBox(),
				$pools[$entry['pairKey']] ?? [$entry['word']],
			);
		}
		foreach ($selectedNew as $entry) {
			$queue[] = $this->composeItem(
				$entry['word'],
				null,
				$pools[$entry['pairKey']] ?? [$entry['word']],
			);
		}
		return $queue;
	}

	/**
	 * @param Word[] $pool
	 * @return array{word_id: int, exercise: string, option_ids?: list<int>, is_retry: bool}
	 */
	private function composeItem(Word $word, ?int $box, array $pool): array {
		$selection = $this->exerciseSelector->select($word, $box, $pool);
		$item = [
			'word_id' => (int)$word->getId(),
			'exercise' => $selection['exercise'],
		];
		if ($selection['exercise'] === ExerciseSelector::EXERCISE_QCM && $selection['optionIds'] !== []) {
			$item['option_ids'] = array_values(array_map('intval', $selection['optionIds']));
		}
		$item['is_retry'] = false;
		return $item;
	}

	private function pairKey(Lesson $lesson): string {
		return $lesson->getSourceLang() . '>' . $lesson->getTargetLang();
	}
}
