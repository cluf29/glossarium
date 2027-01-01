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
use OCA\Glossarium\Db\Review;
use OCA\Glossarium\Db\ReviewMapper;
use OCA\Glossarium\Db\Session;
use OCA\Glossarium\Db\SessionMapper;
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\AnswerGrader;
use OCA\Glossarium\Service\ExamComposer;
use OCA\Glossarium\Service\ExerciseSelector;
use OCA\Glossarium\Service\GamificationService;
use OCA\Glossarium\Service\LibraryService;
use OCA\Glossarium\Service\QuizComposer;
use OCA\Glossarium\Service\SessionService;
use OCA\Glossarium\Service\SrsScheduler;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SessionServiceTest extends TestCase {
	private const TODAY = '2027-01-15';

	private SessionMapper&MockObject $sessionMapper;
	private ProgressMapper&MockObject $progressMapper;
	private ReviewMapper&MockObject $reviewMapper;
	private LibraryService&MockObject $libraryService;
	private IDBConnection&MockObject $db;
	private GamificationService&MockObject $gamificationService;
	private SessionService $service;

	protected function setUp(): void {
		$this->sessionMapper = $this->createMock(SessionMapper::class);
		$this->progressMapper = $this->createMock(ProgressMapper::class);
		$this->reviewMapper = $this->createMock(ReviewMapper::class);
		$this->libraryService = $this->createMock(LibraryService::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->gamificationService = $this->createMock(GamificationService::class);
		$this->gamificationService->method('getSnapshot')->willReturn($this->gamificationSnapshot());
		$this->gamificationService->method('xpGained')->willReturnCallback(
			static fn (int $firstTryCorrect, bool $isExam, bool $newLessonValidation): int =>
				max(0, $firstTryCorrect) * GamificationService::XP_PER_FIRST_TRY_CORRECT
				+ ($isExam ? 0 : GamificationService::XP_DAILY_SESSION_BONUS)
				+ ($newLessonValidation ? GamificationService::XP_LESSON_VALIDATED_BONUS : 0)
		);
		$scheduler = new SrsScheduler();
		$composer = new QuizComposer(
			new ExerciseSelector(static fn (array $items): array => $items),
			$scheduler,
		);
		$this->service = new SessionService(
			$this->sessionMapper,
			$this->progressMapper,
			$this->reviewMapper,
			$this->libraryService,
			$composer,
			new ExamComposer(static fn (array $items): array => $items),
			new AnswerGrader(),
			$scheduler,
			$this->db,
			$this->gamificationService,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function gamificationSnapshot(): array {
		return [
			'xp' => 140,
			'level' => 2,
			'levelName' => 'Apprenti',
			'levelMinXp' => 100,
			'nextLevelXp' => 250,
			'streak' => 1,
			'bestStreak' => 1,
			'daysActive' => 1,
			'sessionsFinished' => 1,
			'lessonsValidated' => 0,
			'badges' => [
				['id' => 'first-session', 'title' => 'Première session', 'emoji' => '🎉', 'unlocked' => true],
			],
		];
	}

	private function lesson(int $id, int $sortOrder = 0, ?string $title = null, string $owner = 'papa'): Lesson {
		$lesson = new Lesson();
		$lesson->setId($id);
		$lesson->setOwnerUserId($owner);
		$lesson->setTitle($title ?? 'Unit ' . $id);
		$lesson->setSourceLang('en');
		$lesson->setTargetLang('fr');
		$lesson->setSortOrder($sortOrder);
		$lesson->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		$lesson->setUpdatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $lesson;
	}

	private function word(int $id, int $lessonId, ?string $source = null, ?string $target = null): Word {
		$word = new Word();
		$word->setId($id);
		$word->setLessonId($lessonId);
		$word->setSourceText($source ?? 'word' . $id);
		$word->setTargetText($target ?? 'mot' . $id);
		$word->setSortOrder($id);
		$word->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $word;
	}

	private function progress(int $wordId, int $box = 1, string $dueDate = '2027-01-16', int $correct = 0, int $wrong = 0): Progress {
		$progress = new Progress();
		$progress->setWordId($wordId);
		$progress->setBox($box);
		$progress->setDueDate($dueDate);
		$progress->setCorrectCount($correct);
		$progress->setWrongCount($wrong);
		return $progress;
	}

	private function session(int $id, string $userId, array $queue, ?DateTime $finishedAt = null): Session {
		$session = new Session();
		$session->setId($id);
		$session->setUserId($userId);
		$session->setStartedAt(new DateTime('2027-01-15T08:00:00+00:00'));
		$session->setFinishedAt($finishedAt);
		$session->setQueue($queue);
		return $session;
	}

	private function examSession(
		int $id,
		string $userId,
		int $lessonId,
		array $queue,
		?DateTime $finishedAt = null,
		?int $passed = null,
		?int $scoreTotal = null,
		?int $scoreCorrect = null,
	): Session {
		$session = $this->session($id, $userId, $queue, $finishedAt);
		$session->setKind(Session::KIND_EXAM);
		$session->setLessonId($lessonId);
		$session->setPassed($passed);
		$session->setScoreTotal($scoreTotal);
		$session->setScoreCorrect($scoreCorrect);
		return $session;
	}

	private function dictationItem(int $wordId, bool $retry = false): array {
		return [
			'word_id' => $wordId,
			'exercise' => ExerciseSelector::EXERCISE_DICTATION,
			'is_retry' => $retry,
		];
	}

	private function qcmItem(int $wordId, array $optionIds, bool $retry = false): array {
		return [
			'word_id' => $wordId,
			'exercise' => ExerciseSelector::EXERCISE_QCM,
			'option_ids' => $optionIds,
			'is_retry' => $retry,
		];
	}

	private function typingItem(int $wordId, bool $retry = false): array {
		return [
			'word_id' => $wordId,
			'exercise' => ExerciseSelector::EXERCISE_TYPING,
			'is_retry' => $retry,
		];
	}

	private function review(int $wordId, string $result, string $exercise = 'qcm', int $boxBefore = 0, int $boxAfter = 1): Review {
		$review = new Review();
		$review->setWordId($wordId);
		$review->setResult($result);
		$review->setExercise($exercise);
		$review->setBoxBefore($boxBefore);
		$review->setBoxAfter($boxAfter);
		return $review;
	}

	/** @param Lesson[] $lessons @param array<int, Word[]> $wordsByLesson */
	private function givenLibrary(array $lessons, array $wordsByLesson): void {
		$this->libraryService->method('getAccessibleLibrary')
			->willReturn(['lessons' => $lessons, 'wordsByLesson' => $wordsByLesson]);
	}

	private function allowSessionUpdate(?callable $onUpdate = null): void {
		$this->sessionMapper->method('update')->willReturnCallback(
			function (Session $session) use ($onUpdate): Session {
				if ($onUpdate !== null) {
					$onUpdate($session);
				}
				return $session;
			}
		);
	}

	// --- create / resume ---

	public function testCreateSessionComposesQueueAndBuildsQuestionWithoutAnswer(): void {
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
			$this->word(3, 1, 'dog', 'chien'),
			$this->word(4, 1, 'house', 'maison'),
		];
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->sessionMapper->method('findOpenByUser')->with('fils')->willReturn(null);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([]);

		$inserted = null;
		$this->sessionMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Session $session) use (&$inserted): Session {
				$inserted = $session;
				$session->setId(42);
				return $session;
			});

		$result = $this->service->createOrResume('fils', self::TODAY);

		$this->assertSame(42, $result['sessionId']);
		$question = $result['question'];
		$this->assertNotNull($question);
		$this->assertSame(['wordId', 'exercise', 'direction', 'prompt', 'options', 'index', 'total'], array_keys($question));
		$this->assertSame(1, $question['wordId']);
		$this->assertSame('qcm', $question['exercise']);
		$this->assertSame('en_fr', $question['direction']);
		$this->assertSame('apple', $question['prompt']);
		$this->assertSame(1, $question['index']);
		$this->assertSame(4, $question['total']);
		$this->assertCount(4, $question['options']);
		foreach ($question['options'] as $option) {
			$this->assertSame(['wordId', 'text'], array_keys($option));
		}
		$this->assertArrayNotHasKey('correct', $question);
		$this->assertArrayNotHasKey('expected', $question);
		$this->assertArrayNotHasKey('answer', $question);

		$this->assertInstanceOf(Session::class, $inserted);
		$this->assertSame('fils', $inserted->getUserId());
		$this->assertSame(Session::KIND_DAILY, $inserted->getKind());
		$this->assertNull($inserted->getFinishedAt());
		$this->assertSame('UTC', $inserted->getStartedAt()->getTimezone()->getName());
		$queue = $inserted->getQueue();
		$this->assertCount(4, $queue);
		$this->assertSame([1, 2, 3, 4], array_column($queue, 'word_id'));
		$this->assertSame(array_fill(0, 4, false), array_column($queue, 'is_retry'));
	}

	public function testTypingQuestionDoesNotLeakSourceAnswer(): void {
		$this->givenLibrary(
			[$this->lesson(1)],
			[1 => [$this->word(1, 1, 'apple', 'pomme')]],
		);
		$this->sessionMapper->method('findOpenByUser')->willReturn(null);
		$this->progressMapper->method('findByUser')->willReturn([]);
		$this->sessionMapper->method('insert')->willReturnCallback(static function (Session $session): Session {
			$session->setId(7);
			return $session;
		});

		$result = $this->service->createOrResume('fils', self::TODAY);

		$question = $result['question'];
		$this->assertSame(['wordId', 'exercise', 'direction', 'prompt', 'index', 'total'], array_keys($question));
		$this->assertSame('typing', $question['exercise']);
		$this->assertSame('fr_en', $question['direction']);
		$this->assertSame('pomme', $question['prompt']);
		$this->assertStringNotContainsString('apple', json_encode($question));
	}

	public function testCreateOrResumeReturnsExistingOpenSession(): void {
		$session = $this->session(7, 'fils', [
			$this->qcmItem(1, [1, 2]),
			$this->typingItem(2),
		]);
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		];
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->sessionMapper->method('findOpenByUser')->with('fils')->willReturn($session);
		$this->reviewMapper->method('countBySession')->with(7)->willReturn(1);
		$this->sessionMapper->expects($this->never())->method('insert');
		$this->sessionMapper->expects($this->never())->method('update');
		$this->progressMapper->expects($this->never())->method('findByUser');

		$result = $this->service->createOrResume('fils', self::TODAY);

		$this->assertSame(7, $result['sessionId']);
		$this->assertSame(1, $result['question']['wordId']);
		$this->assertSame(2, $result['question']['index']);
		$this->assertSame(3, $result['question']['total']);
	}

	public function testCreateOrResumeWithNothingToDoReturnsNullSessionAndQuestion(): void {
		$words = [$this->word(1, 1)];
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->sessionMapper->method('findOpenByUser')->willReturn(null);
		$this->progressMapper->method('findByUser')->willReturn([
			$this->progress(1, 2, '2027-01-16'),
		]);
		$this->sessionMapper->expects($this->never())->method('insert');

		$result = $this->service->createOrResume('fils', self::TODAY);

		$this->assertSame(['sessionId' => null, 'question' => null], $result);
	}

	public function testCreateOrResumeSanitizedEmptyOpenSessionIsReplacedByFreshOne(): void {
		$stale = $this->session(7, 'fils', [$this->qcmItem(99, [99, 98])]);
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		];
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->sessionMapper->method('findOpenByUser')->with('fils')->willReturn($stale);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([]);
		$this->sessionMapper->expects($this->once())->method('insert')
			->willReturnCallback(static function (Session $session): Session {
				$session->setId(50);
				return $session;
			});

		$result = $this->service->createOrResume('fils', self::TODAY);

		$this->assertSame(50, $result['sessionId']);
		$this->assertNotNull($stale->getFinishedAt());
		$this->assertSame([], $stale->getQueue());
	}

	// --- getSession ---

	public function testGetSessionReturnsStateForOwner(): void {
		$session = $this->session(9, 'fils', [$this->qcmItem(1, [1, 2])]);
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		];
		$this->sessionMapper->method('find')->with(9)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->reviewMapper->method('countBySession')->with(9)->willReturn(0);
		$this->sessionMapper->expects($this->never())->method('update');

		$state = $this->service->getSession('fils', 9);

		$this->assertSame([
			'sessionId' => 9,
			'kind' => 'daily',
			'finished' => false,
			'question' => [
				'wordId' => 1,
				'exercise' => 'qcm',
				'direction' => 'en_fr',
				'prompt' => 'apple',
				'options' => [
					['wordId' => 1, 'text' => 'pomme'],
					['wordId' => 2, 'text' => 'chat'],
				],
				'index' => 1,
				'total' => 1,
			],
			'index' => 1,
			'total' => 1,
		], $state);
	}

	public function testGetSessionOfAnotherUserThrowsNotFound(): void {
		$session = $this->session(9, 'fils', [$this->typingItem(1)]);
		$this->sessionMapper->method('find')->with(9)->willReturn($session);
		$this->libraryService->expects($this->never())->method('getAccessibleLibrary');

		$this->expectException(NotFoundException::class);
		$this->service->getSession('autre', 9);
	}

	public function testGetSessionMissingThrowsNotFound(): void {
		$this->sessionMapper->method('find')->with(9)->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(NotFoundException::class);
		$this->service->getSession('fils', 9);
	}

	public function testGetSessionFinishedReturnsSummary(): void {
		$session = $this->session(9, 'fils', [], new DateTime('2027-01-15T08:30:00+00:00'));
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		];
		$this->sessionMapper->method('find')->with(9)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->reviewMapper->method('countBySession')->with(9)->willReturn(3);
		$this->reviewMapper->method('findBySession')->with(9)->willReturn([
			$this->review(1, 'wrong'),
			$this->review(1, 'ok'),
			$this->review(2, 'ok'),
		]);

		$state = $this->service->getSession('fils', 9);

		$this->assertTrue($state['finished']);
		$this->assertNull($state['question']);
		$this->assertSame(3, $state['index']);
		$this->assertSame(3, $state['total']);
		$this->assertSame([
			'total' => 2,
			'firstTryCorrect' => 1,
			'wrongWords' => [
				['wordId' => 1, 'sourceText' => 'apple', 'targetText' => 'pomme'],
			],
			'xpGained' => 30,
			'gamification' => $this->gamificationSnapshot(),
		], $state['summary']);
	}

	public function testGetSessionSanitizesDeletedWordOnTheFly(): void {
		$session = $this->session(9, 'fils', [
			$this->qcmItem(99, [99, 1]),
			$this->typingItem(2),
		]);
		$words = [$this->word(2, 1, 'cat', 'chat')];
		$this->sessionMapper->method('find')->with(9)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->reviewMapper->method('countBySession')->with(9)->willReturn(0);
		$updated = 0;
		$this->sessionMapper->expects($this->once())->method('update')
			->willReturnCallback(function (Session $s) use (&$updated): Session {
				$updated++;
				return $s;
			});

		$state = $this->service->getSession('fils', 9);

		$this->assertSame(1, $updated);
		$this->assertSame($this->typingItem(2), $session->getQueue()[0]);
		$this->assertCount(1, $session->getQueue());
		$this->assertSame(2, $state['question']['wordId']);
		$this->assertSame('typing', $state['question']['exercise']);
		$this->assertSame(1, $state['index']);
		$this->assertSame(1, $state['total']);
	}

	public function testGetSessionFinishesWhenAllQueueWordsDisappeared(): void {
		$session = $this->session(9, 'fils', [$this->qcmItem(99, [99, 98])]);
		$words = [$this->word(1, 1)];
		$this->sessionMapper->method('find')->with(9)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->reviewMapper->method('countBySession')->with(9)->willReturn(0);
		$this->reviewMapper->method('findBySession')->with(9)->willReturn([]);
		$this->sessionMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Session $s): Session => $s);

		$state = $this->service->getSession('fils', 9);

		$this->assertTrue($state['finished']);
		$this->assertNull($state['question']);
		$this->assertNotNull($session->getFinishedAt());
		$this->assertSame([], $session->getQueue());
		$this->assertSame([
			'total' => 0,
			'firstTryCorrect' => 0,
			'wrongWords' => [],
			'xpGained' => 20,
			'gamification' => $this->gamificationSnapshot(),
		], $state['summary']);
	}

	public function testGetSessionDegradesBrokenQcmToTyping(): void {
		$session = $this->session(9, 'fils', [$this->qcmItem(1, [1, 99])]);
		$words = [$this->word(1, 1, 'apple', 'pomme')];
		$this->sessionMapper->method('find')->with(9)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->reviewMapper->method('countBySession')->with(9)->willReturn(0);
		$this->sessionMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Session $s): Session => $s);

		$state = $this->service->getSession('fils', 9);

		$this->assertSame($this->typingItem(1), $session->getQueue()[0]);
		$this->assertSame('typing', $state['question']['exercise']);
		$this->assertSame('fr_en', $state['question']['direction']);
		$this->assertSame('pomme', $state['question']['prompt']);
		$this->assertArrayNotHasKey('options', $state['question']);
	}

	public function testGetOpenSessionStateReturnsNullWhenFinishedBySanitize(): void {
		$session = $this->session(9, 'fils', [$this->typingItem(99)]);
		$this->sessionMapper->method('findOpenByUser')->with('fils')->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => [$this->word(1, 1)]]);
		$this->sessionMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Session $s): Session => $s);

		$this->assertNull($this->service->getOpenSessionState('fils'));
	}

	// --- answer ---

	public function testAnswerCorrectQcmUpdatesProgressShiftQueueAndReturnsNext(): void {
		$session = $this->session(5, 'fils', [
			$this->qcmItem(1, [1, 2, 3, 4]),
			$this->typingItem(2),
		]);
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
			$this->word(3, 1, 'dog', 'chien'),
			$this->word(4, 1, 'house', 'maison'),
		];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn(null);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$insertedProgress = null;
		$this->progressMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Progress $progress) use (&$insertedProgress): Progress {
				$insertedProgress = $progress;
				$progress->setId(1);
				return $progress;
			});
		$insertedReview = null;
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Review $review) use (&$insertedReview): Review {
				$insertedReview = $review;
				$review->setId(1);
				return $review;
			});

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 1], self::TODAY);

		$this->assertTrue($result['correct']);
		$this->assertSame('pomme', $result['expected']);
		$this->assertArrayNotHasKey('summary', $result);
		$this->assertNotNull($result['next']);
		$this->assertSame(2, $result['next']['wordId']);
		$this->assertSame('typing', $result['next']['exercise']);
		$this->assertSame('fr_en', $result['next']['direction']);
		$this->assertSame('chat', $result['next']['prompt']);
		$this->assertSame(2, $result['next']['index']);
		$this->assertSame(2, $result['next']['total']);
		$this->assertStringNotContainsString('"word2"', json_encode($result['next']));

		$this->assertInstanceOf(Progress::class, $insertedProgress);
		$this->assertSame('fils', $insertedProgress->getUserId());
		$this->assertSame(1, $insertedProgress->getWordId());
		$this->assertSame(1, $insertedProgress->getBox());
		$this->assertSame('2027-01-16', $insertedProgress->getDueDate());
		$this->assertSame(1, $insertedProgress->getCorrectCount());
		$this->assertSame(0, $insertedProgress->getWrongCount());
		$this->assertSame('UTC', $insertedProgress->getCreatedAt()->getTimezone()->getName());
		$this->assertNotNull($insertedProgress->getLastReviewedAt());

		$this->assertInstanceOf(Review::class, $insertedReview);
		$this->assertSame('fils', $insertedReview->getUserId());
		$this->assertSame(1, $insertedReview->getWordId());
		$this->assertSame(5, $insertedReview->getSessionId());
		$this->assertSame('ok', $insertedReview->getResult());
		$this->assertSame('qcm', $insertedReview->getExercise());
		$this->assertSame(0, $insertedReview->getBoxBefore());
		$this->assertSame(1, $insertedReview->getBoxAfter());

		$this->assertSame([$this->typingItem(2)], $session->getQueue());
		$this->assertNull($session->getFinishedAt());
	}

	public function testAnswerWrongNewWordCreatesBoxOneAndAppendsRetry(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2])]);
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn(null);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);

		$insertedProgress = null;
		$this->progressMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Progress $progress) use (&$insertedProgress): Progress {
				$insertedProgress = $progress;
				return $progress;
			});
		$insertedReview = null;
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Review $review) use (&$insertedReview): Review {
				$insertedReview = $review;
				return $review;
			});

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 2], self::TODAY);

		$this->assertFalse($result['correct']);
		$this->assertSame('pomme', $result['expected']);
		$this->assertNotNull($result['next']);
		$this->assertSame(1, $result['next']['wordId']);
		$this->assertSame('qcm', $result['next']['exercise']);
		$this->assertSame(2, $result['next']['index']);
		$this->assertSame(2, $result['next']['total']);
		$this->assertSame([$this->qcmItem(1, [1, 2], true)], $session->getQueue());
		$this->assertNull($session->getFinishedAt());

		$this->assertSame(1, $insertedProgress->getBox());
		$this->assertSame('2027-01-16', $insertedProgress->getDueDate());
		$this->assertSame(0, $insertedProgress->getCorrectCount());
		$this->assertSame(1, $insertedProgress->getWrongCount());
		$this->assertArrayHasKey('box', $insertedProgress->getUpdatedFields());
		$this->assertArrayHasKey('correctCount', $insertedProgress->getUpdatedFields());
		$this->assertArrayHasKey('wrongCount', $insertedProgress->getUpdatedFields());
		$this->assertSame('wrong', $insertedReview->getResult());
		$this->assertSame(0, $insertedReview->getBoxBefore());
		$this->assertSame(1, $insertedReview->getBoxAfter());
		$this->assertArrayHasKey('boxBefore', $insertedReview->getUpdatedFields());
		$this->assertArrayHasKey('boxAfter', $insertedReview->getUpdatedFields());
	}

	public function testFirstEverAnswerInsertsReviewWithBoxBeforeZeroWithoutFailing(): void {
		$session = $this->session(5, 'fils', [$this->typingItem(1)]);
		$words = [$this->word(1, 1, 'apple', 'pomme')];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn(null);
		$this->progressMapper->expects($this->once())->method('insert')
			->willReturnCallback(static fn (Progress $p): Progress => $p);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->reviewMapper->method('findBySession')->with(5)->willReturn([
			$this->review(1, 'ok', 'typing', 0, 1),
		]);
		$capturedReview = null;
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Review $review) use (&$capturedReview): Review {
				$capturedReview = $review;
				return $review;
			});

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 'apple'], self::TODAY);

		$this->assertTrue($result['correct']);
		$this->assertInstanceOf(Review::class, $capturedReview);
		$this->assertSame(0, $capturedReview->getBoxBefore());
		$this->assertSame(1, $capturedReview->getBoxAfter());
		$updatedFields = $capturedReview->getUpdatedFields();
		$this->assertArrayHasKey('boxBefore', $updatedFields);
		$this->assertArrayHasKey('boxAfter', $updatedFields);
	}

	public function testAnswerRollsBackAndSkipsProgressWhenReviewInsertFails(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2])]);
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn(null);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->method('inTransaction')->willReturn(true);
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');
		$this->reviewMapper->expects($this->once())->method('insert')
			->willThrowException(new \RuntimeException('insert failed'));
		$this->progressMapper->expects($this->never())->method('insert');
		$this->progressMapper->expects($this->never())->method('update');
		$this->sessionMapper->expects($this->never())->method('update');

		try {
			$this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 1], self::TODAY);
			$this->fail('The insert failure must be propagated');
		} catch (\RuntimeException $e) {
			$this->assertSame('insert failed', $e->getMessage());
		}
	}

	public function testAnswerWrongResetsExistingBoxThreeToBoxOne(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2])]);
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		];
		$progress = $this->progress(1, 3, '2027-01-14', 2, 1);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn($progress);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->progressMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Progress $p): Progress => $p);
		$review = null;
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Review $r) use (&$review): Review {
				$review = $r;
				return $r;
			});

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 2], self::TODAY);

		$this->assertFalse($result['correct']);
		$this->assertSame(1, $progress->getBox());
		$this->assertSame('2027-01-16', $progress->getDueDate());
		$this->assertSame(2, $progress->getCorrectCount());
		$this->assertSame(2, $progress->getWrongCount());
		$this->assertSame('wrong', $review->getResult());
		$this->assertSame(3, $review->getBoxBefore());
		$this->assertSame(1, $review->getBoxAfter());
		$this->assertSame([$this->qcmItem(1, [1, 2], true)], $session->getQueue());
	}

	public function testAnswerCorrectBoxFourMovesToBoxFiveAndFinishesWithSummary(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2])]);
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		];
		$progress = $this->progress(1, 4, '2027-01-14', 3, 0);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn($progress);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->progressMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Progress $p): Progress => $p);
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(static fn (Review $r): Review => $r);
		$this->reviewMapper->method('findBySession')->with(5)->willReturn([
			$this->review(1, 'ok', 'qcm', 4, 5),
		]);

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 1], self::TODAY);

		$this->assertTrue($result['correct']);
		$this->assertSame('pomme', $result['expected']);
		$this->assertNull($result['next']);
		$this->assertSame([
			'total' => 1,
			'firstTryCorrect' => 1,
			'wrongWords' => [],
			'xpGained' => 30,
			'gamification' => $this->gamificationSnapshot(),
		], $result['summary']);
		$this->assertSame(5, $progress->getBox());
		$this->assertSame('2027-02-19', $progress->getDueDate());
		$this->assertSame(4, $progress->getCorrectCount());
		$this->assertSame([] , $session->getQueue());
		$this->assertNotNull($session->getFinishedAt());
	}

	public function testRetryAnswerDoesNotChangePlanning(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2], true)]);
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		];
		$progress = $this->progress(1, 1, '2027-01-16', 0, 1);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn($progress);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(1);
		$this->progressMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Progress $p): Progress => $p);
		$inserted = null;
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Review $r) use (&$inserted): Review {
				$inserted = $r;
				return $r;
			});
		$this->reviewMapper->method('findBySession')->with(5)->willReturn([
			$this->review(1, 'wrong', 'qcm', 0, 1),
			$this->review(1, 'ok', 'qcm', 1, 1),
		]);

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 1], '2027-01-20');

		$this->assertTrue($result['correct']);
		$this->assertNull($result['next']);
		// Planning is frozen: box and due date were decided on the first answer.
		$this->assertSame(1, $progress->getBox());
		$this->assertSame('2027-01-16', $progress->getDueDate());
		$this->assertSame(1, $progress->getCorrectCount());
		$this->assertSame(1, $progress->getWrongCount());
		$this->assertSame('ok', $inserted->getResult());
		$this->assertSame(1, $inserted->getBoxBefore());
		$this->assertSame(1, $inserted->getBoxAfter());
		$this->assertSame([
			'total' => 1,
			'firstTryCorrect' => 0,
			'wrongWords' => [['wordId' => 1, 'sourceText' => 'apple', 'targetText' => 'pomme']],
			'xpGained' => 20,
			'gamification' => $this->gamificationSnapshot(),
		], $result['summary']);
	}

	public function testSecondWrongRetryIsNotRequeued(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2], true)]);
		$words = [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		];
		$progress = $this->progress(1, 1, '2027-01-16', 0, 1);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn($progress);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(1);
		$this->progressMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Progress $p): Progress => $p);
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(static fn (Review $r): Review => $r);
		$this->reviewMapper->method('findBySession')->with(5)->willReturn([
			$this->review(1, 'wrong', 'qcm', 0, 1),
			$this->review(1, 'wrong', 'qcm', 1, 1),
		]);

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 2], '2027-01-20');

		$this->assertFalse($result['correct']);
		$this->assertNull($result['next']);
		$this->assertSame([], $session->getQueue());
		$this->assertNotNull($session->getFinishedAt());
		$this->assertSame(1, $progress->getBox());
		$this->assertSame('2027-01-16', $progress->getDueDate());
		$this->assertSame(2, $progress->getWrongCount());
		$this->assertCount(1, $result['summary']['wrongWords']);
	}

	public function testAnswerTypingAcceptsNormalizedVariantAndReportsExpected(): void {
		$session = $this->session(5, 'fils', [$this->typingItem(1)]);
		$words = [$this->word(1, 1, "(one) o'clock", 'une heure')];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn(null);
		$this->progressMapper->method('insert')->willReturnCallback(static function (Progress $p): Progress {
			return $p;
		});
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(static fn (Review $r): Review => $r);
		$this->reviewMapper->method('findBySession')->with(5)->willReturn([
			$this->review(1, 'ok', 'typing'),
		]);

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => ' O’Clock! '], self::TODAY);

		$this->assertTrue($result['correct']);
		$this->assertSame("(one) o'clock", $result['expected']);
		$this->assertNull($result['next']);
		$this->assertSame(1, $result['summary']['firstTryCorrect']);
	}

	public function testAnswerWrongTypingReportsExpectedAndAppendsRetry(): void {
		$session = $this->session(5, 'fils', [$this->typingItem(1)]);
		$words = [$this->word(1, 1, "(one) o'clock", 'une heure')];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn(null);
		$this->progressMapper->method('insert')->willReturnCallback(static fn (Progress $p): Progress => $p);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(static fn (Review $r): Review => $r);

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 'clock'], self::TODAY);

		$this->assertFalse($result['correct']);
		$this->assertSame("(one) o'clock", $result['expected']);
		$this->assertNotNull($result['next']);
		$this->assertSame('typing', $result['next']['exercise']);
		$this->assertSame(2, $result['next']['index']);
		$this->assertSame(2, $result['next']['total']);
		$this->assertSame([$this->typingItem(1, true)], $session->getQueue());
	}

	public function testAnswerRemovesDeletedWordBeforeGradingCurrentQuestion(): void {
		$session = $this->session(5, 'fils', [
			$this->qcmItem(99, [99, 1]),
			$this->typingItem(2),
		]);
		$words = [$this->word(2, 1, 'cat', 'chat')];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		// One update for sanitize, one for the answer.
		$this->sessionMapper->expects($this->exactly(2))->method('update')
			->willReturnCallback(static fn (Session $s): Session => $s);
		$this->progressMapper->method('findByUserAndWord')->with('fils', 2)->willReturn(null);
		$this->progressMapper->method('insert')->willReturnCallback(static fn (Progress $p): Progress => $p);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(static fn (Review $r): Review => $r);
		$this->reviewMapper->method('findBySession')->with(5)->willReturn([]);

		$result = $this->service->answer('fils', 5, ['wordId' => 2, 'answer' => 'cat'], self::TODAY);

		$this->assertTrue($result['correct']);
		$this->assertNull($result['next']);
		$this->assertSame([], $session->getQueue());
	}

	// --- validation / ownership ---

	public function testAnswerWrongWordIdIsRejected(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2])]);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		]]);
		$this->sessionMapper->expects($this->never())->method('update');
		$this->progressMapper->expects($this->never())->method('findByUserAndWord');
		$this->reviewMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->answer('fils', 5, ['wordId' => 2, 'answer' => 1], self::TODAY);
	}

	public function testAnswerMissingWordIdIsRejected(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2])]);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		]]);

		$this->expectException(ValidationException::class);
		$this->service->answer('fils', 5, ['answer' => 1], self::TODAY);
	}

	public function testAnswerMissingAnswerIsRejected(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2])]);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		]]);

		$this->expectException(ValidationException::class);
		$this->service->answer('fils', 5, ['wordId' => 1], self::TODAY);
	}

	public function testAnswerQcmOptionNotInFrozenOptionsIsRejected(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2])]);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => [
			$this->word(1, 1, 'apple', 'pomme'),
			$this->word(2, 1, 'cat', 'chat'),
		]]);
		$this->progressMapper->expects($this->never())->method('findByUserAndWord');
		$this->reviewMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 99], self::TODAY);
	}

	public function testAnswerTypingWithNonStringIsRejected(): void {
		$session = $this->session(5, 'fils', [$this->typingItem(1)]);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => [$this->word(1, 1, 'apple', 'pomme')]]);
		$this->progressMapper->expects($this->never())->method('findByUserAndWord');

		$this->expectException(ValidationException::class);
		$this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 123], self::TODAY);
	}

	public function testAnswerTooLongIsRejected(): void {
		$session = $this->session(5, 'fils', [$this->typingItem(1)]);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => [$this->word(1, 1, 'apple', 'pomme')]]);
		$this->sessionMapper->expects($this->never())->method('update');
		$this->progressMapper->expects($this->never())->method('findByUserAndWord');
		$this->reviewMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('La réponse est trop longue');
		$this->service->answer(
			'fils',
			5,
			['wordId' => 1, 'answer' => str_repeat('a', SessionService::MAX_ANSWER_LENGTH + 1)],
			self::TODAY,
		);
	}

	public function testAnswerTooLongMultibyteIsRejected(): void {
		$session = $this->session(5, 'fils', [$this->typingItem(1)]);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => [$this->word(1, 1, 'apple', 'pomme')]]);
		$this->sessionMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('La réponse est trop longue');
		$this->service->answer(
			'fils',
			5,
			['wordId' => 1, 'answer' => str_repeat('é', SessionService::MAX_ANSWER_LENGTH + 1)],
			self::TODAY,
		);
	}

	public function testAnswerAtMaxLengthIsStillGraded(): void {
		$session = $this->session(5, 'fils', [$this->typingItem(1)]);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => [$this->word(1, 1, 'apple', 'pomme')]]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn(null);
		$this->progressMapper->method('insert')->willReturnCallback(static fn (Progress $p): Progress => $p);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->reviewMapper->method('insert')->willReturnCallback(static fn (Review $r): Review => $r);
		$this->reviewMapper->method('findBySession')->with(5)->willReturn([
			$this->review(1, 'wrong', 'typing', 0, 1),
		]);
		$this->sessionMapper->method('findFinishedExamsByUser')->willReturn([]);

		$result = $this->service->answer(
			'fils',
			5,
			['wordId' => 1, 'answer' => str_repeat('é', SessionService::MAX_ANSWER_LENGTH)],
			self::TODAY,
		);

		$this->assertFalse($result['correct']);
		$this->assertSame('apple', $result['expected']);
	}

	public function testAnswerOnFinishedSessionIsRejected(): void {
		$session = $this->session(5, 'fils', [], new DateTime('2027-01-15T09:00:00+00:00'));
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(1)], [1 => [$this->word(1, 1)]]);
		$this->sessionMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 1], self::TODAY);
	}

	public function testAnswerOnOtherUsersSessionThrowsNotFound(): void {
		$session = $this->session(5, 'fils', [$this->qcmItem(1, [1, 2])]);
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->libraryService->expects($this->never())->method('getAccessibleLibrary');

		$this->expectException(NotFoundException::class);
		$this->service->answer('autre', 5, ['wordId' => 1, 'answer' => 1], self::TODAY);
	}

	public function testAnswerOnMissingSessionThrowsNotFound(): void {
		$this->sessionMapper->method('find')->with(5)->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(NotFoundException::class);
		$this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 1], self::TODAY);
	}

	// --- dictation and exam sessions ---

	public function testDailySessionUsesDictationForEligibleWordWithEvenParity(): void {
		$words = [$this->word(1, 1, 'chair', 'la chaise')];
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->sessionMapper->method('findOpenByUser')->willReturn(null);
		$this->progressMapper->method('findByUser')->willReturn([
			1 => $this->progress(1, 3, '2027-01-15'),
		]);
		$inserted = null;
		$this->sessionMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Session $session) use (&$inserted): Session {
				$inserted = $session;
				$session->setId(41);
				return $session;
			});

		$result = $this->service->createOrResume('fils', self::TODAY);

		$question = $result['question'];
		$this->assertSame([
			'wordId' => 1,
			'exercise' => 'dictation',
			'direction' => 'fr_en',
			'prompt' => 'la chaise',
			'spokenText' => 'chair',
			'index' => 1,
			'total' => 1,
		], $question);
		$this->assertSame([$this->dictationItem(1)], $inserted->getQueue());
		$this->assertSame(Session::KIND_DAILY, $inserted->getKind());
	}

	public function testDailySessionKeepsTypingForEligibleWordWithOddParity(): void {
		$words = [$this->word(2, 1, 'chair', 'la chaise')];
		$this->givenLibrary([$this->lesson(1)], [1 => $words]);
		$this->sessionMapper->method('findOpenByUser')->willReturn(null);
		$this->progressMapper->method('findByUser')->willReturn([
			2 => $this->progress(2, 3, '2027-01-15'),
		]);
		$inserted = null;
		$this->sessionMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Session $session) use (&$inserted): Session {
				$inserted = $session;
				$session->setId(42);
				return $session;
			});

		$result = $this->service->createOrResume('fils', self::TODAY);

		$question = $result['question'];
		$this->assertSame('typing', $question['exercise']);
		$this->assertSame('fr_en', $question['direction']);
		$this->assertSame('la chaise', $question['prompt']);
		$this->assertArrayNotHasKey('spokenText', $question);
		$this->assertSame([$this->typingItem(2)], $inserted->getQueue());
		$this->assertSame(Session::KIND_DAILY, $inserted->getKind());
	}

	public function testDailyDictationWrongAnswerGradesTextAndRequeuesSameDictation(): void {
		$session = $this->session(5, 'fils', [$this->dictationItem(1)]);
		$words = [$this->word(1, 5, 'chair', 'la chaise')];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(5)], [5 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn(null);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$insertedProgress = null;
		$this->progressMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Progress $progress) use (&$insertedProgress): Progress {
				$insertedProgress = $progress;
				return $progress;
			});
		$review = null;
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Review $r) use (&$review): Review {
				$review = $r;
				return $r;
			});

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 'chare'], self::TODAY);

		$this->assertFalse($result['correct']);
		$this->assertSame('chair', $result['expected']);
		$this->assertArrayNotHasKey('summary', $result);
		$this->assertSame(1, $result['next']['wordId']);
		$this->assertSame('dictation', $result['next']['exercise']);
		$this->assertSame('la chaise', $result['next']['prompt']);
		$this->assertSame('chair', $result['next']['spokenText']);
		$this->assertSame(2, $result['next']['index']);
		$this->assertSame(2, $result['next']['total']);
		$this->assertSame([$this->dictationItem(1, true)], $session->getQueue());
		$this->assertInstanceOf(Progress::class, $insertedProgress);
		$this->assertSame(1, $insertedProgress->getBox());
		$this->assertSame('2027-01-16', $insertedProgress->getDueDate());
		$this->assertInstanceOf(Review::class, $review);
		$this->assertSame('dictation', $review->getExercise());
		$this->assertSame('wrong', $review->getResult());
		$this->assertSame(0, $review->getBoxBefore());
		$this->assertSame(1, $review->getBoxAfter());
	}

	public function testDictationQuestionExposesPromptAndSpokenText(): void {
		$session = $this->examSession(9, 'fils', 3, [$this->dictationItem(1)]);
		$words = [$this->word(1, 3, 'chair', 'la chaise')];
		$this->sessionMapper->method('find')->with(9)->willReturn($session);
		$this->givenLibrary([$this->lesson(3, 0, 'Unit 2')], [3 => $words]);
		$this->reviewMapper->method('countBySession')->with(9)->willReturn(0);
		$this->sessionMapper->expects($this->never())->method('update');

		$state = $this->service->getSession('fils', 9);

		$this->assertSame([
			'sessionId' => 9,
			'kind' => 'exam',
			'finished' => false,
			'question' => [
				'wordId' => 1,
				'exercise' => 'dictation',
				'direction' => 'fr_en',
				'prompt' => 'la chaise',
				'spokenText' => 'chair',
				'index' => 1,
				'total' => 1,
			],
			'index' => 1,
			'total' => 1,
			'lessonId' => 3,
			'lessonTitle' => 'Unit 2',
		], $state);
	}

	public function testExamCorrectDictationLeavesBoxDueDateAndCountersUnchanged(): void {
		$session = $this->examSession(5, 'fils', 3, [$this->dictationItem(1)]);
		$words = [$this->word(1, 3, 'T-shirt', 'le t-shirt')];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(3, 0, 'Unit 2')], [3 => $words]);
		$this->allowSessionUpdate();
		$progress = $this->progress(1, 3, '2027-01-20', 2, 1);
		$progress->setLastReviewedAt(new DateTime('2027-01-10T10:00:00+00:00'));
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn($progress);
		$this->progressMapper->expects($this->never())->method('update');
		$this->progressMapper->expects($this->never())->method('deleteByUserAndWords');
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$review = null;
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Review $r) use (&$review): Review {
				$review = $r;
				return $r;
			});
		$this->reviewMapper->method('findBySession')->with(5)->willReturn([
			$this->review(1, 'ok', 'dictation', 3, 3),
		]);
		$this->sessionMapper->method('findFinishedExamsByUser')->willReturn([]);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => ' t–shirt! '], self::TODAY);

		$this->assertTrue($result['correct']);
		$this->assertSame('T-shirt', $result['expected']);
		$this->assertNull($result['next']);
		$this->assertSame(3, $progress->getBox());
		$this->assertSame('2027-01-20', $progress->getDueDate());
		$this->assertSame(2, $progress->getCorrectCount());
		$this->assertSame(1, $progress->getWrongCount());
		$this->assertSame('2027-01-10T10:00:00+00:00', $progress->getLastReviewedAt()->format(DateTime::ATOM));

		$this->assertSame('dictation', $review->getExercise());
		$this->assertSame('ok', $review->getResult());
		$this->assertSame(3, $review->getBoxBefore());
		$this->assertSame(3, $review->getBoxAfter());

		$this->assertSame(1, $session->getScoreTotal());
		$this->assertSame(1, $session->getScoreCorrect());
		$this->assertSame(1, $session->getPassed());
		$this->assertNotNull($session->getFinishedAt());
		$this->assertSame([
			'total' => 1,
			'firstTryCorrect' => 1,
			'wrongWords' => [],
			'xpGained' => 60,
			'gamification' => $this->gamificationSnapshot(),
			'exam' => [
				'lessonId' => 3,
				'lessonTitle' => 'Unit 2',
				'percent' => 100,
				'required' => 1,
				'passPercent' => 80,
				'passed' => true,
				'alreadyValidated' => false,
			],
		], $result['summary']);
	}

	public function testExamFailureResetsLessonProgressInsteadOfKeepingBoxOne(): void {
		$session = $this->examSession(5, 'fils', 3, [$this->typingItem(1)]);
		$words = [$this->word(1, 3, 'chair', 'la chaise')];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(3, 0, 'Unit 2')], [3 => $words]);
		$this->allowSessionUpdate();
		$progress = $this->progress(1, 3, '2027-01-20', 2, 1);
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn($progress);
		$updatedProgress = null;
		$this->progressMapper->expects($this->once())->method('update')
			->willReturnCallback(function (Progress $p) use (&$updatedProgress): Progress {
				$updatedProgress = $p;
				return $p;
			});
		$this->progressMapper->expects($this->once())->method('deleteByUserAndWords')
			->with('fils', [1])
			->willReturn(1);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$review = null;
		$this->reviewMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Review $r) use (&$review): Review {
				$review = $r;
				return $r;
			});
		$this->reviewMapper->method('findBySession')->willReturn([
			$this->review(1, 'wrong', 'typing', 3, 1),
		]);
		$this->sessionMapper->method('findFinishedExamsByUser')->willReturn([]);

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 'table'], self::TODAY);

		$this->assertFalse($result['correct']);
		$this->assertSame('chair', $result['expected']);
		$this->assertNull($result['next']);
		$this->assertInstanceOf(Progress::class, $updatedProgress);
		$this->assertSame(1, $progress->getBox());
		$this->assertSame('2027-01-16', $progress->getDueDate());
		$this->assertSame(2, $progress->getCorrectCount());
		$this->assertSame(2, $progress->getWrongCount());
		$this->assertSame('UTC', $progress->getLastReviewedAt()->getTimezone()->getName());
		$this->assertSame('wrong', $review->getResult());
		$this->assertSame(3, $review->getBoxBefore());
		$this->assertSame(1, $review->getBoxAfter());
		// No retry in an exam: the wrong word is not requeued.
		$this->assertSame([], $session->getQueue());
		$this->assertSame(1, $session->getScoreTotal());
		$this->assertSame(0, $session->getScoreCorrect());
		$this->assertSame(0, $session->getPassed());
		$this->assertSame([
			'total' => 1,
			'firstTryCorrect' => 0,
			'wrongWords' => [
				['wordId' => 1, 'sourceText' => 'chair', 'targetText' => 'la chaise'],
			],
			'xpGained' => 0,
			'gamification' => $this->gamificationSnapshot(),
			'exam' => [
				'lessonId' => 3,
				'lessonTitle' => 'Unit 2',
				'percent' => 0,
				'required' => 1,
				'passPercent' => 80,
				'passed' => false,
				'alreadyValidated' => false,
			],
		], $result['summary']);
	}

	public function testFailedExamResetsAllItsLessonWordsAndLeavesOtherLessonsIntact(): void {
		$session = $this->examSession(5, 'fils', 3, [$this->typingItem(1)]);
		$wordsByLesson = [
			3 => [
				$this->word(1, 3, 'chair', 'la chaise'),
				$this->word(2, 3, 'table', 'la table'),
			],
			4 => [$this->word(9, 4, 'dog', 'le chien')],
		];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([
			$this->lesson(3, 0, 'Unit 2'),
			$this->lesson(4, 1, 'Unit 3'),
		], $wordsByLesson);
		$this->allowSessionUpdate();
		$progress = $this->progress(1, 3, '2027-01-20', 2, 1);
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn($progress);
		$this->progressMapper->method('update')->willReturnCallback(static fn (Progress $p): Progress => $p);
		$this->progressMapper->expects($this->once())->method('deleteByUserAndWords')
			->with('fils', [1, 2])
			->willReturn(2);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->reviewMapper->method('insert')->willReturnCallback(static fn (Review $r): Review => $r);
		$this->reviewMapper->method('findBySession')->willReturn([
			$this->review(1, 'wrong', 'typing', 3, 1),
		]);
		$this->sessionMapper->method('findFinishedExamsByUser')->willReturn([]);

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 'table'], self::TODAY);

		$this->assertFalse($result['summary']['exam']['passed']);
		$this->assertSame(0, $session->getPassed());
	}

	public function testCreateOrResumeBlocksNewWordsOfLockedLesson(): void {
		$lessons = [
			$this->lesson(1, 0, 'Unit 1'),
			$this->lesson(2, 1, 'Unit 2'),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1, 'apple', 'pomme')],
			2 => [$this->word(2, 2, 'cat', 'chat')],
		];
		$this->givenLibrary($lessons, $wordsByLesson);
		$this->sessionMapper->method('findOpenByUser')->willReturn(null);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([
			1 => $this->progress(1, 1, '2027-02-01'),
		]);
		$this->sessionMapper->method('findFinishedExamsByUser')->willReturn([]);
		$this->sessionMapper->expects($this->never())->method('insert');

		$result = $this->service->createOrResume('fils', self::TODAY);

		$this->assertSame(['sessionId' => null, 'question' => null], $result);
	}

	public function testCreateOrResumeOpensNextLessonOncePreviousExamPassed(): void {
		$lessons = [
			$this->lesson(1, 0, 'Unit 1'),
			$this->lesson(2, 1, 'Unit 2'),
		];
		$wordsByLesson = [
			1 => [$this->word(1, 1, 'apple', 'pomme')],
			2 => [$this->word(2, 2, 'cat', 'chat')],
		];
		$this->givenLibrary($lessons, $wordsByLesson);
		$this->sessionMapper->method('findOpenByUser')->willReturn(null);
		$this->progressMapper->method('findByUser')->with('fils')->willReturn([
			1 => $this->progress(1, 1, '2027-02-01'),
		]);
		$this->sessionMapper->method('findFinishedExamsByUser')->willReturn([
			$this->examSession(6, 'fils', 1, [], new DateTime('2027-01-14T09:00:00+00:00'), 1, 1, 1),
		]);
		$inserted = null;
		$this->sessionMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Session $session) use (&$inserted): Session {
				$inserted = $session;
				$session->setId(43);
				return $session;
			});

		$result = $this->service->createOrResume('fils', self::TODAY);

		$this->assertSame(43, $result['sessionId']);
		$this->assertSame(2, $result['question']['wordId']);
		$this->assertSame([2], array_column($inserted->getQueue(), 'word_id'));
	}

	public function testExamWrongAnswerOnMultiWordExamMovesToNextQuestionWithoutRetry(): void {
		$session = $this->examSession(5, 'fils', 3, [
			$this->dictationItem(1),
			$this->typingItem(2),
		]);
		$words = [
			$this->word(1, 3, 'chair', 'la chaise'),
			$this->word(2, 3, 'ice cream', 'la glace'),
		];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(3, 0, 'Unit 2')], [3 => $words]);
		$this->allowSessionUpdate();
		$progress = $this->progress(1, 2, '2027-01-20', 0, 0);
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn($progress);
		$this->progressMapper->method('update')->willReturnCallback(static fn (Progress $p): Progress => $p);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->reviewMapper->method('insert')->willReturnCallback(static fn (Review $r): Review => $r);

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 'chare'], self::TODAY);

		$this->assertFalse($result['correct']);
		$this->assertArrayNotHasKey('summary', $result);
		$this->assertSame([$this->typingItem(2)], $session->getQueue());
		$this->assertNull($session->getFinishedAt());
		$this->assertNull($session->getPassed());
		$this->assertSame(2, $result['next']['wordId']);
		$this->assertSame('fr_en', $result['next']['direction']);
		$this->assertSame('la glace', $result['next']['prompt']);
		$this->assertSame(2, $result['next']['index']);
		$this->assertSame(2, $result['next']['total']);
		$this->assertArrayNotHasKey('spokenText', $result['next']);
	}

	public function testExamSummaryReportsLessonAlreadyValidatedByPriorPass(): void {
		$session = $this->examSession(5, 'fils', 3, [$this->typingItem(1)]);
		$words = [$this->word(1, 3, 'chair', 'la chaise')];
		$this->sessionMapper->method('find')->with(5)->willReturn($session);
		$this->givenLibrary([$this->lesson(3, 0, 'Unit 2')], [3 => $words]);
		$this->allowSessionUpdate();
		$this->progressMapper->method('findByUserAndWord')->with('fils', 1)->willReturn(null);
		$this->progressMapper->method('insert')->willReturnCallback(static fn (Progress $p): Progress => $p);
		$this->reviewMapper->method('countBySession')->with(5)->willReturn(0);
		$this->reviewMapper->method('insert')->willReturnCallback(static fn (Review $r): Review => $r);
		$this->reviewMapper->method('findBySession')->with(5)->willReturn([
			$this->review(1, 'ok', 'typing', 0, 1),
		]);
		$this->sessionMapper->method('findFinishedExamsByUser')->with('fils')->willReturn([
			$this->examSession(2, 'fils', 3, [], new DateTime('2027-01-08T17:12:00+00:00'), 1, 1, 1),
			$session,
		]);

		$result = $this->service->answer('fils', 5, ['wordId' => 1, 'answer' => 'chair'], self::TODAY);

		$summary = $result['summary'];
		$this->assertTrue($summary['exam']['passed']);
		$this->assertTrue($summary['exam']['alreadyValidated']);
		// Already validated: correct answer XP only, no second +50 bonus.
		$this->assertSame(10, $summary['xpGained']);
		$this->assertSame($this->gamificationSnapshot(), $summary['gamification']);
	}

	public function testGetSessionRemovesDeletedWordAndPreservesDictation(): void {
		$session = $this->examSession(9, 'fils', 3, [
			$this->dictationItem(99),
			$this->dictationItem(1),
		]);
		$words = [$this->word(1, 3, 'chair', 'la chaise')];
		$this->sessionMapper->method('find')->with(9)->willReturn($session);
		$this->givenLibrary([$this->lesson(3, 0, 'Unit 2')], [3 => $words]);
		$this->reviewMapper->method('countBySession')->with(9)->willReturn(0);
		$this->sessionMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Session $s): Session => $s);

		$state = $this->service->getSession('fils', 9);

		$this->assertSame([$this->dictationItem(1)], $session->getQueue());
		$this->assertSame('dictation', $state['question']['exercise']);
		$this->assertSame('chair', $state['question']['spokenText']);
		$this->assertSame(1, $state['question']['index']);
		$this->assertSame(1, $state['question']['total']);
	}

	public function testExamWithAllQueueWordsDeletedFinishesAtZero(): void {
		$session = $this->examSession(9, 'fils', 3, [$this->dictationItem(99)]);
		$this->sessionMapper->method('find')->with(9)->willReturn($session);
		$this->givenLibrary([$this->lesson(3, 0, 'Unit 2')], [3 => [$this->word(1, 3)]]);
		$this->reviewMapper->method('countBySession')->with(9)->willReturn(0);
		$this->reviewMapper->method('findBySession')->with(9)->willReturn([]);
		$this->sessionMapper->method('findFinishedExamsByUser')->willReturn([]);
		$this->sessionMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Session $s): Session => $s);

		$state = $this->service->getSession('fils', 9);

		$this->assertTrue($state['finished']);
		$this->assertNotSame(null, $session->getFinishedAt());
		$this->assertSame(0, $session->getScoreTotal());
		$this->assertSame(0, $session->getScoreCorrect());
		$this->assertSame(0, $session->getPassed());
		$this->assertSame(0, $state['summary']['total']);
		$this->assertSame(0, $state['summary']['xpGained']);
		$this->assertSame('exam', $state['kind']);
		$this->assertSame(3, $state['lessonId']);
		$this->assertSame('Unit 2', $state['lessonTitle']);
		$this->assertSame([
			'lessonId' => 3,
			'lessonTitle' => 'Unit 2',
			'percent' => 0,
			'required' => 0,
			'passPercent' => 80,
			'passed' => false,
			'alreadyValidated' => false,
		], $state['summary']['exam']);
	}

	public function testExamFinishedSessionStateIncludesKindLessonAndSummary(): void {
		$session = $this->examSession(
			9,
			'fils',
			3,
			[],
			new DateTime('2027-01-15T08:30:00+00:00'),
			1,
			2,
			2,
		);
		$words = [
			$this->word(1, 3, 'chair', 'la chaise'),
			$this->word(2, 3, 'table', 'la table'),
		];
		$this->sessionMapper->method('find')->with(9)->willReturn($session);
		$this->givenLibrary([$this->lesson(3, 0, 'Unit 2')], [3 => $words]);
		$this->reviewMapper->method('countBySession')->with(9)->willReturn(2);
		$this->reviewMapper->method('findBySession')->with(9)->willReturn([
			$this->review(1, 'ok', 'dictation', 3, 3),
			$this->review(2, 'ok', 'typing', 3, 3),
		]);
		$this->sessionMapper->method('findFinishedExamsByUser')->willReturn([$session]);

		$state = $this->service->getSession('fils', 9);

		$this->assertTrue($state['finished']);
		$this->assertSame('exam', $state['kind']);
		$this->assertSame(3, $state['lessonId']);
		$this->assertSame('Unit 2', $state['lessonTitle']);
		$this->assertTrue($state['summary']['exam']['passed']);
		$this->assertFalse($state['summary']['exam']['alreadyValidated']);
		$this->assertSame(100, $state['summary']['exam']['percent']);
		$this->assertSame(2, $state['summary']['exam']['required']);
	}
}
