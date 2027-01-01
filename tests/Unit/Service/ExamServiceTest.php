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
use OCA\Glossarium\Db\Session;
use OCA\Glossarium\Db\SessionMapper;
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\ExamComposer;
use OCA\Glossarium\Service\ExamService;
use OCA\Glossarium\Service\LibraryService;
use OCA\Glossarium\Service\SessionService;
use OCA\Glossarium\Service\SrsScheduler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ExamServiceTest extends TestCase {
	private const TODAY = '2027-01-15';

	private SessionMapper&MockObject $sessionMapper;
	private ProgressMapper&MockObject $progressMapper;
	private LibraryService&MockObject $libraryService;
	private SessionService&MockObject $sessionService;
	private ExamService $service;

	protected function setUp(): void {
		$this->sessionMapper = $this->createMock(SessionMapper::class);
		$this->progressMapper = $this->createMock(ProgressMapper::class);
		$this->libraryService = $this->createMock(LibraryService::class);
		$this->sessionService = $this->createMock(SessionService::class);
		$this->service = new ExamService(
			$this->sessionMapper,
			$this->progressMapper,
			$this->libraryService,
			$this->sessionService,
			new ExamComposer(static fn (array $items): array => $items),
			new SrsScheduler(),
		);
	}

	private function lesson(int $id, string $title = 'Unit 2', string $owner = 'papa', int $sortOrder = 0): Lesson {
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

	private function word(int $id, int $lessonId, string $source = 'chair', string $target = 'la chaise'): Word {
		$word = new Word();
		$word->setId($id);
		$word->setLessonId($lessonId);
		$word->setSourceText($source);
		$word->setTargetText($target);
		$word->setSortOrder($id);
		$word->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $word;
	}

	private function progress(int $wordId): Progress {
		$progress = new Progress();
		$progress->setWordId($wordId);
		$progress->setBox(2);
		$progress->setDueDate('2027-02-01');
		return $progress;
	}

	private function examSession(
		int $id,
		int $lessonId,
		?DateTime $finishedAt,
		?int $passed = null,
		?int $scoreTotal = null,
		?int $scoreCorrect = null,
	): Session {
		$session = new Session();
		$session->setId($id);
		$session->setUserId('fils');
		$session->setKind(Session::KIND_EXAM);
		$session->setLessonId($lessonId);
		$session->setStartedAt(new DateTime('2027-01-08T10:00:00+00:00'));
		$session->setFinishedAt($finishedAt);
		$session->setQueue([]);
		$session->setScoreTotal($scoreTotal);
		$session->setScoreCorrect($scoreCorrect);
		$session->setPassed($passed);
		return $session;
	}

	/** @param Lesson[] $lessons @param array<int, Word[]> $wordsByLesson */
	private function givenLibrary(array $lessons, array $wordsByLesson): void {
		$this->libraryService->method('getAccessibleLibrary')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
	}

	// --- startExam: unlock and validation ---

	public function testStartExamRejectsInaccessibleLesson(): void {
		$this->givenLibrary([], []);
		$this->sessionMapper->expects($this->never())->method('insert');

		$this->expectException(NotFoundException::class);
		$this->service->startExam('fils', 3, self::TODAY);
	}

	public function testStartExamRejectsEmptyLesson(): void {
		$this->givenLibrary([$this->lesson(3)], [3 => []]);
		$this->sessionMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('Cette leçon est vide');
		$this->service->startExam('fils', 3, self::TODAY);
	}

	public function testStartExamRejectsLessonWithUnseenWords(): void {
		$this->givenLibrary([$this->lesson(3)], [3 => [
			$this->word(1, 3, 'chair'),
			$this->word(2, 3, 'table'),
		]]);
		$this->progressMapper->method('findByUser')->with('fils')
			->willReturn([$this->progress(1)]);
		$this->sessionMapper->expects($this->never())->method('findOpenExamByUserAndLesson');
		$this->sessionMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('Découvre d\'abord tous les mots de la leçon');
		$this->service->startExam('fils', 3, self::TODAY);
	}

	public function testStartExamLocksAgainWhenNewUnseenWordAddedToValidatedLesson(): void {
		$this->givenLibrary([$this->lesson(3)], [3 => [
			$this->word(1, 3, 'chair'),
			$this->word(2, 3, 'table'),
		]]);
		$this->progressMapper->method('findByUser')->with('fils')
			->willReturn([$this->progress(1)]);
		$this->sessionMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->startExam('fils', 3, self::TODAY);
	}

	// --- startExam: creation and resume ---

	public function testStartExamCreatesExamSessionOnSharedLesson(): void {
		$lesson = $this->lesson(3, 'Unit 2 — School', 'papa');
		$words = [
			$this->word(1, 3, 'chair', 'la chaise'),
			$this->word(2, 3, 'ice cream', 'la glace'),
		];
		$this->givenLibrary([$lesson], [3 => $words]);
		$this->progressMapper->method('findByUser')->with('fils')
			->willReturn([$this->progress(1), $this->progress(2)]);
		$this->sessionMapper->method('findOpenExamByUserAndLesson')->with('fils', 3)->willReturn(null);
		$this->sessionMapper->method('findFinishedExamsByUser')->with('fils')->willReturn([]);

		$inserted = null;
		$this->sessionMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Session $session) use (&$inserted): Session {
				$inserted = $session;
				$session->setId(77);
				return $session;
			});
		$question = [
			'wordId' => 1,
			'exercise' => 'dictation',
			'direction' => 'fr_en',
			'prompt' => 'la chaise',
			'spokenText' => 'chair',
			'index' => 1,
			'total' => 2,
		];
		$this->sessionService->expects($this->once())->method('getSession')
			->with('fils', 77, self::TODAY)
			->willReturn([
				'sessionId' => 77,
				'kind' => 'exam',
				'finished' => false,
				'question' => $question,
				'index' => 1,
				'total' => 2,
			]);

		$result = $this->service->startExam('fils', 3, self::TODAY);

		$this->assertSame([
			'sessionId' => 77,
			'lessonId' => 3,
			'lessonTitle' => 'Unit 2 — School',
			'question' => $question,
			'exam' => [
				'passPercent' => 80,
				'required' => 2,
				'total' => 2,
			],
		], $result);

		$this->assertInstanceOf(Session::class, $inserted);
		$this->assertSame('fils', $inserted->getUserId());
		$this->assertSame(Session::KIND_EXAM, $inserted->getKind());
		$this->assertSame(3, $inserted->getLessonId());
		$this->assertNull($inserted->getFinishedAt());
		$this->assertNull($inserted->getPassed());
		$this->assertSame('UTC', $inserted->getStartedAt()->getTimezone()->getName());
		$queue = $inserted->getQueue();
		$this->assertCount(2, $queue);
		$this->assertSame([1, 2], array_column($queue, 'word_id'));
		$this->assertSame(['dictation', 'typing'], array_column($queue, 'exercise'));
		$this->assertSame([false, false], array_column($queue, 'is_retry'));
	}

	public function testStartExamResumesOpenExamWithoutCreatingNewOne(): void {
		$lesson = $this->lesson(3, 'Unit 2 — School');
		$this->givenLibrary([$lesson], [3 => [$this->word(1, 3), $this->word(2, 3), $this->word(4, 3)]]);
		$this->progressMapper->method('findByUser')->with('fils')
			->willReturn([$this->progress(1), $this->progress(2), $this->progress(4)]);
		$open = $this->examSession(9, 3, null);
		$this->sessionMapper->method('findOpenExamByUserAndLesson')->with('fils', 3)->willReturn($open);
		$this->sessionMapper->expects($this->never())->method('insert');
		$question = [
			'wordId' => 2,
			'exercise' => 'typing',
			'direction' => 'fr_en',
			'prompt' => 'la table',
			'index' => 2,
			'total' => 3,
		];
		$this->sessionService->expects($this->once())->method('getSession')
			->with('fils', 9, self::TODAY)
			->willReturn([
				'sessionId' => 9,
				'kind' => 'exam',
				'finished' => false,
				'question' => $question,
				'index' => 2,
				'total' => 3,
			]);

		$result = $this->service->startExam('fils', 3, self::TODAY);

		$this->assertSame(9, $result['sessionId']);
		$this->assertSame(3, $result['lessonId']);
		$this->assertSame('Unit 2 — School', $result['lessonTitle']);
		$this->assertSame($question, $result['question']);
		$this->assertSame(['passPercent' => 80, 'required' => 3, 'total' => 3], $result['exam']);
	}

	public function testStartExamRefusesSameDayAfterFailure(): void {
		$lesson = $this->lesson(3);
		$this->givenLibrary([$lesson], [3 => [$this->word(1, 3), $this->word(2, 3)]]);
		$this->progressMapper->method('findByUser')->with('fils')
			->willReturn([$this->progress(1), $this->progress(2)]);
		$this->sessionMapper->method('findOpenExamByUserAndLesson')->willReturn(null);
		$this->sessionMapper->method('findFinishedExamsByUser')->with('fils')->willReturn([
			$this->examSession(11, 3, new DateTime('2027-01-15T08:30:00+00:00'), 0, 2, 1),
		]);
		$this->sessionMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('Réessaie demain');
		$this->service->startExam('fils', 3, self::TODAY);
	}

	public function testStartExamAllowsNextDayAfterFailure(): void {
		$lesson = $this->lesson(3);
		$this->givenLibrary([$lesson], [3 => [$this->word(1, 3), $this->word(2, 3)]]);
		$this->progressMapper->method('findByUser')->with('fils')
			->willReturn([$this->progress(1), $this->progress(2)]);
		$this->sessionMapper->method('findOpenExamByUserAndLesson')->willReturn(null);
		$this->sessionMapper->method('findFinishedExamsByUser')->with('fils')->willReturn([
			$this->examSession(11, 3, new DateTime('2027-01-14T08:30:00+00:00'), 0, 2, 1),
		]);
		$this->sessionMapper->expects($this->once())->method('insert')
			->willReturnCallback(static function (Session $session): Session {
				$session->setId(78);
				return $session;
			});
		$this->sessionService->method('getSession')->willReturn([
			'sessionId' => 78,
			'kind' => 'exam',
			'finished' => false,
			'question' => ['wordId' => 1, 'exercise' => 'typing'],
			'index' => 1,
			'total' => 2,
		]);

		$result = $this->service->startExam('fils', 3, self::TODAY);

		$this->assertSame(78, $result['sessionId']);
	}

	public function testStartExamAllowsReexamSameDayAfterSuccess(): void {
		$lesson = $this->lesson(3);
		$this->givenLibrary([$lesson], [3 => [$this->word(1, 3), $this->word(2, 3)]]);
		$this->progressMapper->method('findByUser')->with('fils')
			->willReturn([$this->progress(1), $this->progress(2)]);
		$this->sessionMapper->method('findOpenExamByUserAndLesson')->willReturn(null);
		$this->sessionMapper->method('findFinishedExamsByUser')->with('fils')->willReturn([
			$this->examSession(12, 3, new DateTime('2027-01-15T08:30:00+00:00'), 1, 2, 2),
		]);
		$this->sessionMapper->expects($this->once())->method('insert')
			->willReturnCallback(static function (Session $session): Session {
				$session->setId(79);
				return $session;
			});
		$this->sessionService->method('getSession')->willReturn([
			'sessionId' => 79,
			'kind' => 'exam',
			'finished' => false,
			'question' => ['wordId' => 1, 'exercise' => 'typing'],
			'index' => 1,
			'total' => 2,
		]);

		$result = $this->service->startExam('fils', 3, self::TODAY);

		$this->assertSame(79, $result['sessionId']);
	}

	public function testStartExamAllowsNewAttemptWhenPreviousFailureIsAnotherLesson(): void {
		$lesson = $this->lesson(3);
		$this->givenLibrary([$lesson], [3 => [$this->word(1, 3)]]);
		$this->progressMapper->method('findByUser')->with('fils')
			->willReturn([$this->progress(1)]);
		$this->sessionMapper->method('findOpenExamByUserAndLesson')->willReturn(null);
		$this->sessionMapper->method('findFinishedExamsByUser')->with('fils')->willReturn([
			$this->examSession(11, 99, new DateTime('2027-01-15T08:30:00+00:00'), 0, 1, 0),
		]);
		$this->sessionMapper->expects($this->once())->method('insert')
			->willReturnCallback(static function (Session $session): Session {
				$session->setId(80);
				return $session;
			});
		$this->sessionService->method('getSession')->willReturn([
			'sessionId' => 80,
			'kind' => 'exam',
			'finished' => false,
			'question' => ['wordId' => 1, 'exercise' => 'dictation'],
			'index' => 1,
			'total' => 1,
		]);

		$result = $this->service->startExam('fils', 3, self::TODAY);

		$this->assertSame(80, $result['sessionId']);
		$this->assertSame(1, $result['exam']['required']);
	}

	// --- getExamStatuses ---

	public function testStatusForLockedLessonAndEmptyLesson(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'papa', 1),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1), $this->word(2, 1)],
			2 => [],
		];
		$this->sessionMapper->method('findByUserAndKind')->with('fils', Session::KIND_EXAM)->willReturn([]);
		$statuses = $this->service->getExamStatuses(
			'fils',
			['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson],
			[1 => $this->progress(1)],
			self::TODAY,
		);

		$this->assertSame([
			'unlocked' => false,
			'locked' => false,
			'open' => false,
			'validated' => false,
			'validatedAt' => null,
			'attempts' => 0,
			'lastPercent' => null,
			'lastAttemptAt' => null,
			'bestPercent' => null,
			'canRetry' => false,
			'retryFrom' => null,
			'required' => 2,
			'passPercent' => 80,
		], $statuses[1]);
		$this->assertSame([
			'unlocked' => false,
			'locked' => true,
			'open' => false,
			'validated' => false,
			'validatedAt' => null,
			'attempts' => 0,
			'lastPercent' => null,
			'lastAttemptAt' => null,
			'bestPercent' => null,
			'canRetry' => false,
			'retryFrom' => null,
			'required' => 0,
			'passPercent' => 80,
		], $statuses[2]);
	}

	public function testStatusForUnlockedLessonWithNoAttemptYet(): void {
		$lessons = [$this->lesson(1, 'Unit 1', 'papa')];
		$wordsByLesson = [1 => [$this->word(1, 1), $this->word(2, 1)]];
		$this->sessionMapper->method('findByUserAndKind')->willReturn([]);

		$statuses = $this->service->getExamStatuses(
			'fils',
			['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson],
			[1 => $this->progress(1), 2 => $this->progress(2)],
			self::TODAY,
		);

		$this->assertTrue($statuses[1]['unlocked']);
		$this->assertFalse($statuses[1]['locked']);
		$this->assertFalse($statuses[1]['open']);
		$this->assertFalse($statuses[1]['validated']);
		$this->assertSame(0, $statuses[1]['attempts']);
		$this->assertTrue($statuses[1]['canRetry']);
		$this->assertNull($statuses[1]['retryFrom']);
		$this->assertSame(2, $statuses[1]['required']);
	}

	public function testStatusAggregatesValidatedAtAttemptsBestScoreAndOpenExam(): void {
		$lessons = [$this->lesson(1, 'Unit 1', 'fils')];
		$wordsByLesson = [1 => array_map(fn (int $i): Word => $this->word($i, 1), range(1, 10))];
		$progress = [];
		for ($i = 1; $i <= 10; $i++) {
			$progress[$i] = $this->progress($i);
		}
		$sessions = [
			// Deliberately unsorted: the status must sort by finished_at then id.
			$this->examSession(12, 1, new DateTime('2027-01-10T10:00:00+00:00'), 1, 10, 10),
			$this->examSession(10, 1, new DateTime('2027-01-08T17:12:00+00:00'), 0, 10, 7),
			$this->examSession(13, 1, null),
			$this->examSession(11, 1, new DateTime('2027-01-09T16:05:00+00:00'), 1, 10, 9),
			$this->examSession(20, 2, new DateTime('2027-01-11T10:00:00+00:00'), 1, 2, 2),
		];
		$this->sessionMapper->method('findByUserAndKind')->with('fils', Session::KIND_EXAM)->willReturn($sessions);

		$statuses = $this->service->getExamStatuses(
			'fils',
			['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson],
			$progress,
			self::TODAY,
		);

		$this->assertSame([
			'unlocked' => true,
			'locked' => false,
			'open' => true,
			'validated' => true,
			'validatedAt' => '2027-01-09T16:05:00+00:00',
			'attempts' => 3,
			'lastPercent' => 100,
			'lastAttemptAt' => '2027-01-10T10:00:00+00:00',
			'bestPercent' => 100,
			'canRetry' => true,
			'retryFrom' => null,
			'required' => 8,
			'passPercent' => 80,
		], $statuses[1]);
	}

	public function testStatusBlocksRetryForSameDayFailureAndRewardsKeepingValidation(): void {
		$lessons = [$this->lesson(1, 'Unit 1', 'fils')];
		$wordsByLesson = [1 => array_map(fn (int $i): Word => $this->word($i, 1), range(1, 10))];
		$progress = [];
		for ($i = 1; $i <= 10; $i++) {
			$progress[$i] = $this->progress($i);
		}
		$sessions = [
			$this->examSession(10, 1, new DateTime('2027-01-08T17:12:00+00:00'), 0, 10, 7),
			$this->examSession(11, 1, new DateTime('2027-01-09T16:05:00+00:00'), 1, 10, 9),
			$this->examSession(12, 1, new DateTime('2027-01-15T09:00:00+00:00'), 0, 10, 7),
		];
		$this->sessionMapper->method('findByUserAndKind')->willReturn($sessions);

		$statuses = $this->service->getExamStatuses(
			'fils',
			['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson],
			$progress,
			self::TODAY,
		);

		$this->assertTrue($statuses[1]['validated']);
		$this->assertSame('2027-01-09T16:05:00+00:00', $statuses[1]['validatedAt']);
		$this->assertSame(3, $statuses[1]['attempts']);
		$this->assertSame(70, $statuses[1]['lastPercent']);
		$this->assertSame(90, $statuses[1]['bestPercent']);
		$this->assertSame('2027-01-15T09:00:00+00:00', $statuses[1]['lastAttemptAt']);
		$this->assertFalse($statuses[1]['canRetry']);
		$this->assertSame('2027-01-16', $statuses[1]['retryFrom']);
	}

	public function testStatusAllowsRetryWhenLastFailureWasYesterday(): void {
		$lessons = [$this->lesson(1, 'Unit 1', 'fils')];
		$wordsByLesson = [1 => [$this->word(1, 1)]];
		$sessions = [
			$this->examSession(12, 1, new DateTime('2027-01-14T09:00:00+00:00'), 0, 1, 0),
		];
		$this->sessionMapper->method('findByUserAndKind')->willReturn($sessions);

		$statuses = $this->service->getExamStatuses(
			'fils',
			['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson],
			[1 => $this->progress(1)],
			self::TODAY,
		);

		$this->assertTrue($statuses[1]['canRetry']);
		$this->assertNull($statuses[1]['retryFrom']);
		$this->assertFalse($statuses[1]['validated']);
		$this->assertSame(0, $statuses[1]['lastPercent']);
	}

	public function testStatusLocksNextLessonUntilPreviousExamIsPassed(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1)],
			2 => [$this->word(2, 2)],
		];
		$progress = [1 => $this->progress(1), 2 => $this->progress(2)];
		$this->sessionMapper->method('findByUserAndKind')->willReturn([]);

		$statuses = $this->service->getExamStatuses(
			'fils',
			['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson],
			$progress,
			self::TODAY,
		);

		$this->assertFalse($statuses[1]['locked']);
		$this->assertTrue($statuses[1]['canRetry']);
		$this->assertTrue($statuses[2]['unlocked']);
		$this->assertTrue($statuses[2]['locked']);
		$this->assertFalse($statuses[2]['canRetry']);
		$this->assertNull($statuses[2]['retryFrom']);
		$this->assertFalse($statuses[2]['validated']);
	}

	public function testStatusUnlocksNextLessonOncePreviousExamPassed(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1)],
			2 => [$this->word(2, 2)],
		];
		$progress = [1 => $this->progress(1), 2 => $this->progress(2)];
		$this->sessionMapper->method('findByUserAndKind')->willReturn([
			$this->examSession(12, 1, new DateTime('2027-01-14T09:00:00+00:00'), 1, 1, 1),
		]);

		$statuses = $this->service->getExamStatuses(
			'fils',
			['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson],
			$progress,
			self::TODAY,
		);

		$this->assertTrue($statuses[1]['validated']);
		$this->assertFalse($statuses[2]['locked']);
		$this->assertTrue($statuses[2]['canRetry']);
		$this->assertNull($statuses[2]['retryFrom']);
	}

	public function testStatusLockIsIndependentPerLanguagePair(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$lessons[1]->setSourceLang('de');
		$wordsByLesson = [
			1 => [$this->word(1, 1)],
			2 => [$this->word(2, 2)],
		];
		$progress = [1 => $this->progress(1), 2 => $this->progress(2)];
		$this->sessionMapper->method('findByUserAndKind')->willReturn([]);

		$statuses = $this->service->getExamStatuses(
			'fils',
			['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson],
			$progress,
			self::TODAY,
		);

		$this->assertFalse($statuses[1]['locked']);
		$this->assertFalse($statuses[2]['locked']);
		$this->assertTrue($statuses[2]['canRetry']);
	}

	public function testStatusAfterFailedExamResetNeedsWordsSeenAgainAndStillRefusesSameDayRetry(): void {
		$lessons = [$this->lesson(1, 'Unit 1', 'fils')];
		$wordsByLesson = [1 => [$this->word(1, 1)]];
		$sessions = [
			$this->examSession(12, 1, new DateTime('2027-01-15T09:00:00+00:00'), 0, 1, 0),
		];
		$this->sessionMapper->method('findByUserAndKind')->willReturn($sessions);

		// Progress rows were removed by the failed exam: the lesson is re-locked.
		$statuses = $this->service->getExamStatuses(
			'fils',
			['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson],
			[],
			self::TODAY,
		);
		$this->assertFalse($statuses[1]['unlocked']);
		$this->assertFalse($statuses[1]['validated']);
		$this->assertSame(1, $statuses[1]['attempts']);
		$this->assertFalse($statuses[1]['canRetry']);
		$this->assertNull($statuses[1]['retryFrom']);

		// Once all words are seen again the same day, the daily retry refusal remains.
		$statusesSeen = $this->service->getExamStatuses(
			'fils',
			['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson],
			[1 => $this->progress(1)],
			self::TODAY,
		);
		$this->assertTrue($statusesSeen[1]['unlocked']);
		$this->assertFalse($statusesSeen[1]['canRetry']);
		$this->assertSame('2027-01-16', $statusesSeen[1]['retryFrom']);
	}

	public function testStartExamRejectsLockedLesson(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$this->givenLibrary($lessons, [
			1 => [$this->word(1, 1)],
			2 => [$this->word(2, 2)],
		]);
		$this->sessionMapper->method('findFinishedExamsByUser')->with('fils')->willReturn([]);
		$this->progressMapper->expects($this->never())->method('findByUser');
		$this->sessionMapper->expects($this->never())->method('findOpenExamByUserAndLesson');
		$this->sessionMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('Réussis d\'abord l\'examen de la leçon précédente');
		$this->service->startExam('fils', 2, self::TODAY);
	}

	public function testStartExamAllowsLessonOncePreviousExamPassed(): void {
		$lessons = [
			$this->lesson(1, 'Unit 1', 'fils', 0),
			$this->lesson(2, 'Unit 2', 'fils', 1),
		];
		$this->givenLibrary($lessons, [
			1 => [$this->word(1, 1)],
			2 => [$this->word(2, 2)],
		]);
		$this->progressMapper->method('findByUser')->with('fils')
			->willReturn([$this->progress(1), $this->progress(2)]);
		$this->sessionMapper->method('findFinishedExamsByUser')->with('fils')->willReturn([
			$this->examSession(11, 1, new DateTime('2027-01-14T09:00:00+00:00'), 1, 1, 1),
		]);
		$this->sessionMapper->method('findOpenExamByUserAndLesson')->with('fils', 2)->willReturn(null);
		$this->sessionMapper->expects($this->once())->method('insert')
			->willReturnCallback(static function (Session $session): Session {
				$session->setId(81);
				return $session;
			});
		$this->sessionService->method('getSession')->willReturn([
			'sessionId' => 81,
			'kind' => 'exam',
			'finished' => false,
			'question' => ['wordId' => 2, 'exercise' => 'dictation'],
			'index' => 1,
			'total' => 1,
		]);

		$result = $this->service->startExam('fils', 2, self::TODAY);

		$this->assertSame(81, $result['sessionId']);
		$this->assertSame(2, $result['lessonId']);
	}
}
