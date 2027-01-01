<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Service;

use DateTime;
use OCA\Glossarium\Db\Lesson;
use OCA\Glossarium\Db\Progress;
use OCA\Glossarium\Db\ProgressMapper;
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Service\ExamService;
use OCA\Glossarium\Service\GamificationService;
use OCA\Glossarium\Service\LibraryService;
use OCA\Glossarium\Service\ProgressService;
use OCA\Glossarium\Service\SessionService;
use OCA\Glossarium\Service\SrsScheduler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ProgressServiceTest extends TestCase {
	private const TODAY = '2027-01-15';

	private LibraryService&MockObject $libraryService;
	private ProgressMapper&MockObject $progressMapper;
	private SessionService&MockObject $sessionService;
	private ExamService&MockObject $examService;
	private GamificationService&MockObject $gamificationService;
	private ProgressService $service;

	protected function setUp(): void {
		$this->libraryService = $this->createMock(LibraryService::class);
		$this->progressMapper = $this->createMock(ProgressMapper::class);
		$this->sessionService = $this->createMock(SessionService::class);
		$this->examService = $this->createMock(ExamService::class);
		$this->gamificationService = $this->createMock(GamificationService::class);
		$this->service = new ProgressService(
			$this->libraryService,
			$this->progressMapper,
			new SrsScheduler(),
			$this->sessionService,
			$this->examService,
			$this->gamificationService,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function examStatus(
		bool $unlocked,
		bool $validated,
		int $required,
		?bool $canRetry = null,
		bool $open = false,
		bool $locked = false,
		?string $retryFrom = null,
	): array {
		return [
			'unlocked' => $unlocked,
			'locked' => $locked,
			'open' => $open,
			'validated' => $validated,
			'validatedAt' => $validated ? '2027-01-08T17:12:00+00:00' : null,
			'attempts' => $validated ? 1 : 0,
			'lastPercent' => $validated ? 100 : null,
			'lastAttemptAt' => $validated ? '2027-01-08T17:12:00+00:00' : null,
			'bestPercent' => $validated ? 100 : null,
			'canRetry' => $canRetry ?? ($unlocked && !$locked),
			'retryFrom' => $retryFrom,
			'required' => $required,
			'passPercent' => 80,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function gamificationSnapshot(): array {
		return [
			'xp' => 430,
			'level' => 3,
			'levelName' => 'Explorateur',
			'levelMinXp' => 250,
			'nextLevelXp' => 450,
			'streak' => 4,
			'bestStreak' => 6,
			'daysActive' => 12,
			'sessionsFinished' => 18,
			'lessonsValidated' => 2,
			'badges' => [
				['id' => 'first-session', 'title' => 'Première session', 'emoji' => '🎉', 'unlocked' => true],
			],
		];
	}

	private function lesson(int $id, string $title = 'Unit', string $owner = 'papa', int $sortOrder = 0): Lesson {
		$lesson = new Lesson();
		$lesson->setId($id);
		$lesson->setOwnerUserId($owner);
		$lesson->setTitle($title);
		$lesson->setSourceLang('en');
		$lesson->setTargetLang('fr');
		$lesson->setSortOrder($sortOrder);
		$lesson->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		$lesson->setUpdatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $lesson;
	}

	private function word(int $id, int $lessonId): Word {
		$word = new Word();
		$word->setId($id);
		$word->setLessonId($lessonId);
		$word->setSourceText('w' . $id);
		$word->setTargetText('m' . $id);
		$word->setSortOrder($id);
		$word->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $word;
	}

	private function progress(int $wordId, int $box, string $dueDate): Progress {
		$progress = new Progress();
		$progress->setWordId($wordId);
		$progress->setBox($box);
		$progress->setDueDate($dueDate);
		return $progress;
	}

	public function testGetProgressSynthesisesByLessonAndTotals(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils'),
			$this->lesson(2, 'Unit 2', 'maman'),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1), $this->word(2, 1), $this->word(3, 1)],
			2 => [$this->word(4, 2), $this->word(5, 2)],
		];
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([
			$this->progress(1, 1, '2027-01-15'),
			$this->progress(2, 5, '2027-01-10'),
			$this->progress(4, 2, '2027-01-16'),
			$this->progress(99, 4, '2027-01-01'), // inaccessible word ignored
		]);
		$this->examService->method('getExamStatuses')->willReturn([
			1 => $this->examStatus(false, false, 3),
			2 => $this->examStatus(false, false, 2),
		]);

		$result = $this->service->getProgress('fils', self::TODAY);

		$this->assertSame([
			[
				'lessonId' => 1,
				'title' => 'Unit 1',
				'role' => 'owner',
				'total' => 3,
				'seen' => 2,
				'dueToday' => 2,
				'mastered' => 1,
				'byBox' => [1 => 1, 2 => 0, 3 => 0, 4 => 0, 5 => 1],
				'exam' => $this->examStatus(false, false, 3),
			],
			[
				'lessonId' => 2,
				'title' => 'Unit 2',
				'role' => 'shared',
				'total' => 2,
				'seen' => 1,
				'dueToday' => 0,
				'mastered' => 0,
				'byBox' => [1 => 0, 2 => 1, 3 => 0, 4 => 0, 5 => 0],
				'exam' => $this->examStatus(false, false, 2),
			],
		], $result['lessons']);
		$this->assertSame([
			'total' => 5,
			'seen' => 3,
			'dueToday' => 2,
			'mastered' => 1,
			'byBox' => [1 => 1, 2 => 1, 3 => 0, 4 => 0, 5 => 1],
		], $result['totals']);
	}

	public function testGetProgressWithEmptyLibraryReturnsZeros(): void {
		$this->libraryService->method('getAccessibleLibrary')
			->willReturn(['lessons' => [], 'wordsByLesson' => []]);
		$this->progressMapper->method('findByUser')->willReturn([]);
		$this->examService->method('getExamStatuses')->willReturn([]);

		$result = $this->service->getProgress('fils', self::TODAY);

		$this->assertSame([], $result['lessons']);
		$this->assertSame([
			'total' => 0,
			'seen' => 0,
			'dueToday' => 0,
			'mastered' => 0,
			'byBox' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0],
		], $result['totals']);
	}

	public function testGetProgressAttachesExamStatusWithoutChangingTotals(): void {
		$lessons = [$this->lesson(1, 'Unit 1', 'fils')];
		$wordsByLesson = [1 => [$this->word(1, 1), $this->word(2, 1)]];
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$progress = [
			$this->progress(1, 2, '2027-02-01'),
			$this->progress(2, 3, '2027-02-01'),
		];
		$this->progressMapper->method('findByUser')->with('fils')->willReturn($progress);
		$this->examService->expects($this->once())->method('getExamStatuses')
			->with('fils', ['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson], $this->anything(), self::TODAY)
			->willReturn([1 => $this->examStatus(true, true, 2)]);

		$result = $this->service->getProgress('fils', self::TODAY);

		$this->assertCount(1, $result['lessons']);
		$lesson = $result['lessons'][0];
		$this->assertSame($this->examStatus(true, true, 2), $lesson['exam']);
		$this->assertTrue($lesson['exam']['unlocked']);
		$this->assertTrue($lesson['exam']['validated']);
		// Totals remain the historical word counters, no exam keys.
		$this->assertSame([
			'total' => 2,
			'seen' => 2,
			'dueToday' => 0,
			'mastered' => 0,
			'byBox' => [1 => 0, 2 => 1, 3 => 1, 4 => 0, 5 => 0],
		], $result['totals']);
	}

	public function testGetHomeComputesDueCurrentLessonTotalsAndOpenSession(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1), $this->word(2, 1), $this->word(3, 1)],
			2 => [$this->word(4, 2), $this->word(5, 2)],
		];
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([
			$this->progress(1, 1, '2027-01-14'),
			$this->progress(2, 5, '2027-02-01'),
		]);
		$openSession = [
			'sessionId' => 9,
			'finished' => false,
			'question' => ['wordId' => 3],
			'index' => 1,
			'total' => 2,
		];
		$this->sessionService->method('getOpenSessionState')->with('fils')->willReturn($openSession);

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertSame(1, $home['dueToday']);
		$this->assertSame(1, $home['newAvailable']);
		$this->assertSame([
			'id' => 1,
			'title' => 'Unit 1',
			'role' => 'owner',
			'seen' => 2,
			'total' => 3,
		], $home['currentLesson']);
		$this->assertSame([
			'lessons' => 2,
			'words' => 5,
			'seen' => 2,
			'dueToday' => 1,
			'mastered' => 1,
			'byBox' => [1 => 1, 2 => 0, 3 => 0, 4 => 0, 5 => 1],
		], $home['totals']);
		$this->assertSame($openSession, $home['openSession']);
		$this->assertFalse($home['upToDate']);
	}

	public function testGetHomeReportsUpToDateWhenNothingDueAndNoUnseen(): void {
		$lessons = [$this->lesson(1, 'Unit 1', 'papa')];
		$wordsByLesson = [1 => [$this->word(1, 1), $this->word(2, 1)]];
		$this->libraryService->method('getAccessibleLibrary')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$this->progressMapper->method('findByUser')->willReturn([
			$this->progress(1, 2, '2027-01-20'),
			$this->progress(2, 4, '2027-02-01'),
		]);
		$this->sessionService->method('getOpenSessionState')->willReturn(null);

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertSame(0, $home['dueToday']);
		$this->assertSame(0, $home['newAvailable']);
		$this->assertNull($home['currentLesson']);
		$this->assertNull($home['openSession']);
		$this->assertTrue($home['upToDate']);
	}

	public function testGetHomeCurrentLessonSkipsFullySeenLessons(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'papa', 0),
			$this->lesson(2, 'Unit 2', 'maman', 1),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1)],
			2 => [$this->word(2, 2), $this->word(3, 2)],
		];
		$this->libraryService->method('getAccessibleLibrary')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$this->progressMapper->method('findByUser')->willReturn([
			$this->progress(1, 2, '2027-02-01'),
		]);
		$this->sessionService->method('getOpenSessionState')->willReturn(null);

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertSame([
			'id' => 2,
			'title' => 'Unit 2',
			'role' => 'shared',
			'seen' => 0,
			'total' => 2,
		], $home['currentLesson']);
		$this->assertSame(2, $home['newAvailable']);
		$this->assertFalse($home['upToDate']);
	}

	public function testGetHomeIncludesGamificationSnapshotAndNullExamReadyWhenNoneEligible(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1)],
			2 => [$this->word(2, 2)],
		];
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$progress = [$this->progress(1, 2, '2027-02-01'), $this->progress(2, 2, '2027-02-01')];
		$this->progressMapper->method('findByUser')->with('fils')->willReturn($progress);
		$this->sessionService->method('getOpenSessionState')->with('fils')->willReturn(null);
		$this->examService->expects($this->once())->method('getExamStatuses')
			->with('fils', ['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson], $this->anything(), self::TODAY)
			->willReturn([
				1 => $this->examStatus(true, true, 1),
				2 => $this->examStatus(true, false, 1, false),
			]);
		$snapshot = $this->gamificationSnapshot();
		$this->gamificationService->expects($this->once())->method('getSnapshot')
			->with('fils', self::TODAY)
			->willReturn($snapshot);

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertNull($home['examReady']);
		$this->assertSame($snapshot, $home['gamification']);
		// Historical keys are untouched.
		$this->assertArrayHasKey('dueToday', $home);
		$this->assertArrayHasKey('openSession', $home);
		$this->assertArrayHasKey('upToDate', $home);
	}

	public function testGetHomeExamReadyPicksFirstUnlockedNonValidatedRetryableLessonInPathOrder(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
			$this->lesson(3, 'Unit 3', 'papa', 2),
			$this->lesson(4, 'Unit 4', 'papa', 3),
			$this->lesson(5, 'Unit 5', 'papa', 4),
		];
		$wordsByLesson = [];
		$progress = [];
		foreach ([1, 2, 3, 4, 5] as $lessonId) {
			$wordsByLesson[$lessonId] = [$this->word($lessonId, $lessonId)];
			$progress[] = $this->progress($lessonId, 2, '2027-02-01');
		}
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn($progress);
		$this->sessionService->method('getOpenSessionState')->with('fils')->willReturn(null);
		$this->examService->method('getExamStatuses')->willReturn([
			1 => $this->examStatus(false, false, 1, false), // locked
			2 => $this->examStatus(true, true, 1),         // already validated
			3 => $this->examStatus(true, false, 1, false), // failed today, retry tomorrow
			4 => $this->examStatus(true, false, 1, true, true), // open exam ready
			5 => $this->examStatus(true, false, 1, true),
		]);
		$this->gamificationService->method('getSnapshot')->willReturn($this->gamificationSnapshot());

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertSame([
			'lessonId' => 4,
			'title' => 'Unit 4',
			'open' => true,
		], $home['examReady']);
	}

	public function testGetHomeExamReadyPicksFirstReadyLessonWithOpenFalse(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1)],
			2 => [$this->word(2, 2)],
		];
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([
			$this->progress(1, 2, '2027-02-01'),
			$this->progress(2, 2, '2027-02-01'),
		]);
		$this->sessionService->method('getOpenSessionState')->willReturn(null);
		$this->examService->method('getExamStatuses')->willReturn([
			1 => $this->examStatus(true, false, 1, true, false),
			2 => $this->examStatus(true, false, 1, true, true),
		]);
		$this->gamificationService->method('getSnapshot')->willReturn($this->gamificationSnapshot());

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertSame([
			'lessonId' => 1,
			'title' => 'Unit 1',
			'open' => false,
		], $home['examReady']);
	}

	public function testGetHomeLockedNextLessonHasNoCurrentLessonAndGateOnSeenLesson(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1)],
			2 => [$this->word(2, 2)],
		];
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([
			$this->progress(1, 2, '2027-02-01'),
		]);
		$this->sessionService->method('getOpenSessionState')->willReturn(null);
		$this->examService->method('getExamStatuses')->willReturn([
			1 => $this->examStatus(true, false, 1, true, false, false),
			2 => $this->examStatus(true, false, 1, false, false, true),
		]);
		$this->gamificationService->method('getSnapshot')->willReturn($this->gamificationSnapshot());

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertNull($home['currentLesson']);
		$this->assertSame(0, $home['newAvailable']);
		$this->assertSame([
			'lessonId' => 1,
			'title' => 'Unit 1',
			'open' => false,
			'canRetry' => true,
			'retryFrom' => null,
		], $home['gate']);
		$this->assertSame([
			'lessonId' => 1,
			'title' => 'Unit 1',
			'open' => false,
		], $home['examReady']);
	}

	public function testGetHomeOpensNextLessonOncePreviousExamValidated(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1)],
			2 => [$this->word(2, 2)],
		];
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([
			$this->progress(1, 2, '2027-02-01'),
		]);
		$this->sessionService->method('getOpenSessionState')->willReturn(null);
		$this->examService->method('getExamStatuses')->willReturn([
			1 => $this->examStatus(true, true, 1, true, false, false),
			2 => $this->examStatus(false, false, 1, false, false, false),
		]);
		$this->gamificationService->method('getSnapshot')->willReturn($this->gamificationSnapshot());

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertSame([
			'id' => 2,
			'title' => 'Unit 2',
			'role' => 'owner',
			'seen' => 0,
			'total' => 1,
		], $home['currentLesson']);
		$this->assertSame(1, $home['newAvailable']);
		$this->assertNull($home['gate']);
		$this->assertNull($home['examReady']);
	}

	public function testGetHomeGateReportsOpenExam(): void {
		$lessons = [$this->lesson(1, 'Unit 1', 'fils', 0)];
		$wordsByLesson = [1 => [$this->word(1, 1), $this->word(2, 1)]];
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([
			$this->progress(1, 2, '2027-02-01'),
			$this->progress(2, 2, '2027-02-01'),
		]);
		$this->sessionService->method('getOpenSessionState')->willReturn(null);
		$this->examService->method('getExamStatuses')->willReturn([
			1 => $this->examStatus(true, false, 2, true, true, false),
		]);
		$this->gamificationService->method('getSnapshot')->willReturn($this->gamificationSnapshot());

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertSame([
			'lessonId' => 1,
			'title' => 'Unit 1',
			'open' => true,
			'canRetry' => true,
			'retryFrom' => null,
		], $home['gate']);
		$this->assertSame([
			'lessonId' => 1,
			'title' => 'Unit 1',
			'open' => true,
		], $home['examReady']);
		$this->assertNull($home['currentLesson']);
	}

	public function testGetHomeGateReportsSameDayFailureRetryFromTomorrow(): void {
		$lessons = [$this->lesson(1, 'Unit 1', 'fils', 0)];
		$wordsByLesson = [1 => [$this->word(1, 1)]];
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([
			$this->progress(1, 2, '2027-02-01'),
		]);
		$this->sessionService->method('getOpenSessionState')->willReturn(null);
		$this->examService->method('getExamStatuses')->willReturn([
			1 => $this->examStatus(true, false, 1, false, false, false, '2027-01-16'),
		]);
		$this->gamificationService->method('getSnapshot')->willReturn($this->gamificationSnapshot());

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertSame([
			'lessonId' => 1,
			'title' => 'Unit 1',
			'open' => false,
			'canRetry' => false,
			'retryFrom' => '2027-01-16',
		], $home['gate']);
		$this->assertNull($home['examReady']);
	}

	public function testGetHomeAfterFailedExamResetPointsToFailedLessonAndNullGate(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1), $this->word(2, 1)],
			2 => [$this->word(3, 2)],
		];
		$this->libraryService->method('getAccessibleLibrary')->with('fils')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
		// Lesson 1 progress was removed by the failed exam; lesson 2 is intact.
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([
			$this->progress(3, 2, '2027-02-01'),
		]);
		$this->sessionService->method('getOpenSessionState')->willReturn(null);
		$this->examService->method('getExamStatuses')->willReturn([
			1 => $this->examStatus(false, false, 2, false, false, false),
			2 => $this->examStatus(true, false, 1, false, false, true),
		]);
		$this->gamificationService->method('getSnapshot')->willReturn($this->gamificationSnapshot());

		$home = $this->service->getHome('fils', self::TODAY);

		$this->assertSame([
			'id' => 1,
			'title' => 'Unit 1',
			'role' => 'owner',
			'seen' => 0,
			'total' => 2,
		], $home['currentLesson']);
		$this->assertSame(2, $home['newAvailable']);
		$this->assertNull($home['gate']);
		$this->assertNull($home['examReady']);
		$this->assertSame(1, $home['totals']['seen']);
		$this->assertFalse($home['upToDate']);
	}
}
