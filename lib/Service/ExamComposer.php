<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use Closure;
use OCA\Glossarium\Db\Word;

/**
 * Composes a lesson exam queue: every word of the lesson once, shuffled
 * (injectable shuffle for deterministic tests), capped at MAX_QUESTIONS.
 *
 * Exams are 100 % written production: `dictation` for single unambiguous
 * English words (no spaces, no alternatives, no parentheses, at least 2
 * chars), `typing` FR->EN for everything else. Never QCM, never a retry.
 */
class ExamComposer {
	public const MAX_QUESTIONS = 30;
	public const PASS_PERCENT = 80;

	private ?Closure $shuffle;

	/**
	 * @param ?callable(list<int>): list<int> $shuffle receives an id list and returns it shuffled
	 */
	public function __construct(?callable $shuffle = null) {
		$this->shuffle = $shuffle !== null ? Closure::fromCallable($shuffle) : null;
	}

	/**
	 * @param Word[] $words all words of the lesson (any order)
	 * @return list<array{word_id: int, exercise: string, is_retry: bool}>
	 */
	public function compose(array $words): array {
		$ordered = [];
		foreach ($words as $word) {
			if ($word instanceof Word) {
				$ordered[] = $word;
			}
		}
		usort($ordered, static function (Word $a, Word $b): int {
			return [$a->getSortOrder(), (int)$a->getId()] <=> [$b->getSortOrder(), (int)$b->getId()];
		});

		$byId = [];
		$ids = [];
		foreach ($ordered as $word) {
			$id = (int)$word->getId();
			$byId[$id] = $word;
			$ids[] = $id;
		}
		$shuffledIds = $this->shuffleList($ids);
		$selected = array_slice($shuffledIds, 0, self::MAX_QUESTIONS);

		$queue = [];
		foreach ($selected as $id) {
			$word = $byId[$id] ?? null;
			if ($word === null) {
				continue;
			}
			$exercise = $this->isDictationEligible((string)$word->getSourceText())
				? ExerciseSelector::EXERCISE_DICTATION
				: ExerciseSelector::EXERCISE_TYPING;
			$queue[] = [
				'word_id' => $id,
				'exercise' => $exercise,
				'is_retry' => false,
			];
		}
		return $queue;
	}

	/**
	 * A word is dictation-eligible when it is a single token, has no
	 * alternative markers or optional parentheses, contains at least one
	 * letter and is at least 2 characters long.
	 */
	public function isDictationEligible(string $sourceText): bool {
		$value = trim($sourceText);
		if (mb_strlen($value, 'UTF-8') < 2) {
			return false;
		}
		if (preg_match('/\s/u', $value) === 1) {
			return false;
		}
		if (preg_match('/[\/;(),]/u', $value) === 1) {
			return false;
		}
		return preg_match('/\p{L}/u', $value) === 1;
	}

	/**
	 * Number of correct answers needed to pass: ceil(total * 80 / 100).
	 * 10 -> 8, 9 -> 8, 12 -> 10, 0 -> 0.
	 */
	public function requiredCorrect(int $total): int {
		if ($total <= 0) {
			return 0;
		}
		return (int)ceil($total * self::PASS_PERCENT / 100);
	}

	/**
	 * A 0-question exam is never passed (deleted lesson case).
	 */
	public function isPassed(int $correct, int $total): bool {
		if ($total <= 0) {
			return false;
		}
		return $correct >= $this->requiredCorrect($total);
	}

	public function percent(int $correct, int $total): int {
		if ($total <= 0) {
			return 0;
		}
		return (int)round($correct * 100 / $total);
	}

	/**
	 * @param list<int> $items
	 * @return list<int>
	 */
	private function shuffleList(array $items): array {
		if ($this->shuffle !== null) {
			$result = ($this->shuffle)($items);
			return array_values(is_array($result) ? $result : $items);
		}
		$copy = $items;
		shuffle($copy);
		return $copy;
	}
}
