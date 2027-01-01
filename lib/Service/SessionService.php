<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use DateTime;
use DateTimeZone;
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
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use Throwable;

/**
 * Server-side quiz session engine. The remaining queue lives in the session
 * row (JSON) so the client is a stateless "question -> answer -> next" loop
 * that survives a page reload.
 *
 * Grading, progress planning, review journaling, retry handling and on-the-fly
 * cleanup of deleted words all happen here. Exam sessions share the same loop
 * but never re-test, grade writing only (dictation/typing), and apply a
 * measurement-only SRS plan (correct keeps box and due date, wrong resets to
 * box 1 due tomorrow). A failed exam resets the lesson's progress rows for
 * that learner (words come back as new; the review journal is kept).
 */
class SessionService {
	/**
	 * Maximum accepted answer length (characters). Matches the word text
	 * scale and keeps normalisation bounded on hostile payloads.
	 */
	public const MAX_ANSWER_LENGTH = 500;

	public function __construct(
		private readonly SessionMapper $sessionMapper,
		private readonly ProgressMapper $progressMapper,
		private readonly ReviewMapper $reviewMapper,
		private readonly LibraryService $libraryService,
		private readonly QuizComposer $quizComposer,
		private readonly ExamComposer $examComposer,
		private readonly AnswerGrader $answerGrader,
		private readonly SrsScheduler $srsScheduler,
		private readonly IDBConnection $db,
		private readonly GamificationService $gamificationService,
	) {
	}

	/**
	 * Creates a new session or resumes the user's unfinished daily one.
	 *
	 * @return array{sessionId: ?int, question: ?array<string, mixed>}
	 */
	public function createOrResume(string $userId, ?string $today = null): array {
		$today ??= $this->srsScheduler->today();
		$library = $this->libraryService->getAccessibleLibrary($userId);
		$wordsById = LibraryService::indexWords($library['wordsByLesson']);
		$lessonsById = $this->indexLessons($library['lessons']);

		$open = $this->sessionMapper->findOpenByUser($userId);
		if ($open !== null) {
			$this->sanitizeQueue($open, $wordsById);
			if ($open->getFinishedAt() === null) {
				$state = $this->buildState($open, $wordsById, $lessonsById, $today);
				return [
					'sessionId' => (int)$open->getId(),
					'question' => $state['question'],
				];
			}
		}

		$progressByWord = $this->indexProgress($this->progressMapper->findByUser($userId));
		$validatedLessonIds = ExamGate::validatedLessonIds(
			$this->sessionMapper->findFinishedExamsByUser($userId),
		);
		$queue = $this->quizComposer->compose(
			$library['lessons'],
			$library['wordsByLesson'],
			$progressByWord,
			$today,
			$validatedLessonIds,
		);
		if ($queue === []) {
			return ['sessionId' => null, 'question' => null];
		}

		$session = new Session();
		$session->setUserId($userId);
		$session->setKind(Session::KIND_DAILY);
		$session->setStartedAt($this->now());
		$session->setFinishedAt(null);
		$session->setQueue($queue);
		$session = $this->sessionMapper->insert($session);

		return [
			'sessionId' => (int)$session->getId(),
			'question' => $this->buildQuestion($queue[0], $queue, $wordsById, 0),
		];
	}

	/**
	 * Session state: current question, progress (n/total) and summary once finished.
	 *
	 * @return array<string, mixed>
	 * @throws NotFoundException when the session does not exist or belongs to another user
	 */
	public function getSession(string $userId, int $sessionId, ?string $today = null): array {
		$today ??= $this->srsScheduler->today();
		$session = $this->findOwnedSession($userId, $sessionId);
		$library = $this->libraryService->getAccessibleLibrary($userId);
		$wordsById = LibraryService::indexWords($library['wordsByLesson']);
		$lessonsById = $this->indexLessons($library['lessons']);
		if ($session->getFinishedAt() === null) {
			$this->sanitizeQueue($session, $wordsById);
		}
		return $this->buildState($session, $wordsById, $lessonsById, $today);
	}

	/**
	 * State of the user's unfinished daily session, if any (for the home screen).
	 *
	 * @return ?array<string, mixed>
	 */
	public function getOpenSessionState(string $userId): ?array {
		$today = $this->srsScheduler->today();
		$open = $this->sessionMapper->findOpenByUser($userId);
		if ($open === null) {
			return null;
		}
		$library = $this->libraryService->getAccessibleLibrary($userId);
		$wordsById = LibraryService::indexWords($library['wordsByLesson']);
		$lessonsById = $this->indexLessons($library['lessons']);
		$this->sanitizeQueue($open, $wordsById);
		if ($open->getFinishedAt() !== null) {
			return null;
		}
		return $this->buildState($open, $wordsById, $lessonsById, $today);
	}

	/**
	 * Grades the answer to the current question, updates progress, journals
	 * the review, pops the queue and appends a retry on a first-attempt miss
	 * (daily sessions only).
	 *
	 * @param array<string, mixed> $data {wordId, answer}
	 * @return array{correct: bool, expected: string, next: ?array<string, mixed>, summary?: array<string, mixed>}
	 * @throws NotFoundException
	 * @throws ValidationException
	 */
	public function answer(string $userId, int $sessionId, array $data, ?string $today = null): array {
		$today ??= $this->srsScheduler->today();
		$session = $this->findOwnedSession($userId, $sessionId);
		$library = $this->libraryService->getAccessibleLibrary($userId);
		$wordsById = LibraryService::indexWords($library['wordsByLesson']);
		$lessonsById = $this->indexLessons($library['lessons']);

		if ($session->getFinishedAt() === null) {
			$this->sanitizeQueue($session, $wordsById);
		}
		if ($session->getFinishedAt() !== null) {
			throw new ValidationException('Cette session est terminée');
		}
		$queue = $session->getQueue() ?? [];
		if ($queue === []) {
			throw new ValidationException('Cette session est terminée');
		}
		$item = $queue[0];

		$wordId = $this->parseInt($data['wordId'] ?? null);
		if ($wordId === null) {
			throw new ValidationException('L\'identifiant du mot est requis');
		}
		if ($wordId !== (int)$item['word_id']) {
			throw new ValidationException('La réponse ne correspond pas à la question en cours');
		}
		$word = $wordsById[$wordId] ?? null;
		if ($word === null) {
			throw new ValidationException('Ce mot n\'est plus disponible');
		}

		$exercise = (string)($item['exercise'] ?? '');
		$answer = $data['answer'] ?? null;
		if ($answer === null) {
			throw new ValidationException('La réponse est requise');
		}
		if (is_string($answer) && (
			strlen($answer) > self::MAX_ANSWER_LENGTH * 4
			|| mb_strlen($answer, 'UTF-8') > self::MAX_ANSWER_LENGTH
		)) {
			throw new ValidationException('La réponse est trop longue');
		}
		if ($exercise === ExerciseSelector::EXERCISE_QCM) {
			$answerId = $this->parseInt($answer);
			$optionIds = array_map('intval', $item['option_ids'] ?? []);
			if ($answerId === null || !in_array($answerId, $optionIds, true)) {
				throw new ValidationException('Option de réponse invalide');
			}
			$correct = $this->answerGrader->gradeQcm($answerId, $wordId);
			$expected = (string)$word->getTargetText();
		} elseif (
			$exercise === ExerciseSelector::EXERCISE_TYPING
			|| $exercise === ExerciseSelector::EXERCISE_DICTATION
		) {
			if (!is_string($answer)) {
				throw new ValidationException('La réponse doit être un texte');
			}
			$correct = $this->answerGrader->gradeTyping($answer, (string)$word->getSourceText());
			$expected = (string)$word->getSourceText();
		} else {
			throw new ValidationException('Type d\'exercice inconnu');
		}

		$answeredBefore = $this->reviewMapper->countBySession($sessionId);
		$isRetry = (bool)($item['is_retry'] ?? false);
		$isExam = $this->isExam($session);

		array_shift($queue);
		if (!$correct && !$isRetry && !$isExam) {
			$retry = $item;
			$retry['is_retry'] = true;
			$queue[] = $retry;
		}
		$finished = $queue === [];

		// The review, the progress update and the depiled session commit or
		// roll back together so a failure never leaves a partial answer state.
		$this->db->beginTransaction();
		try {
			$this->recordAnswer($userId, $sessionId, $word, $exercise, $isRetry, $correct, $today, $isExam);
			$session->setQueue($queue);
			if ($finished) {
				$session->setFinishedAt($this->now());
				if ($isExam) {
					$this->applyExamOutcome($session, $wordsById);
				}
			}
			$session = $this->sessionMapper->update($session);
			$this->db->commit();
		} catch (Throwable $e) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			throw $e;
		}

		$next = $finished
			? null
			: $this->buildQuestion($queue[0], $queue, $wordsById, $answeredBefore + 1);

		$result = [
			'correct' => $correct,
			'expected' => $expected,
			'next' => $next,
		];
		if ($finished) {
			$result['summary'] = $this->buildSummary($session, $wordsById, $lessonsById, $today);
		}
		return $result;
	}

	/**
	 * Removes disappeared words from the remaining queue, degrades broken QCM
	 * items to typing, and finishes the session if nothing is left. Persists
	 * the session only when something actually changed.
	 *
	 * @param array<int, Word> $wordsById
	 */
	private function sanitizeQueue(Session $session, array $wordsById): void {
		$queue = $session->getQueue() ?? [];
		$sanitized = [];
		foreach ($queue as $item) {
			if (!is_array($item)) {
				continue;
			}
			$wordId = isset($item['word_id']) ? (int)$item['word_id'] : 0;
			if (!isset($wordsById[$wordId])) {
				continue;
			}
			$rawExercise = (string)($item['exercise'] ?? '');
			$exercise = $rawExercise === ExerciseSelector::EXERCISE_QCM
				? ExerciseSelector::EXERCISE_QCM
				: ($rawExercise === ExerciseSelector::EXERCISE_DICTATION
					? ExerciseSelector::EXERCISE_DICTATION
					: ExerciseSelector::EXERCISE_TYPING);
			$newItem = [
				'word_id' => $wordId,
				'exercise' => $exercise,
			];
			if ($exercise === ExerciseSelector::EXERCISE_QCM) {
				$optionIds = [];
				foreach (($item['option_ids'] ?? []) as $optionId) {
					$optionId = (int)$optionId;
					if (isset($wordsById[$optionId]) && !in_array($optionId, $optionIds, true)) {
						$optionIds[] = $optionId;
					}
				}
				if (!in_array($wordId, $optionIds, true)) {
					$optionIds[] = $wordId;
				}
				if (count($optionIds) < 2) {
					$newItem['exercise'] = ExerciseSelector::EXERCISE_TYPING;
				} else {
					$newItem['option_ids'] = $optionIds;
				}
			}
			$newItem['is_retry'] = (bool)($item['is_retry'] ?? false);
			$sanitized[] = $newItem;
		}

		$changed = json_encode($sanitized) !== json_encode($queue);
		if ($changed) {
			$session->setQueue($sanitized);
		}
		if ($sanitized === [] && $session->getFinishedAt() === null) {
			$session->setFinishedAt($this->now());
			if ($this->isExam($session)) {
				$this->applyExamOutcome($session, $wordsById);
			}
			$changed = true;
		}
		if ($changed) {
			$this->sessionMapper->update($session);
		}
	}

	/**
	 * @param array<int, Word> $wordsById
	 * @param array<int, Lesson> $lessonsById
	 * @return array<string, mixed>
	 */
	private function buildState(Session $session, array $wordsById, array $lessonsById, string $today): array {
		$sessionId = (int)$session->getId();
		$queue = $session->getQueue() ?? [];
		$finished = $session->getFinishedAt() !== null;
		$answered = $this->reviewMapper->countBySession($sessionId);
		$isExam = $this->isExam($session);

		$question = null;
		if (!$finished && $queue !== []) {
			$question = $this->buildQuestion($queue[0], $queue, $wordsById, $answered);
		}

		$state = [
			'sessionId' => $sessionId,
			'kind' => $isExam ? Session::KIND_EXAM : Session::KIND_DAILY,
			'finished' => $finished,
			'question' => $question,
			'index' => $finished ? $answered : $answered + 1,
			'total' => $answered + count($queue),
		];
		if ($isExam) {
			$lessonId = $session->getLessonId();
			$state['lessonId'] = $lessonId !== null ? (int)$lessonId : null;
			$state['lessonTitle'] = $this->lessonTitle($lessonsById, $lessonId);
		}
		if ($finished) {
			$state['summary'] = $this->buildSummary($session, $wordsById, $lessonsById, $today);
		}
		return $state;
	}

	/**
	 * @param array<string, mixed> $item
	 * @param list<array<string, mixed>> $queue
	 * @param array<int, Word> $wordsById
	 * @return array<string, mixed>
	 */
	private function buildQuestion(array $item, array $queue, array $wordsById, int $answered): array {
		$wordId = (int)$item['word_id'];
		$word = $wordsById[$wordId] ?? null;
		if ($word === null) {
			throw new NotFoundException('Mot introuvable');
		}
		$exercise = (string)($item['exercise'] ?? '');
		$isQcm = $exercise === ExerciseSelector::EXERCISE_QCM;
		$isDictation = $exercise === ExerciseSelector::EXERCISE_DICTATION;
		$question = [
			'wordId' => $wordId,
			'exercise' => $isQcm
				? ExerciseSelector::EXERCISE_QCM
				: ($isDictation ? ExerciseSelector::EXERCISE_DICTATION : ExerciseSelector::EXERCISE_TYPING),
			'direction' => $isQcm ? 'en_fr' : 'fr_en',
			'prompt' => $isQcm ? (string)$word->getSourceText() : (string)$word->getTargetText(),
		];
		if ($isDictation) {
			$question['spokenText'] = (string)$word->getSourceText();
		}
		if ($isQcm) {
			$options = [];
			foreach (($item['option_ids'] ?? []) as $optionId) {
				$optionId = (int)$optionId;
				if (!isset($wordsById[$optionId])) {
					continue;
				}
				$options[] = [
					'wordId' => $optionId,
					'text' => (string)$wordsById[$optionId]->getTargetText(),
				];
			}
			$question['options'] = $options;
		}
		$question['index'] = $answered + 1;
		$question['total'] = $answered + count($queue);
		return $question;
	}

	/**
	 * Updates progress and appends the review journal row.
	 *
	 * Daily sessions keep the existing Leitner planning (first answer decides,
	 * retry freezes it). Exam sessions measure mastery: a correct answer
	 * leaves box, due date and counters untouched; a wrong answer applies the
	 * existing reset rule (box 1, due tomorrow, wrong_count + 1).
	 */
	private function recordAnswer(
		string $userId,
		int $sessionId,
		Word $word,
		string $exercise,
		bool $isRetry,
		bool $correct,
		string $today,
		bool $isExam,
	): void {
		$wordId = (int)$word->getId();
		$now = $this->now();
		$progress = $this->progressMapper->findByUserAndWord($userId, $wordId);
		$currentBox = $progress?->getBox();

		if ($isExam) {
			if ($correct) {
				if ($progress === null) {
					$schedule = $this->srsScheduler->schedule(null, true, $today);
					$boxBefore = $schedule['boxBefore'];
					$boxAfter = $schedule['box'];
					$newProgress = new Progress();
					$newProgress->setUserId($userId);
					$newProgress->setWordId($wordId);
					$newProgress->setBox($boxAfter);
					$newProgress->setDueDate($schedule['dueDate']);
					$newProgress->setLastReviewedAt($now);
					$newProgress->setCorrectCount(1);
					$newProgress->setWrongCount(0);
					$newProgress->setCreatedAt($now);
					$this->progressMapper->insert($newProgress);
				} else {
					$boxBefore = min(SrsScheduler::BOX_COUNT, max(1, (int)$currentBox));
					$boxAfter = $boxBefore;
				}
			} else {
				$schedule = $this->srsScheduler->schedule($currentBox, false, $today);
				$boxBefore = $schedule['boxBefore'];
				$boxAfter = $schedule['box'];
				if ($progress === null) {
					$newProgress = new Progress();
					$newProgress->setUserId($userId);
					$newProgress->setWordId($wordId);
					$newProgress->setBox($boxAfter);
					$newProgress->setDueDate($schedule['dueDate']);
					$newProgress->setLastReviewedAt($now);
					$newProgress->setCorrectCount(0);
					$newProgress->setWrongCount(1);
					$newProgress->setCreatedAt($now);
					$this->progressMapper->insert($newProgress);
				} else {
					$progress->setBox($boxAfter);
					$progress->setDueDate($schedule['dueDate']);
					$progress->setLastReviewedAt($now);
					$progress->setWrongCount(($progress->getWrongCount() ?? 0) + 1);
					$this->progressMapper->update($progress);
				}
			}
			$this->insertReview($userId, $wordId, $sessionId, $now, $exercise, $boxBefore, $boxAfter, $correct);
			return;
		}

		$planning = !$isRetry || $currentBox === null;
		if ($planning) {
			$schedule = $this->srsScheduler->schedule($currentBox, $correct, $today);
			$boxBefore = $schedule['boxBefore'];
			$boxAfter = $schedule['box'];
			$dueDate = $schedule['dueDate'];
		} else {
			$boxBefore = $currentBox;
			$boxAfter = $currentBox;
			$dueDate = null;
		}

		$this->insertReview($userId, $wordId, $sessionId, $now, $exercise, $boxBefore, $boxAfter, $correct);

		if ($progress === null) {
			$progress = new Progress();
			$progress->setUserId($userId);
			$progress->setWordId($wordId);
			$progress->setBox($boxAfter);
			$progress->setDueDate($dueDate ?? $this->srsScheduler->nextDueDate($today, $boxAfter));
			$progress->setLastReviewedAt($now);
			$progress->setCorrectCount($correct ? 1 : 0);
			$progress->setWrongCount($correct ? 0 : 1);
			$progress->setCreatedAt($now);
			$this->progressMapper->insert($progress);
		} else {
			if ($planning) {
				$progress->setBox($boxAfter);
				$progress->setDueDate($dueDate);
			}
			$progress->setLastReviewedAt($now);
			$progress->setCorrectCount(($progress->getCorrectCount() ?? 0) + ($correct ? 1 : 0));
			$progress->setWrongCount(($progress->getWrongCount() ?? 0) + ($correct ? 0 : 1));
			$this->progressMapper->update($progress);
		}
	}

	private function insertReview(
		string $userId,
		int $wordId,
		int $sessionId,
		DateTime $now,
		string $exercise,
		int $boxBefore,
		int $boxAfter,
		bool $correct,
	): void {
		$review = new Review();
		$review->setUserId($userId);
		$review->setWordId($wordId);
		$review->setSessionId($sessionId);
		$review->setReviewedAt($now);
		$review->setResult($correct ? 'ok' : 'wrong');
		$review->setExercise($exercise);
		$review->setBoxBefore($boxBefore);
		$review->setBoxAfter($boxAfter);
		$this->reviewMapper->insert($review);
	}

	/**
	 * @param array<int, Word> $wordsById
	 * @param array<int, Lesson> $lessonsById
	 * @return array{total: int, firstTryCorrect: int, wrongWords: list<array{wordId: int, sourceText: string, targetText: string}>, xpGained: int, gamification: array<string, mixed>, exam?: array<string, mixed>}
	 */
	private function buildSummary(Session $session, array $wordsById, array $lessonsById, string $today): array {
		$sessionId = (int)$session->getId();
		$firstByWord = $this->firstReviewsByWord($sessionId);

		$firstTryCorrect = 0;
		$wrongWords = [];
		foreach ($firstByWord as $wordId => $review) {
			if ($review->getResult() === 'ok') {
				$firstTryCorrect++;
				continue;
			}
			$word = $wordsById[$wordId] ?? null;
			if ($word === null) {
				continue;
			}
			$wrongWords[] = [
				'wordId' => $wordId,
				'sourceText' => (string)$word->getSourceText(),
				'targetText' => (string)$word->getTargetText(),
			];
		}

		$total = count($firstByWord);
		$isExam = $this->isExam($session);
		$passed = false;
		$alreadyValidated = false;
		if ($isExam) {
			$passed = $this->examComposer->isPassed($firstTryCorrect, $total);
			$alreadyValidated = $this->isLessonAlreadyValidated($session);
		}

		$summary = [
			'total' => $total,
			'firstTryCorrect' => $firstTryCorrect,
			'wrongWords' => $wrongWords,
			'xpGained' => $this->gamificationService->xpGained(
				$firstTryCorrect,
				$isExam,
				$isExam && $passed && !$alreadyValidated,
			),
			'gamification' => $this->gamificationService->getSnapshot((string)$session->getUserId(), $today),
		];
		if ($isExam) {
			$lessonId = $session->getLessonId();
			$summary['exam'] = [
				'lessonId' => $lessonId !== null ? (int)$lessonId : null,
				'lessonTitle' => $this->lessonTitle($lessonsById, $lessonId),
				'percent' => $this->examComposer->percent($firstTryCorrect, $total),
				'required' => $this->examComposer->requiredCorrect($total),
				'passPercent' => ExamComposer::PASS_PERCENT,
				'passed' => $passed,
				'alreadyValidated' => $alreadyValidated,
			];
		}
		return $summary;
	}

	/**
	 * @return array<int, Review> word id => first review of the session (append order)
	 */
	private function firstReviewsByWord(int $sessionId): array {
		$firstByWord = [];
		foreach ($this->reviewMapper->findBySession($sessionId) as $review) {
			$wordId = (int)$review->getWordId();
			if (!array_key_exists($wordId, $firstByWord)) {
				$firstByWord[$wordId] = $review;
			}
		}
		return $firstByWord;
	}

	/**
	 * Records the exam score and, on a failed exam, resets the lesson for this
	 * learner: its progress rows are removed so the words come back as new in
	 * daily sessions. The review journal is append-only and kept intact.
	 *
	 * @param array<int, Word> $wordsById
	 */
	private function applyExamOutcome(Session $session, array $wordsById): void {
		$this->applyExamScore($session);
		if ((int)($session->getPassed() ?? 0) === 1) {
			return;
		}
		$lessonId = $session->getLessonId();
		if ($lessonId === null) {
			return;
		}
		$wordIds = [];
		foreach ($wordsById as $word) {
			if ((int)$word->getLessonId() === (int)$lessonId) {
				$wordIds[] = (int)$word->getId();
			}
		}
		if ($wordIds !== []) {
			$this->progressMapper->deleteByUserAndWords((string)$session->getUserId(), $wordIds);
		}
	}

	/**
	 * Sets score_total, score_correct and passed from the session's first
	 * reviews. Called once when an exam finishes (answer or cleanup).
	 */
	private function applyExamScore(Session $session): void {
		$sessionId = $session->getId() !== null ? (int)$session->getId() : null;
		$firstByWord = $sessionId !== null ? $this->firstReviewsByWord($sessionId) : [];
		$total = count($firstByWord);
		$correct = 0;
		foreach ($firstByWord as $review) {
			if ($review->getResult() === 'ok') {
				$correct++;
			}
		}
		$session->setScoreTotal($total);
		$session->setScoreCorrect($correct);
		$session->setPassed($this->examComposer->isPassed($correct, $total) ? 1 : 0);
	}

	/**
	 * True when another finished passing exam already validated this lesson
	 * before the current attempt (badge already earned).
	 */
	private function isLessonAlreadyValidated(Session $session): bool {
		$lessonId = $session->getLessonId();
		if ($lessonId === null) {
			return false;
		}
		$userId = (string)$session->getUserId();
		$currentId = $session->getId() !== null ? (int)$session->getId() : null;
		foreach ($this->sessionMapper->findFinishedExamsByUser($userId) as $exam) {
			if ((int)$exam->getLessonId() !== (int)$lessonId) {
				continue;
			}
			if ((int)($exam->getPassed() ?? 0) !== 1) {
				continue;
			}
			if ($currentId !== null && (int)$exam->getId() === $currentId) {
				continue;
			}
			return true;
		}
		return false;
	}

	private function isExam(Session $session): bool {
		return $session->getKind() === Session::KIND_EXAM;
	}

	/**
	 * @param array<int, Lesson> $lessonsById
	 */
	private function lessonTitle(array $lessonsById, ?int $lessonId): ?string {
		if ($lessonId === null || !isset($lessonsById[$lessonId])) {
			return null;
		}
		return (string)$lessonsById[$lessonId]->getTitle();
	}

	/**
	 * @param list<Lesson> $lessons
	 * @return array<int, Lesson>
	 */
	private function indexLessons(array $lessons): array {
		$map = [];
		foreach ($lessons as $lesson) {
			$map[(int)$lesson->getId()] = $lesson;
		}
		return $map;
	}

	/**
	 * @throws NotFoundException
	 */
	private function findOwnedSession(string $userId, int $sessionId): Session {
		try {
			$session = $this->sessionMapper->find($sessionId);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Session introuvable', 0, $e);
		}
		if ($session->getUserId() !== $userId) {
			throw new NotFoundException('Session introuvable');
		}
		return $session;
	}

	/**
	 * @param Progress[] $rows
	 * @return array<int, Progress>
	 */
	private function indexProgress(array $rows): array {
		$map = [];
		foreach ($rows as $progress) {
			$map[(int)$progress->getWordId()] = $progress;
		}
		return $map;
	}

	private function parseInt(mixed $value): ?int {
		if (is_int($value)) {
			return $value;
		}
		if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
			return (int)trim($value);
		}
		return null;
	}

	private function now(): DateTime {
		return new DateTime('now', new DateTimeZone('UTC'));
	}
}
