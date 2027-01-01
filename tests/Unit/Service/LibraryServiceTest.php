<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Service;

use DateTime;
use OCA\Glossarium\Db\Lesson;
use OCA\Glossarium\Db\LessonMapper;
use OCA\Glossarium\Db\Share;
use OCA\Glossarium\Db\ShareMapper;
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Db\WordMapper;
use OCA\Glossarium\Service\LibraryService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class LibraryServiceTest extends TestCase {
	private LessonMapper&MockObject $lessonMapper;
	private WordMapper&MockObject $wordMapper;
	private ShareMapper&MockObject $shareMapper;
	private LibraryService $service;

	protected function setUp(): void {
		$this->lessonMapper = $this->createMock(LessonMapper::class);
		$this->wordMapper = $this->createMock(WordMapper::class);
		$this->shareMapper = $this->createMock(ShareMapper::class);
		$this->service = new LibraryService($this->lessonMapper, $this->wordMapper, $this->shareMapper);
	}

	private function lesson(int $id, int $sortOrder, string $owner = 'papa'): Lesson {
		$lesson = new Lesson();
		$lesson->setId($id);
		$lesson->setOwnerUserId($owner);
		$lesson->setTitle('Lesson ' . $id);
		$lesson->setSourceLang('en');
		$lesson->setTargetLang('fr');
		$lesson->setSortOrder($sortOrder);
		$lesson->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		$lesson->setUpdatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $lesson;
	}

	private function word(int $id, int $lessonId, int $sortOrder): Word {
		$word = new Word();
		$word->setId($id);
		$word->setLessonId($lessonId);
		$word->setSourceText('source' . $id);
		$word->setTargetText('target' . $id);
		$word->setSortOrder($sortOrder);
		$word->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $word;
	}

	private function share(string $owner, string $shared): Share {
		$share = new Share();
		$share->setId(1);
		$share->setOwnerUserId($owner);
		$share->setSharedUserId($shared);
		$share->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $share;
	}

	public function testAccessibleLibraryCombinesOwnedAndSharedSortedBySortOrderThenId(): void {
		$this->lessonMapper->method('findByOwner')->with('fils')->willReturn([
			$this->lesson(10, 2, 'fils'),
			$this->lesson(11, 0, 'fils'),
		]);
		$this->shareMapper->method('findBySharedUser')->with('fils')->willReturn([
			$this->share('papa', 'fils'),
			$this->share('fils', 'fils'), // self share row ignored
		]);
		$this->lessonMapper->expects($this->once())->method('findByOwners')
			->with(['papa'])
			->willReturn([
				$this->lesson(20, 1, 'papa'),
				$this->lesson(21, 0, 'papa'),
			]);
		$this->wordMapper->method('findByLesson')->willReturnMap([
			[11, [$this->word(111, 11, 1), $this->word(110, 11, 0)]],
			[21, [$this->word(210, 21, 0)]],
			[20, []],
			[10, []],
		]);

		$library = $this->service->getAccessibleLibrary('fils');

		// sort_order 0: ids 11 and 21 (id order); then sort_order 1 id 20; then sort_order 2 id 10.
		$this->assertSame([11, 21, 20, 10], array_map(static fn (Lesson $l): int => (int)$l->getId(), $library['lessons']));
		$this->assertSame([110, 111], array_map(static fn (Word $w): int => (int)$w->getId(), $library['wordsByLesson'][11]));
		$this->assertSame([], $library['wordsByLesson'][20]);
	}

	public function testAccessibleLibraryWithoutSharesQueriesEmptyOwnerList(): void {
		$this->lessonMapper->method('findByOwner')->willReturn([]);
		$this->shareMapper->method('findBySharedUser')->willReturn([]);
		$this->lessonMapper->expects($this->once())->method('findByOwners')->with([])->willReturn([]);
		$this->wordMapper->expects($this->never())->method('findByLesson');

		$this->assertSame(['lessons' => [], 'wordsByLesson' => []], $this->service->getAccessibleLibrary('fils'));
	}

	public function testGetAccessibleLessonsReturnsLessonList(): void {
		$this->lessonMapper->method('findByOwner')->willReturn([$this->lesson(1, 0)]);
		$this->shareMapper->method('findBySharedUser')->willReturn([]);
		$this->lessonMapper->method('findByOwners')->willReturn([]);
		$this->wordMapper->method('findByLesson')->willReturn([]);

		$lessons = $this->service->getAccessibleLessons('papa');

		$this->assertCount(1, $lessons);
		$this->assertSame(1, (int)$lessons[0]->getId());
	}

	public function testGetAccessibleWordsByIdIndexesWords(): void {
		$this->lessonMapper->method('findByOwner')->willReturn([$this->lesson(1, 0)]);
		$this->shareMapper->method('findBySharedUser')->willReturn([]);
		$this->lessonMapper->method('findByOwners')->willReturn([]);
		$this->wordMapper->method('findByLesson')->with(1)->willReturn([
			$this->word(10, 1, 1),
			$this->word(11, 1, 0),
		]);

		$words = $this->service->getAccessibleWordsById('papa');

		$this->assertSame([11, 10], array_keys($words));
		$this->assertSame('source11', $words[11]->getSourceText());
	}
}
