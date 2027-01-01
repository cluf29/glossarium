<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use OCA\Glossarium\Db\Lesson;
use OCA\Glossarium\Db\LessonMapper;
use OCA\Glossarium\Db\ShareMapper;
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Db\WordMapper;

/**
 * Read-only view of the lessons and words accessible to a user (owned +
 * notebooks shared with them). Used by the SRS engine services.
 */
class LibraryService {
	public function __construct(
		private readonly LessonMapper $lessonMapper,
		private readonly WordMapper $wordMapper,
		private readonly ShareMapper $shareMapper,
	) {
	}

	/**
	 * Accessible lessons ordered by sort_order then id (the learning path).
	 *
	 * @return list<Lesson>
	 */
	public function getAccessibleLessons(string $userId): array {
		return $this->getAccessibleLibrary($userId)['lessons'];
	}

	/**
	 * @return array{lessons: list<Lesson>, wordsByLesson: array<int, list<Word>>}
	 */
	public function getAccessibleLibrary(string $userId): array {
		$owned = $this->lessonMapper->findByOwner($userId);

		$sharedOwnerIds = [];
		foreach ($this->shareMapper->findBySharedUser($userId) as $share) {
			$ownerId = (string)$share->getOwnerUserId();
			if ($ownerId !== $userId) {
				$sharedOwnerIds[$ownerId] = true;
			}
		}
		$shared = $this->lessonMapper->findByOwners(array_keys($sharedOwnerIds));

		$lessons = array_merge($owned, $shared);
		usort($lessons, static function (Lesson $a, Lesson $b): int {
			return [$a->getSortOrder(), (int)$a->getId()] <=> [$b->getSortOrder(), (int)$b->getId()];
		});

		$wordsByLesson = [];
		foreach ($lessons as $lesson) {
			$lessonId = (int)$lesson->getId();
			$words = $this->wordMapper->findByLesson($lessonId);
			usort($words, static function (Word $a, Word $b): int {
				return [$a->getSortOrder(), (int)$a->getId()] <=> [$b->getSortOrder(), (int)$b->getId()];
			});
			$wordsByLesson[$lessonId] = array_values($words);
		}

		return [
			'lessons' => array_values($lessons),
			'wordsByLesson' => $wordsByLesson,
		];
	}

	/**
	 * @return array<int, Word> word id => word for every accessible word
	 */
	public function getAccessibleWordsById(string $userId): array {
		return self::indexWords($this->getAccessibleLibrary($userId)['wordsByLesson']);
	}

	/**
	 * @param array<int, Word[]> $wordsByLesson
	 * @return array<int, Word>
	 */
	public static function indexWords(array $wordsByLesson): array {
		$map = [];
		foreach ($wordsByLesson as $words) {
			foreach ($words as $word) {
				$map[(int)$word->getId()] = $word;
			}
		}
		return $map;
	}
}
