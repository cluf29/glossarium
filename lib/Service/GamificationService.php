<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use OCA\Glossarium\Db\ProgressMapper;
use OCA\Glossarium\Db\Review;
use OCA\Glossarium\Db\ReviewMapper;
use OCA\Glossarium\Db\Session;
use OCA\Glossarium\Db\SessionMapper;

/**
 * Derived gamification: XP, levels, streak and badges.
 *
 * Everything is computed from the existing history (finished sessions, review
 * journal, progress rows) — there is no dedicated table and nothing to
 * backfill. The same snapshot feeds /home and both session summaries so web
 * and Android always display identical figures.
 *
 * XP rules (cadrage v1.0 §4/§11.6):
 *  - +10 per correct answer on the first try (daily session or exam); retries
 *    and wrong answers give nothing;
 *  - +20 per finished daily session;
 *  - +50 per lesson validated by a passing exam, once per lesson;
 *  - a failed exam earns no validation bonus (its correct first-try answers
 *    still count +10 each).
 */
class GamificationService {
	public const XP_PER_FIRST_TRY_CORRECT = 10;
	public const XP_DAILY_SESSION_BONUS = 20;
	public const XP_LESSON_VALIDATED_BONUS = 50;

	/** @var list<array{level: int, minXp: int, name: string}> */
	public const LEVELS = [
		['level' => 1, 'minXp' => 0, 'name' => 'Curieux'],
		['level' => 2, 'minXp' => 100, 'name' => 'Apprenti'],
		['level' => 3, 'minXp' => 250, 'name' => 'Explorateur'],
		['level' => 4, 'minXp' => 450, 'name' => 'Aventurier'],
		['level' => 5, 'minXp' => 700, 'name' => 'Malin'],
		['level' => 6, 'minXp' => 1000, 'name' => 'Champion'],
		['level' => 7, 'minXp' => 1400, 'name' => 'As des mots'],
		['level' => 8, 'minXp' => 1900, 'name' => 'Maître des mots'],
		['level' => 9, 'minXp' => 2500, 'name' => 'Légende'],
		['level' => 10, 'minXp' => 3200, 'name' => 'Grand maître'],
		['level' => 11, 'minXp' => 4000, 'name' => 'Virtuose'],
		['level' => 12, 'minXp' => 5000, 'name' => 'Incollable'],
	];

	/** @var list<array{id: string, title: string, emoji: string}> */
	public const BADGES = [
		['id' => 'first-session', 'title' => 'Première session', 'emoji' => '🎉'],
		['id' => 'streak-3', 'title' => '3 jours d\'affilée', 'emoji' => '🔥'],
		['id' => 'streak-7', 'title' => 'Une semaine d\'affilée', 'emoji' => '⭐'],
		['id' => 'streak-30', 'title' => 'Un mois d\'affilée', 'emoji' => '🏆'],
		['id' => 'exam-perfect', 'title' => 'Examen sans faute', 'emoji' => '💯'],
		['id' => 'lessons-5', 'title' => '5 leçons validées', 'emoji' => '🏅'],
		['id' => 'mastered-10', 'title' => '10 mots maîtrisés', 'emoji' => '🧠'],
	];

	public function __construct(
		private readonly SessionMapper $sessionMapper,
		private readonly ReviewMapper $reviewMapper,
		private readonly ProgressMapper $progressMapper,
		private readonly LibraryService $libraryService,
		private readonly SrsScheduler $srsScheduler,
	) {
	}

	/**
	 * Gamification snapshot of a user, identical in /home and in summaries.
	 *
	 * @return array{
	 *   xp: int, level: int, levelName: string, levelMinXp: int, nextLevelXp: ?int,
	 *   streak: int, bestStreak: int, daysActive: int, sessionsFinished: int,
	 *   lessonsValidated: int, badges: list<array{id: string, title: string, emoji: string, unlocked: bool}>
	 * }
	 */
	public function getSnapshot(string $userId, ?string $today = null): array {
		$today ??= $this->srsScheduler->today();
		$sessions = $this->sessionMapper->findFinishedByUser($userId);
		$reviews = $this->reviewMapper->findByUser($userId);
		$progressRows = $this->progressMapper->findByUser($userId);

		$accessibleWordIds = [];
		foreach (array_keys(LibraryService::indexWords(
			$this->libraryService->getAccessibleLibrary($userId)['wordsByLesson'],
		)) as $wordId) {
			$accessibleWordIds[(int)$wordId] = true;
		}

		$masteredWords = 0;
		foreach ($progressRows as $progress) {
			$box = $progress->getBox();
			if ($box === SrsScheduler::BOX_COUNT && isset($accessibleWordIds[(int)$progress->getWordId()])) {
				$masteredWords++;
			}
		}

		return $this->buildSnapshot($sessions, $reviews, $masteredWords, $today);
	}

	/**
	 * Pure snapshot computation from explicit history rows.
	 *
	 * @param list<Session> $finishedSessions finished sessions (unfinished ones are ignored)
	 * @param list<Review> $reviews review journal rows in append order
	 * @param int $masteredWords accessible words currently in box 5
	 * @return array{
	 *   xp: int, level: int, levelName: string, levelMinXp: int, nextLevelXp: ?int,
	 *   streak: int, bestStreak: int, daysActive: int, sessionsFinished: int,
	 *   lessonsValidated: int, badges: list<array{id: string, title: string, emoji: string, unlocked: bool}>
	 * }
	 */
	public function buildSnapshot(array $finishedSessions, array $reviews, int $masteredWords, string $today): array {
		$sessions = $this->finishedSessions($finishedSessions);
		$reviewList = [];
		foreach ($reviews as $review) {
			if ($review instanceof Review) {
				$reviewList[] = $review;
			}
		}
		$masteredWords = max(0, $masteredWords);

		$xp = $this->xpFromHistory($sessions, $reviewList);
		$level = $this->levelForXp($xp);
		$streak = $this->streakStats($sessions, $today);
		$lessonsValidated = count($this->validatedLessonIds($sessions));
		$badges = $this->badgesFor([
			'daysActive' => $streak['daysActive'],
			'bestStreak' => $streak['bestStreak'],
			'examPerfect' => $this->hasPerfectExam($sessions),
			'lessonsValidated' => $lessonsValidated,
			'masteredWords' => $masteredWords,
		]);

		return [
			'xp' => $xp,
			'level' => $level['level'],
			'levelName' => $level['levelName'],
			'levelMinXp' => $level['levelMinXp'],
			'nextLevelXp' => $level['nextLevelXp'],
			'streak' => $streak['streak'],
			'bestStreak' => $streak['bestStreak'],
			'daysActive' => $streak['daysActive'],
			'sessionsFinished' => count($sessions),
			'lessonsValidated' => $lessonsValidated,
			'badges' => $badges,
		];
	}

	/**
	 * Total XP derivable from finished sessions and review history.
	 *
	 * @param list<Session> $finishedSessions
	 * @param list<Review> $reviews in append order
	 */
	public function xpFromHistory(array $finishedSessions, array $reviews): int {
		$seen = [];
		$xp = 0;
		foreach ($reviews as $review) {
			if (!$review instanceof Review) {
				continue;
			}
			$sessionId = (int)($review->getSessionId() ?? 0);
			$wordId = (int)$review->getWordId();
			$key = $sessionId . ':' . $wordId;
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			if ($review->getResult() === 'ok') {
				$xp += self::XP_PER_FIRST_TRY_CORRECT;
			}
		}

		foreach ($this->finishedSessions($finishedSessions) as $session) {
			if ($session->getKind() !== Session::KIND_EXAM) {
				$xp += self::XP_DAILY_SESSION_BONUS;
			}
		}
		$xp += count($this->validatedLessonIds($finishedSessions)) * self::XP_LESSON_VALIDATED_BONUS;

		return $xp;
	}

	/**
	 * XP gained by one finished session, for its summary.
	 *
	 * @param bool $isExam true for an exam session, false for a daily one
	 * @param bool $newLessonValidation true only for the first passing exam of a lesson
	 */
	public function xpGained(int $firstTryCorrect, bool $isExam, bool $newLessonValidation): int {
		$xp = max(0, $firstTryCorrect) * self::XP_PER_FIRST_TRY_CORRECT;
		if (!$isExam) {
			$xp += self::XP_DAILY_SESSION_BONUS;
		}
		if ($newLessonValidation) {
			$xp += self::XP_LESSON_VALIDATED_BONUS;
		}
		return $xp;
	}

	/**
	 * Level for a given XP total (12 levels, level 12 has no next threshold).
	 *
	 * @return array{level: int, levelName: string, levelMinXp: int, nextLevelXp: ?int}
	 */
	public function levelForXp(int $xp): array {
		$xp = max(0, $xp);
		$index = 0;
		$count = count(self::LEVELS);
		for ($i = 0; $i < $count; $i++) {
			if ($xp >= self::LEVELS[$i]['minXp']) {
				$index = $i;
			} else {
				break;
			}
		}
		$current = self::LEVELS[$index];
		$next = self::LEVELS[$index + 1] ?? null;
		return [
			'level' => $current['level'],
			'levelName' => $current['name'],
			'levelMinXp' => $current['minXp'],
			'nextLevelXp' => $next !== null ? $next['minXp'] : null,
		];
	}

	/**
	 * Current streak, best streak and distinct active days.
	 *
	 * An active day has at least one finished session (daily or exam) in the
	 * server's local timezone. The current streak ends today if today is
	 * active, otherwise yesterday if yesterday is active, otherwise zero.
	 *
	 * @param list<Session> $finishedSessions
	 * @return array{streak: int, bestStreak: int, daysActive: int}
	 */
	public function streakStats(array $finishedSessions, string $today): array {
		$active = [];
		foreach ($this->finishedSessions($finishedSessions) as $session) {
			$finishedAt = $session->getFinishedAt();
			if ($finishedAt === null) {
				continue;
			}
			$active[$this->srsScheduler->localDate($finishedAt)] = true;
		}

		$dates = array_keys($active);
		sort($dates);
		$daysActive = count($dates);

		$bestStreak = 0;
		$run = 0;
		$previous = null;
		foreach ($dates as $date) {
			if ($previous !== null && $this->srsScheduler->addDays($previous, 1) === $date) {
				$run++;
			} else {
				$run = 1;
			}
			$bestStreak = max($bestStreak, $run);
			$previous = $date;
		}

		$anchor = null;
		if (isset($active[$today])) {
			$anchor = $today;
		} else {
			$yesterday = $this->srsScheduler->addDays($today, -1);
			if (isset($active[$yesterday])) {
				$anchor = $yesterday;
			}
		}

		$streak = 0;
		if ($anchor !== null) {
			$cursor = $anchor;
			while (isset($active[$cursor])) {
				$streak++;
				$cursor = $this->srsScheduler->addDays($cursor, -1);
			}
		}

		return [
			'streak' => $streak,
			'bestStreak' => $bestStreak,
			'daysActive' => $daysActive,
		];
	}

	/**
	 * The fixed list of 7 badges with their unlocked state.
	 *
	 * @param array{daysActive?: int, bestStreak?: int, examPerfect?: bool, lessonsValidated?: int, masteredWords?: int} $stats
	 * @return list<array{id: string, title: string, emoji: string, unlocked: bool}>
	 */
	public function badgesFor(array $stats): array {
		$daysActive = (int)($stats['daysActive'] ?? 0);
		$bestStreak = (int)($stats['bestStreak'] ?? 0);
		$examPerfect = (bool)($stats['examPerfect'] ?? false);
		$lessonsValidated = (int)($stats['lessonsValidated'] ?? 0);
		$masteredWords = (int)($stats['masteredWords'] ?? 0);

		$badges = [];
		foreach (self::BADGES as $definition) {
			$unlocked = match ($definition['id']) {
				'first-session' => $daysActive >= 1,
				'streak-3' => $bestStreak >= 3,
				'streak-7' => $bestStreak >= 7,
				'streak-30' => $bestStreak >= 30,
				'exam-perfect' => $examPerfect,
				'lessons-5' => $lessonsValidated >= 5,
				'mastered-10' => $masteredWords >= 10,
				default => false,
			};
			$badges[] = [
				'id' => $definition['id'],
				'title' => $definition['title'],
				'emoji' => $definition['emoji'],
				'unlocked' => $unlocked,
			];
		}
		return $badges;
	}

	/**
	 * @param list<Session> $sessions
	 * @return list<Session>
	 */
	private function finishedSessions(array $sessions): array {
		$finished = [];
		foreach ($sessions as $session) {
			if ($session instanceof Session && $session->getFinishedAt() !== null) {
				$finished[] = $session;
			}
		}
		return $finished;
	}

	/**
	 * @param list<Session> $finishedSessions
	 * @return list<int>
	 */
	private function validatedLessonIds(array $finishedSessions): array {
		$ids = [];
		foreach ($this->finishedSessions($finishedSessions) as $session) {
			if ($session->getKind() !== Session::KIND_EXAM) {
				continue;
			}
			if ((int)($session->getPassed() ?? 0) !== 1) {
				continue;
			}
			$lessonId = $session->getLessonId();
			if ($lessonId === null) {
				continue;
			}
			$ids[(int)$lessonId] = true;
		}
		return array_keys($ids);
	}

	/**
	 * @param list<Session> $finishedSessions
	 */
	private function hasPerfectExam(array $finishedSessions): bool {
		foreach ($this->finishedSessions($finishedSessions) as $session) {
			if ($session->getKind() !== Session::KIND_EXAM) {
				continue;
			}
			if ((int)($session->getPassed() ?? 0) !== 1) {
				continue;
			}
			$total = (int)($session->getScoreTotal() ?? 0);
			$correct = (int)($session->getScoreCorrect() ?? 0);
			if ($total > 0 && $correct >= $total) {
				return true;
			}
		}
		return false;
	}
}
