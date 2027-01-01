<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use OCA\Glossarium\Db\Lesson;
use OCA\Glossarium\Db\Session;
use OCA\Glossarium\Db\Word;

/**
 * Derived exam gate: lessons form an ordered path per language pair
 * (sortOrder then id), a lesson is validated by any finished passing exam,
 * and a lesson is locked while an earlier non-empty lesson of the same pair
 * is not validated yet. Nothing is stored: everything is derived from exams.
 */
class ExamGate {
	/**
	 * Lesson ids validated by at least one finished passing exam.
	 *
	 * @param Session[] $sessions finished exam sessions (other kinds ignored)
	 * @return array<int, true>
	 */
	public static function validatedLessonIds(array $sessions): array {
		$ids = [];
		foreach ($sessions as $session) {
			if ($session->getKind() !== Session::KIND_EXAM) {
				continue;
			}
			if ((int)($session->getPassed() ?? 0) !== 1) {
				continue;
			}
			if ($session->getFinishedAt() === null) {
				continue;
			}
			$lessonId = $session->getLessonId();
			if ($lessonId === null) {
				continue;
			}
			$ids[(int)$lessonId] = true;
		}
		return $ids;
	}

	/**
	 * Lesson id => locked flag for the accessible learning path.
	 *
	 * A lesson is locked when an earlier non-empty lesson of the same language
	 * pair is not validated. Empty lessons neither block nor open the path.
	 *
	 * @param Lesson[] $lessons accessible lessons
	 * @param array<int, Word[]> $wordsByLesson lesson id => words
	 * @param array<int, true> $validatedLessonIds validated lesson ids
	 * @return array<int, bool>
	 */
	public static function lockedLessonIds(array $lessons, array $wordsByLesson, array $validatedLessonIds): array {
		$ordered = array_values($lessons);
		usort($ordered, static function (Lesson $a, Lesson $b): int {
			return [$a->getSortOrder(), (int)$a->getId()] <=> [$b->getSortOrder(), (int)$b->getId()];
		});

		/** @var array<string, bool> $blockedPairs language pair => an earlier lesson is not validated */
		$blockedPairs = [];
		$locked = [];
		foreach ($ordered as $lesson) {
			$lessonId = (int)$lesson->getId();
			$pairKey = $lesson->getSourceLang() . '>' . $lesson->getTargetLang();
			$locked[$lessonId] = $blockedPairs[$pairKey] ?? false;
			$words = $wordsByLesson[$lessonId] ?? [];
			if ($words === []) {
				continue;
			}
			if (!isset($validatedLessonIds[$lessonId])) {
				$blockedPairs[$pairKey] = true;
			}
		}
		return $locked;
	}
}
