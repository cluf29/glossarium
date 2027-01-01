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
use OCA\Glossarium\Service\GamificationService;
use OCA\Glossarium\Service\LibraryService;
use OCA\Glossarium\Service\SrsScheduler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class GamificationServiceTest extends TestCase {
	private SessionMapper&MockObject $sessionMapper;
	private ReviewMapper&MockObject $reviewMapper;
	private ProgressMapper&MockObject $progressMapper;
	private LibraryService&MockObject $libraryService;
	private GamificationService $service;
	private string $previousTimezone;

	protected function setUp(): void {
		$this->previousTimezone = date_default_timezone_get();
		date_default_timezone_set('Europe/Zurich');
		$this->sessionMapper = $this->createMock(SessionMapper::class);
		$this->reviewMapper = $this->createMock(ReviewMapper::class);
		$this->progressMapper = $this->createMock(ProgressMapper::class);
		$this->libraryService = $this->createMock(LibraryService::class);
		$this->service = new GamificationService(
			$this->sessionMapper,
			$this->reviewMapper,
			$this->progressMapper,
			$this->libraryService,
			new SrsScheduler(),
		);
	}

	protected function tearDown(): void {
		date_default_timezone_set($this->previousTimezone);
	}

	private function session(
		int $id,
		?string $finishedAt = '2027-01-15T08:00:00+00:00',
		string $kind = Session::KIND_DAILY,
		?int $lessonId = null,
		?int $passed = null,
		?int $scoreTotal = null,
		?int $scoreCorrect = null,
	): Session {
		$session = new Session();
		$session->setId($id);
		$session->setUserId('fils');
		$session->setKind($kind);
		$session->setLessonId($lessonId);
		$session->setStartedAt(new DateTime('2027-01-15T07:00:00+00:00'));
		$session->setFinishedAt($finishedAt !== null ? new DateTime($finishedAt) : null);
		$session->setQueue([]);
		$session->setPassed($passed);
		$session->setScoreTotal($scoreTotal);
		$session->setScoreCorrect($scoreCorrect);
		return $session;
	}

	private function review(int $sessionId, int $wordId, string $result): Review {
		$review = new Review();
		$review->setUserId('fils');
		$review->setSessionId($sessionId);
		$review->setWordId($wordId);
		$review->setResult($result);
		$review->setExercise('qcm');
		$review->setBoxBefore(0);
		$review->setBoxAfter(1);
		return $review;
	}

	private function progress(int $wordId, int $box): Progress {
		$progress = new Progress();
		$progress->setUserId('fils');
		$progress->setWordId($wordId);
		$progress->setBox($box);
		$progress->setDueDate('2027-02-01');
		return $progress;
	}

	private function lesson(int $id, string $title = 'Unit'): Lesson {
		$lesson = new Lesson();
		$lesson->setId($id);
		$lesson->setOwnerUserId('fils');
		$lesson->setTitle($title);
		$lesson->setSourceLang('en');
		$lesson->setTargetLang('fr');
		$lesson->setSortOrder($id);
		$lesson->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		$lesson->setUpdatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $lesson;
	}

	private function word(int $id, int $lessonId): Word {
		$word = new Word();
		$word->setId($id);
		$word->setLessonId($lessonId);
		$word->setSourceText('word' . $id);
		$word->setTargetText('mot' . $id);
		$word->setSortOrder($id);
		$word->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $word;
	}

	/**
	 * @param list<string> $unlockedIds
	 * @return list<array{id: string, title: string, emoji: string, unlocked: bool}>
	 */
	private function expectedBadges(array $unlockedIds): array {
		$definitions = [
			['first-session', 'Première session', '🎉'],
			['streak-3', '3 jours d\'affilée', '🔥'],
			['streak-7', 'Une semaine d\'affilée', '⭐'],
			['streak-30', 'Un mois d\'affilée', '🏆'],
			['exam-perfect', 'Examen sans faute', '💯'],
			['lessons-5', '5 leçons validées', '🏅'],
			['mastered-10', '10 mots maîtrisés', '🧠'],
		];
		$badges = [];
		foreach ($definitions as [$id, $title, $emoji]) {
			$badges[] = [
				'id' => $id,
				'title' => $title,
				'emoji' => $emoji,
				'unlocked' => in_array($id, $unlockedIds, true),
			];
		}
		return $badges;
	}

	// --- XP ---

	public function testBuildSnapshotWithEmptyHistory(): void {
		$snapshot = $this->service->buildSnapshot([], [], 0, '2027-01-15');

		$this->assertSame([
			'xp' => 0,
			'level' => 1,
			'levelName' => 'Curieux',
			'levelMinXp' => 0,
			'nextLevelXp' => 100,
			'streak' => 0,
			'bestStreak' => 0,
			'daysActive' => 0,
			'sessionsFinished' => 0,
			'lessonsValidated' => 0,
			'badges' => $this->expectedBadges([]),
		], $snapshot);
	}

	public function testXpCountsOnlyFirstTryCorrectAnswersAndDailyCompletion(): void {
		$daily = $this->session(1);
		$reviews = [
			$this->review(1, 1, 'ok'),
			$this->review(1, 2, 'wrong'),
			$this->review(1, 1, 'ok'),   // retry of an already-correct word
			$this->review(1, 2, 'ok'),   // retry after a first-try miss: no XP
			$this->review(1, 3, 'wrong'),
		];

		$this->assertSame(30, $this->service->xpFromHistory([$daily], $reviews));
	}

	public function testXpCountsSameWordOncePerSession(): void {
		$sessions = [$this->session(1), $this->session(2)];
		$reviews = [
			$this->review(1, 1, 'ok'),
			$this->review(2, 1, 'ok'),
		];

		// 10 + 10 answers, 20 + 20 daily bonuses.
		$this->assertSame(60, $this->service->xpFromHistory($sessions, $reviews));
	}

	public function testXpDoesNotDoubleCountJournalRowsKeptAfterFailedExamReset(): void {
		$dailyBefore = $this->session(1, '2027-01-10T08:00:00+00:00');
		$failedExam = $this->session(2, '2027-01-11T09:00:00+00:00', Session::KIND_EXAM, 3, 0, 2, 1);
		$dailyAfterReset = $this->session(3, '2027-01-12T08:00:00+00:00');
		$reviews = [
			$this->review(1, 1, 'ok'),
			$this->review(2, 1, 'ok'),
			// Same journal row counted twice must still count once.
			$this->review(2, 1, 'ok'),
			$this->review(2, 2, 'wrong'),
			$this->review(3, 1, 'ok'),
			$this->review(3, 2, 'ok'),
		];

		$snapshot = $this->service->buildSnapshot(
			[$dailyBefore, $failedExam, $dailyAfterReset],
			$reviews,
			0,
			'2027-01-12',
		);

		$sum = $this->service->xpGained(1, false, false)
			+ $this->service->xpGained(1, true, false)
			+ $this->service->xpGained(2, false, false);
		$this->assertSame(80, $sum);
		$this->assertSame($sum, $snapshot['xp']);
		$this->assertSame(0, $snapshot['lessonsValidated']);
	}

	public function testXpLegacySessionWithoutKindStillCountsAsDaily(): void {
		$session = new Session();
		$session->setId(1);
		$session->setUserId('fils');
		$session->setKind(null);
		$session->setFinishedAt(new DateTime('2027-01-15T08:00:00+00:00'));
		$session->setQueue([]);

		$this->assertSame(30, $this->service->xpFromHistory([$session], [$this->review(1, 1, 'ok')]));
	}

	public function testXpExamPassedFirstTimeGivesLessonBonusOnce(): void {
		$exam = $this->session(5, '2027-01-15T09:00:00+00:00', Session::KIND_EXAM, 3, 1, 1, 1);
		$reviews = [$this->review(5, 1, 'ok')];

		// 10 answer + 50 lesson validated, no daily completion bonus.
		$this->assertSame(60, $this->service->xpFromHistory([$exam], $reviews));
	}

	public function testXpFailedExamGivesNoValidationBonusButCountsCorrectAnswers(): void {
		$exam = $this->session(5, '2027-01-15T09:00:00+00:00', Session::KIND_EXAM, 3, 0, 2, 1);
		$reviews = [
			$this->review(5, 1, 'ok'),
			$this->review(5, 2, 'wrong'),
		];

		$this->assertSame(10, $this->service->xpFromHistory([$exam], $reviews));

		$allWrong = $this->session(6, '2027-01-16T09:00:00+00:00', Session::KIND_EXAM, 4, 0, 1, 0);
		$this->assertSame(0, $this->service->xpFromHistory([$allWrong], [$this->review(6, 1, 'wrong')]));
	}

	public function testXpLessonBonusIsPaidOncePerLessonAcrossPasses(): void {
		$exam1 = $this->session(5, '2027-01-15T09:00:00+00:00', Session::KIND_EXAM, 3, 1, 1, 1);
		$exam2 = $this->session(6, '2027-01-16T09:00:00+00:00', Session::KIND_EXAM, 3, 1, 1, 1);
		$reviews = [
			$this->review(5, 1, 'ok'),
			$this->review(6, 1, 'ok'),
		];

		// 10 + 10 answers, lesson 3 bonus once (+50).
		$this->assertSame(70, $this->service->xpFromHistory([$exam1, $exam2], $reviews));
	}

	public function testXpLessonBonusIsPaidForEachDistinctValidatedLesson(): void {
		$exam1 = $this->session(5, '2027-01-15T09:00:00+00:00', Session::KIND_EXAM, 3, 1, 1, 1);
		$exam2 = $this->session(6, '2027-01-16T09:00:00+00:00', Session::KIND_EXAM, 4, 1, 1, 1);
		$reviews = [
			$this->review(5, 1, 'ok'),
			$this->review(6, 2, 'ok'),
		];

		// 10 + 10 answers, two lessons validated (+100).
		$this->assertSame(120, $this->service->xpFromHistory([$exam1, $exam2], $reviews));
	}

	public function testXpFromUnfinishedSessionCountsAnswersWithoutDailyBonusOrActiveDay(): void {
		$openDaily = $this->session(7, null);
		$reviews = [$this->review(7, 1, 'ok')];

		$snapshot = $this->service->buildSnapshot([$openDaily], $reviews, 0, '2027-01-15');

		$this->assertSame(10, $snapshot['xp']);
		$this->assertSame(0, $snapshot['sessionsFinished']);
		$this->assertSame(0, $snapshot['daysActive']);
		$this->assertSame(0, $snapshot['streak']);
	}

	public function testXpGainedForDailySummary(): void {
		$this->assertSame(20, $this->service->xpGained(0, false, false));
		$this->assertSame(30, $this->service->xpGained(1, false, false));
		$this->assertSame(160, $this->service->xpGained(14, false, false));
	}

	public function testXpGainedForExamSummary(): void {
		// Exam 9/10 newly validated: 90 + 50 = 140 (cadrage example).
		$this->assertSame(140, $this->service->xpGained(9, true, true));
		// Already validated lesson: no second +50.
		$this->assertSame(90, $this->service->xpGained(9, true, false));
		// Failed exam: answers only.
		$this->assertSame(70, $this->service->xpGained(7, true, false));
		$this->assertSame(0, $this->service->xpGained(0, true, false));
		$this->assertSame(0, $this->service->xpGained(-3, true, false));
	}

	public function testSumOfSessionXpGainedMatchesHistoricalXp(): void {
		$daily1 = $this->session(1, '2027-01-10T08:00:00+00:00');
		$daily2 = $this->session(2, '2027-01-11T08:00:00+00:00');
		$examFailed = $this->session(3, '2027-01-12T08:00:00+00:00', Session::KIND_EXAM, 3, 0, 2, 1);
		$examPassed = $this->session(4, '2027-01-12T09:00:00+00:00', Session::KIND_EXAM, 3, 1, 2, 2);
		$examAgain = $this->session(5, '2027-01-12T10:00:00+00:00', Session::KIND_EXAM, 3, 1, 1, 1);
		$sessions = [$daily1, $daily2, $examFailed, $examPassed, $examAgain];
		$reviews = [
			// daily1: 1 correct first try, 1 wrong + retry ignored
			$this->review(1, 1, 'ok'),
			$this->review(1, 2, 'wrong'),
			$this->review(1, 2, 'ok'),
			// daily2: 2 correct first try
			$this->review(2, 1, 'ok'),
			$this->review(2, 2, 'ok'),
			// examFailed: 1 correct, 1 wrong
			$this->review(3, 1, 'ok'),
			$this->review(3, 2, 'wrong'),
			// examPassed: lesson 3 first validation
			$this->review(4, 1, 'ok'),
			$this->review(4, 2, 'ok'),
			// examAgain: already validated
			$this->review(5, 1, 'ok'),
		];

		$sum = $this->service->xpGained(1, false, false)   // daily1: 30
			+ $this->service->xpGained(2, false, false)    // daily2: 40
			+ $this->service->xpGained(1, true, false)     // exam failed: 10
			+ $this->service->xpGained(2, true, true)      // exam passed: 70
			+ $this->service->xpGained(1, true, false);    // exam again: 10
		$snapshot = $this->service->buildSnapshot($sessions, $reviews, 0, '2027-01-12');

		$this->assertSame(160, $sum);
		$this->assertSame($sum, $snapshot['xp']);
		$this->assertSame(5, $snapshot['sessionsFinished']);
		$this->assertSame(1, $snapshot['lessonsValidated']);
		$this->assertSame(3, $snapshot['daysActive']);
		$this->assertSame(3, $snapshot['streak']);
		$this->assertSame(3, $snapshot['bestStreak']);
	}

	// --- Levels ---

	public function testLevelTableHasTwelveLevelsUpToFiveThousandXp(): void {
		$this->assertCount(12, GamificationService::LEVELS);
		$this->assertSame(
			[0, 100, 250, 450, 700, 1000, 1400, 1900, 2500, 3200, 4000, 5000],
			array_column(GamificationService::LEVELS, 'minXp'),
		);
		$this->assertSame([
			'Curieux', 'Apprenti', 'Explorateur', 'Aventurier', 'Malin', 'Champion',
			'As des mots', 'Maître des mots', 'Légende', 'Grand maître', 'Virtuose', 'Incollable',
		], array_column(GamificationService::LEVELS, 'name'));
	}

	/**
	 * @return iterable<string, array{0: int, 1: int, 2: string, 3: int, 4: ?int}>
	 */
	public static function levelCases(): iterable {
		yield 'negative clamps to level 1' => [-5, 1, 'Curieux', 0, 100];
		yield 'level 1 min' => [0, 1, 'Curieux', 0, 100];
		yield 'level 1 max' => [99, 1, 'Curieux', 0, 100];
		yield 'level 2 min' => [100, 2, 'Apprenti', 100, 250];
		yield 'level 2 max' => [249, 2, 'Apprenti', 100, 250];
		yield 'level 3 min' => [250, 3, 'Explorateur', 250, 450];
		yield 'level 3 max' => [449, 3, 'Explorateur', 250, 450];
		yield 'level 4 min' => [450, 4, 'Aventurier', 450, 700];
		yield 'level 5 min' => [700, 5, 'Malin', 700, 1000];
		yield 'level 5 max' => [999, 5, 'Malin', 700, 1000];
		yield 'level 6 min' => [1000, 6, 'Champion', 1000, 1400];
		yield 'level 7 min' => [1400, 7, 'As des mots', 1400, 1900];
		yield 'level 8 min' => [1900, 8, 'Maître des mots', 1900, 2500];
		yield 'level 9 min' => [2500, 9, 'Légende', 2500, 3200];
		yield 'level 10 min' => [3200, 10, 'Grand maître', 3200, 4000];
		yield 'level 11 min' => [4000, 11, 'Virtuose', 4000, 5000];
		yield 'level 11 max' => [4999, 11, 'Virtuose', 4000, 5000];
		yield 'level 12 min' => [5000, 12, 'Incollable', 5000, null];
		yield 'level 12 far above' => [99999, 12, 'Incollable', 5000, null];
	}

	#[DataProvider('levelCases')]
	public function testLevelForXpBoundaries(int $xp, int $level, string $name, int $minXp, ?int $nextLevelXp): void {
		$this->assertSame([
			'level' => $level,
			'levelName' => $name,
			'levelMinXp' => $minXp,
			'nextLevelXp' => $nextLevelXp,
		], $this->service->levelForXp($xp));
	}

	// --- Streak ---

	public function testStreakCountsConsecutiveDaysEndingToday(): void {
		$sessions = [
			$this->session(1, '2027-01-13T08:00:00+00:00'),
			$this->session(2, '2027-01-14T08:00:00+00:00'),
			$this->session(3, '2027-01-15T08:00:00+00:00'),
		];

		$this->assertSame(
			['streak' => 3, 'bestStreak' => 3, 'daysActive' => 3],
			$this->service->streakStats($sessions, '2027-01-15'),
		);
	}

	public function testStreakEndsYesterdayWhenTodayNotActive(): void {
		$sessions = [
			$this->session(1, '2027-01-13T08:00:00+00:00'),
			$this->session(2, '2027-01-14T08:00:00+00:00'),
		];

		$this->assertSame(
			['streak' => 2, 'bestStreak' => 2, 'daysActive' => 2],
			$this->service->streakStats($sessions, '2027-01-15'),
		);
	}

	public function testStreakIsZeroWhenNeitherTodayNorYesterdayIsActive(): void {
		$sessions = [
			$this->session(1, '2027-01-10T08:00:00+00:00'),
			$this->session(2, '2027-01-11T08:00:00+00:00'),
		];

		$this->assertSame(
			['streak' => 0, 'bestStreak' => 2, 'daysActive' => 2],
			$this->service->streakStats($sessions, '2027-01-15'),
		);
	}

	public function testSeveralSessionsSameLocalDayCountOnce(): void {
		$sessions = [
			$this->session(1, '2027-01-15T08:00:00+00:00'),
			$this->session(2, '2027-01-15T18:00:00+00:00'),
			$this->session(3, '2027-01-15T20:00:00+00:00', Session::KIND_EXAM, 3, 1, 1, 1),
		];

		$this->assertSame(
			['streak' => 1, 'bestStreak' => 1, 'daysActive' => 1],
			$this->service->streakStats($sessions, '2027-01-15'),
		);
	}

	public function testExamSessionCountsAsActiveDay(): void {
		$sessions = [
			$this->session(1, '2027-01-14T08:00:00+00:00'),
			$this->session(2, '2027-01-15T08:00:00+00:00', Session::KIND_EXAM, 3, 1, 1, 1),
		];

		$this->assertSame(
			['streak' => 2, 'bestStreak' => 2, 'daysActive' => 2],
			$this->service->streakStats($sessions, '2027-01-15'),
		);
	}

	public function testUnfinishedSessionDoesNotCountForStreak(): void {
		$sessions = [$this->session(1, null)];

		$this->assertSame(
			['streak' => 0, 'bestStreak' => 0, 'daysActive' => 0],
			$this->service->streakStats($sessions, '2027-01-15'),
		);
	}

	public function testStreakUsesLocalTimezoneForDayBoundary(): void {
		// 23:30 UTC on Jan 14 is 00:30 on Jan 15 in Europe/Zurich.
		$lateUtc = $this->session(1, '2027-01-14T23:30:00+00:00');

		$this->assertSame(
			['streak' => 1, 'bestStreak' => 1, 'daysActive' => 1],
			$this->service->streakStats([$lateUtc], '2027-01-15'),
		);
		// Same instant is not active on Jan 14 locally.
		$this->assertSame(
			['streak' => 0, 'bestStreak' => 1, 'daysActive' => 1],
			$this->service->streakStats([$lateUtc], '2027-01-14'),
		);
	}

	public function testBestStreakKeepsLongestRunAfterGap(): void {
		$sessions = [
			$this->session(1, '2027-01-01T08:00:00+00:00'),
			$this->session(2, '2027-01-02T08:00:00+00:00'),
			$this->session(3, '2027-01-03T08:00:00+00:00'),
			$this->session(4, '2027-01-04T08:00:00+00:00'),
			$this->session(5, '2027-01-05T08:00:00+00:00'),
			$this->session(6, '2027-01-10T08:00:00+00:00'),
		];

		$this->assertSame(
			['streak' => 1, 'bestStreak' => 5, 'daysActive' => 6],
			$this->service->streakStats($sessions, '2027-01-10'),
		);
	}

	// --- Badges ---

	public function testBadgeListIsFixedAndAllLockedAtZero(): void {
		$this->assertSame($this->expectedBadges([]), $this->service->badgesFor([]));
	}

	public function testFirstSessionBadgeBoundary(): void {
		$locked = $this->service->badgesFor(['daysActive' => 0]);
		$unlocked = $this->service->badgesFor(['daysActive' => 1]);

		$this->assertSame($this->expectedBadges([]), $locked);
		$this->assertSame($this->expectedBadges(['first-session']), $unlocked);
	}

	public function testStreakBadgesBoundaries(): void {
		$this->assertSame(
			$this->expectedBadges(['first-session', 'streak-3']),
			$this->service->badgesFor(['daysActive' => 1, 'bestStreak' => 3]),
		);
		$this->assertSame(
			$this->expectedBadges(['first-session']),
			$this->service->badgesFor(['daysActive' => 1, 'bestStreak' => 2]),
		);
		$this->assertSame(
			$this->expectedBadges(['first-session', 'streak-3', 'streak-7']),
			$this->service->badgesFor(['daysActive' => 1, 'bestStreak' => 7]),
		);
		$this->assertSame(
			$this->expectedBadges(['first-session', 'streak-3']),
			$this->service->badgesFor(['daysActive' => 1, 'bestStreak' => 6]),
		);
		$this->assertSame(
			$this->expectedBadges(['first-session', 'streak-3', 'streak-7', 'streak-30']),
			$this->service->badgesFor(['daysActive' => 1, 'bestStreak' => 30]),
		);
		$this->assertSame(
			$this->expectedBadges(['first-session', 'streak-3', 'streak-7']),
			$this->service->badgesFor(['daysActive' => 1, 'bestStreak' => 29]),
		);
	}

	public function testExamPerfectBadgeBoundaries(): void {
		$this->assertSame(
			$this->expectedBadges([]),
			$this->service->badgesFor(['examPerfect' => false]),
		);
		$this->assertSame(
			$this->expectedBadges(['exam-perfect']),
			$this->service->badgesFor(['examPerfect' => true]),
		);

		$perfect = $this->session(5, '2027-01-15T09:00:00+00:00', Session::KIND_EXAM, 3, 1, 2, 2);
		$notPerfect = $this->session(6, '2027-01-18T09:00:00+00:00', Session::KIND_EXAM, 4, 1, 2, 2);
		$notPerfect->setScoreCorrect(1);
		$emptyPassed = $this->session(7, '2027-01-18T09:00:00+00:00', Session::KIND_EXAM, 5, 1, 0, 0);
		$failed = $this->session(8, '2027-01-18T09:00:00+00:00', Session::KIND_EXAM, 6, 0, 1, 1);

		$snapshotPerfect = $this->service->buildSnapshot([$perfect], [], 0, '2027-01-15');
		$snapshotNotPerfect = $this->service->buildSnapshot([$notPerfect, $emptyPassed, $failed], [], 0, '2027-01-18');

		$this->assertSame($this->expectedBadges(['first-session', 'exam-perfect']), $snapshotPerfect['badges']);
		$this->assertSame($this->expectedBadges(['first-session']), $snapshotNotPerfect['badges']);
	}

	public function testLessonsBadgeCountsDistinctValidatedLessons(): void {
		$this->assertSame(
			$this->expectedBadges([]),
			$this->service->badgesFor(['lessonsValidated' => 4]),
		);
		$this->assertSame(
			$this->expectedBadges(['lessons-5']),
			$this->service->badgesFor(['lessonsValidated' => 5]),
		);

		$sessions = [];
		$reviews = [];
		for ($i = 1; $i <= 5; $i++) {
			$sessions[] = $this->session($i, '2027-01-15T09:00:00+00:00', Session::KIND_EXAM, $i, 1, 1, 1);
			$reviews[] = $this->review($i, $i, 'ok');
		}
		// Repeated passes of lesson 1 do not inflate the count.
		$sessions[] = $this->session(6, '2027-01-16T09:00:00+00:00', Session::KIND_EXAM, 1, 1, 1, 1);
		$reviews[] = $this->review(6, 1, 'ok');

		$snapshot = $this->service->buildSnapshot($sessions, $reviews, 0, '2027-01-16');
		$this->assertSame(5, $snapshot['lessonsValidated']);
		$this->assertContains(
			['id' => 'lessons-5', 'title' => '5 leçons validées', 'emoji' => '🏅', 'unlocked' => true],
			$snapshot['badges'],
		);

		$fourLessons = array_slice($sessions, 0, 4);
		$fourReviews = array_slice($reviews, 0, 4);
		$snapshotFour = $this->service->buildSnapshot($fourLessons, $fourReviews, 0, '2027-01-15');
		$this->assertSame(4, $snapshotFour['lessonsValidated']);
		$this->assertContains(
			['id' => 'lessons-5', 'title' => '5 leçons validées', 'emoji' => '🏅', 'unlocked' => false],
			$snapshotFour['badges'],
		);
	}

	public function testMasteredBadgeBoundary(): void {
		$this->assertSame(
			$this->expectedBadges([]),
			$this->service->badgesFor(['masteredWords' => 9]),
		);
		$this->assertSame(
			$this->expectedBadges(['mastered-10']),
			$this->service->badgesFor(['masteredWords' => 10]),
		);

		$snapshot = $this->service->buildSnapshot([], [], 10, '2027-01-15');
		$this->assertContains(
			['id' => 'mastered-10', 'title' => '10 mots maîtrisés', 'emoji' => '🧠', 'unlocked' => true],
			$snapshot['badges'],
		);
	}

	// --- getSnapshot wiring ---

	public function testGetSnapshotReadsHistoryAndCountsOnlyAccessibleMasteredWords(): void {
		$lesson = $this->lesson(1, 'Unit 1');
		$accessibleWords = [];
		for ($i = 1; $i <= 9; $i++) {
			$accessibleWords[] = $this->word($i, 1);
		}
		$inaccessibleWords = [$this->word(90, 2), $this->word(91, 2), $this->word(92, 2)];
		$library = [
			'lessons' => [$lesson],
			'wordsByLesson' => [1 => $accessibleWords],
		];

		$sessions = [
			$this->session(1, '2027-01-15T08:00:00+00:00'),
		];
		$reviews = [
			$this->review(1, 1, 'ok'),
			$this->review(1, 2, 'ok'),
		];
		$progressRows = [];
		for ($i = 1; $i <= 9; $i++) {
			$progressRows[] = $this->progress($i, 5);
		}
		// Non-accessible box-5 rows and accessible non-box-5 rows must not count.
		foreach ($inaccessibleWords as $word) {
			$progressRows[] = $this->progress((int)$word->getId(), 5);
		}
		$progressRows[] = $this->progress(10, 4);
		$accessibleWords[] = $this->word(10, 1);
		$library['wordsByLesson'][1] = $accessibleWords;

		$this->sessionMapper->expects($this->once())->method('findFinishedByUser')
			->with('fils')->willReturn($sessions);
		$this->reviewMapper->expects($this->once())->method('findByUser')
			->with('fils')->willReturn($reviews);
		$this->progressMapper->expects($this->once())->method('findByUser')
			->with('fils')->willReturn($progressRows);
		$this->libraryService->expects($this->once())->method('getAccessibleLibrary')
			->with('fils')->willReturn($library);

		$snapshot = $this->service->getSnapshot('fils', '2027-01-15');

		// Daily: 2 correct answers (20) + completion (20) = 40 XP.
		$this->assertSame(40, $snapshot['xp']);
		$this->assertSame(1, $snapshot['level']);
		$this->assertSame(1, $snapshot['streak']);
		$this->assertSame(1, $snapshot['sessionsFinished']);
		$this->assertSame(1, $snapshot['daysActive']);
		$this->assertSame($this->expectedBadges(['first-session']), $snapshot['badges']);
	}

	public function testGetSnapshotCountsTenAccessibleMasteredWordsForBadge(): void {
		$accessibleWords = [];
		for ($i = 1; $i <= 10; $i++) {
			$accessibleWords[] = $this->word($i, 1);
		}
		$library = [
			'lessons' => [$this->lesson(1)],
			'wordsByLesson' => [1 => $accessibleWords],
		];
		$progressRows = [];
		for ($i = 1; $i <= 10; $i++) {
			$progressRows[] = $this->progress($i, 5);
		}

		$this->sessionMapper->method('findFinishedByUser')->willReturn([]);
		$this->reviewMapper->method('findByUser')->willReturn([]);
		$this->progressMapper->method('findByUser')->willReturn($progressRows);
		$this->libraryService->method('getAccessibleLibrary')->willReturn($library);

		$snapshot = $this->service->getSnapshot('fils', '2027-01-15');

		$this->assertContains(
			['id' => 'mastered-10', 'title' => '10 mots maîtrisés', 'emoji' => '🧠', 'unlocked' => true],
			$snapshot['badges'],
		);
	}

	public function testSnapshotShapeMatchesHomeContract(): void {
		$snapshot = $this->service->buildSnapshot([], [], 0, '2027-01-15');

		$this->assertSame([
			'xp', 'level', 'levelName', 'levelMinXp', 'nextLevelXp',
			'streak', 'bestStreak', 'daysActive', 'sessionsFinished',
			'lessonsValidated', 'badges',
		], array_keys($snapshot));
		foreach ($snapshot['badges'] as $badge) {
			$this->assertSame(['id', 'title', 'emoji', 'unlocked'], array_keys($badge));
		}
	}
}
