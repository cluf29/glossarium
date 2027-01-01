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
 * Deterministic exercise choice:
 *   - never seen / box 1-2 / phrase  -> QCM EN->FR
 *   - box 3-5 and single word        -> typing FR->EN
 *   - typing is never used for a never-seen word unless no distractor exists at
 *     all (lone word in the accessible library), where QCM cannot be built.
 *
 * QCM has 4 options (correct translation + 3 distractors, same language pair,
 * same lesson first). When 4 options cannot be built it falls back to a
 * 2-option QCM if at least one distinct distractor exists, otherwise typing.
 *
 * The random draw (distractor choice, option order) goes through an injectable
 * shuffle callable for deterministic tests.
 */
class ExerciseSelector {
	public const EXERCISE_QCM = 'qcm';
	public const EXERCISE_TYPING = 'typing';
	public const EXERCISE_DICTATION = 'dictation';
	public const OPTION_COUNT = 4;

	private ?Closure $shuffle;

	/**
	 * @param ?callable(list<int>): list<int> $shuffle receives an id list and returns it shuffled
	 */
	public function __construct(?callable $shuffle = null) {
		$this->shuffle = $shuffle !== null ? Closure::fromCallable($shuffle) : null;
	}

	/**
	 * @param Word[] $pool all accessible words of the same language pair
	 * @return array{exercise: string, optionIds: list<int>}
	 */
	public function select(Word $word, ?int $box, array $pool): array {
		$source = trim((string)$word->getSourceText());
		$isPhrase = preg_match('/\s/u', $source) === 1;
		$isProductionBox = $box !== null && $box >= 3 && $box <= SrsScheduler::BOX_COUNT;

		if ($isProductionBox && !$isPhrase) {
			return ['exercise' => self::EXERCISE_TYPING, 'optionIds' => []];
		}

		$optionIds = $this->buildQcmOptions($word, $pool);
		if (count($optionIds) >= 2) {
			return ['exercise' => self::EXERCISE_QCM, 'optionIds' => $optionIds];
		}
		return ['exercise' => self::EXERCISE_TYPING, 'optionIds' => []];
	}

	/**
	 * @param Word[] $pool
	 * @return list<int> shuffled option word ids (correct answer included), or []
	 *                   when no distinct distractor exists
	 */
	private function buildQcmOptions(Word $word, array $pool): array {
		$correctId = (int)$word->getId();
		$correctText = trim((string)$word->getTargetText());
		$seenTexts = [mb_strtolower($correctText, 'UTF-8') => true];
		$sameLesson = [];
		$others = [];

		// Walk the pool twice so same-lesson distractors always win a duplicate
		// translation over words from another lesson.
		foreach ([true, false] as $wantSameLesson) {
			foreach ($pool as $candidate) {
				if (!$candidate instanceof Word) {
					continue;
				}
				$candidateId = (int)$candidate->getId();
				if ($candidateId === $correctId) {
					continue;
				}
				$isSameLesson = (int)$candidate->getLessonId() === (int)$word->getLessonId();
				if ($isSameLesson !== $wantSameLesson) {
					continue;
				}
				$text = trim((string)$candidate->getTargetText());
				if ($text === '') {
					continue;
				}
				$key = mb_strtolower($text, 'UTF-8');
				if (isset($seenTexts[$key])) {
					continue;
				}
				$seenTexts[$key] = true;
				if ($isSameLesson) {
					$sameLesson[] = $candidateId;
				} else {
					$others[] = $candidateId;
				}
			}
		}

		$picked = [];
		foreach ([$sameLesson, $others] as $group) {
			foreach ($this->shuffleList($group) as $candidateId) {
				if (count($picked) >= self::OPTION_COUNT - 1) {
					break 2;
				}
				$picked[] = $candidateId;
			}
		}

		if ($picked === []) {
			return [];
		}
		$distractors = count($picked) >= self::OPTION_COUNT - 1
			? array_slice($picked, 0, self::OPTION_COUNT - 1)
			: [$picked[0]];

		return $this->shuffleList(array_merge([$correctId], $distractors));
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
