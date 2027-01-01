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
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Service\ExerciseSelector;
use OCA\Glossarium\Service\QuizComposer;
use OCA\Glossarium\Service\SrsScheduler;
use PHPUnit\Framework\TestCase;

class QuizComposerTest extends TestCase {
	private const TODAY = '2027-01-15';

	private function composer(?callable $shuffle = null): QuizComposer {
		$shuffle ??= static fn (array $items): array => $items;
		return new QuizComposer(
			new ExerciseSelector($shuffle),
			new SrsScheduler(),
		);
	}

	private function lesson(
		int $id,
		int $sortOrder = 0,
		string $owner = 'papa',
		string $sourceLang = 'en',
		string $targetLang = 'fr',
	): Lesson {
		$lesson = new Lesson();
		$lesson->setId($id);
		$lesson->setOwnerUserId($owner);
		$lesson->setTitle('Lesson ' . $id);
		$lesson->setDescription(null);
		$lesson->setSourceLang($sourceLang);
		$lesson->setTargetLang($targetLang);
		$lesson->setSortOrder($sortOrder);
		$lesson->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		$lesson->setUpdatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $lesson;
	}

	private function word(int $id, int $lessonId, ?string $source = null, ?string $target = null, int $sortOrder = 0): Word {
		$word = new Word();
		$word->setId($id);
		$word->setLessonId($lessonId);
		$word->setSourceText($source ?? 'word' . $id);
		$word->setTargetText($target ?? 'mot' . $id);
		$word->setSortOrder($sortOrder);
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

	public function testNothingToDoReturnsEmptyQueue(): void {
		$lesson = $this->lesson(1);
		$word = $this->word(1, 1);
		$progress = [1 => $this->progress(1, 2, '2027-01-16')];

		$queue = $this->composer()->compose(
			[$lesson],
			[1 => [$word]],
			$progress,
			self::TODAY,
		);

		$this->assertSame([], $queue);
	}

	public function testNoLessonsReturnsEmptyQueue(): void {
		$this->assertSame([], $this->composer()->compose([], [], [], self::TODAY));
	}

	public function testCapsDueAtTenMostOverdueFirstAndFillsWithNew(): void {
		$lesson = $this->lesson(1);
		$words = [];
		$progress = [];
		for ($i = 1; $i <= 12; $i++) {
			$words[] = $this->word($i, 1, 'w' . $i, 'm' . $i, $i);
			// Word 1 is the most overdue (Jan 1), word 12 the least (Jan 12).
			$progress[$i] = $this->progress($i, 1, sprintf('2027-01-%02d', $i));
		}
		for ($i = 13; $i <= 25; $i++) {
			$words[] = $this->word($i, 1, 'w' . $i, 'm' . $i, $i);
		}

		$queue = $this->composer()->compose(
			[$lesson],
			[1 => $words],
			$progress,
			self::TODAY,
		);

		$this->assertCount(15, $queue);
		$this->assertSame(
			[1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 13, 14, 15, 16, 17],
			array_column($queue, 'word_id'),
		);
		$this->assertSame(array_fill(0, 15, false), array_column($queue, 'is_retry'));
	}

	public function testCapsNewAtEight(): void {
		$lesson = $this->lesson(1);
		$words = [];
		for ($i = 1; $i <= 12; $i++) {
			$words[] = $this->word($i, 1, 'w' . $i, 'm' . $i, $i);
		}

		$queue = $this->composer()->compose([$lesson], [1 => $words], [], self::TODAY);

		$this->assertCount(8, $queue);
		$this->assertSame(range(1, 8), array_column($queue, 'word_id'));
	}

	public function testThreeDueAndNewCappedAtEightGivesElevenQuestions(): void {
		$lesson = $this->lesson(1);
		$words = [];
		$progress = [];
		for ($i = 1; $i <= 20; $i++) {
			$words[] = $this->word($i, 1, 'w' . $i, 'm' . $i, $i);
		}
		for ($i = 1; $i <= 3; $i++) {
			$progress[$i] = $this->progress($i, 2, '2027-01-14');
		}

		$queue = $this->composer()->compose([$lesson], [1 => $words], $progress, self::TODAY);

		$this->assertCount(11, $queue);
		$this->assertSame([1, 2, 3], array_slice(array_column($queue, 'word_id'), 0, 3));
	}

	public function testDueWordsSortedMostOverdueFirstThenWordId(): void {
		$lesson = $this->lesson(1);
		$words = [];
		for ($i = 1; $i <= 4; $i++) {
			$words[] = $this->word($i, 1, 'w' . $i, 'm' . $i, $i);
		}
		$progress = [
			1 => $this->progress(1, 1, '2027-01-12'),
			2 => $this->progress(2, 1, '2027-01-15'),
			3 => $this->progress(3, 1, '2027-01-10'),
			4 => $this->progress(4, 1, '2027-01-10'),
		];

		$queue = $this->composer()->compose([$lesson], [1 => $words], $progress, self::TODAY);

		// Jan 10 (ids 3, 4), Jan 12 (id 1), Jan 15 (id 2).
		$this->assertSame([3, 4, 1, 2], array_column($queue, 'word_id'));
	}

	public function testDueTodayIncludedTomorrowExcluded(): void {
		$lesson = $this->lesson(1);
		$words = [
			$this->word(1, 1, 'w1', 'm1', 0),
			$this->word(2, 1, 'w2', 'm2', 1),
		];
		$progress = [
			1 => $this->progress(1, 1, '2027-01-15'),
			2 => $this->progress(2, 1, '2027-01-16'),
		];

		$queue = $this->composer()->compose([$lesson], [1 => $words], $progress, self::TODAY);

		$this->assertSame([1], array_column($queue, 'word_id'));
	}

	public function testNewWordsComeFromFirstAccessibleLessonWithUnseen(): void {
		$seenLesson = $this->lesson(5, 0);
		$currentLesson = $this->lesson(3, 1);
		$laterLesson = $this->lesson(1, 2);
		$wordsByLesson = [
			5 => [$this->word(50, 5, 'a', 'a1', 0)],
			3 => [
				$this->word(30, 3, 'b', 'b1', 0),
				$this->word(31, 3, 'c', 'c1', 1),
			],
			1 => [$this->word(10, 1, 'd', 'd1', 0)],
		];
		$progress = [50 => $this->progress(50, 2, '2027-02-01')];

		$queue = $this->composer()->compose(
			[$laterLesson, $currentLesson, $seenLesson],
			$wordsByLesson,
			$progress,
			self::TODAY,
			[5 => true],
		);

		// Only the current lesson's unseen words: no spill into the next lesson.
		$this->assertSame([30, 31], array_column($queue, 'word_id'));
	}

	public function testCurrentLessonAdvancesWhenAllItsWordsAreSeen(): void {
		$lesson1 = $this->lesson(1, 0);
		$lesson2 = $this->lesson(2, 1);
		$wordsByLesson = [
			1 => [$this->word(1, 1, 'a', 'a1', 0)],
			2 => [
				$this->word(3, 2, 'c', 'c1', 2),
				$this->word(2, 2, 'b', 'b1', 1),
			],
		];
		$progress = [1 => $this->progress(1, 1, '2027-02-01')];

		$queue = $this->composer()->compose(
			[$lesson1, $lesson2],
			$wordsByLesson,
			$progress,
			self::TODAY,
			[1 => true],
		);

		$this->assertSame([2, 3], array_column($queue, 'word_id'));
	}

	public function testNextLessonStaysClosedUntilPreviousExamIsPassed(): void {
		$lesson1 = $this->lesson(1, 0);
		$lesson2 = $this->lesson(2, 1);
		$wordsByLesson = [
			1 => [$this->word(1, 1, 'a', 'a1', 0)],
			2 => [$this->word(2, 2, 'b', 'b1', 0)],
		];
		$progress = [1 => $this->progress(1, 1, '2027-02-01')];

		$closed = $this->composer()->compose(
			[$lesson1, $lesson2],
			$wordsByLesson,
			$progress,
			self::TODAY,
		);
		$this->assertSame([], $closed);

		$open = $this->composer()->compose(
			[$lesson1, $lesson2],
			$wordsByLesson,
			$progress,
			self::TODAY,
			[1 => true],
		);
		$this->assertSame([2], array_column($open, 'word_id'));
	}

	public function testDueWordsFromClosedLessonAreStillProposed(): void {
		$lesson1 = $this->lesson(1, 0);
		$lesson2 = $this->lesson(2, 1);
		$wordsByLesson = [
			1 => [$this->word(1, 1, 'a', 'a1', 0)],
			2 => [
				$this->word(2, 2, 'b', 'b1', 0),
				$this->word(3, 2, 'c', 'c1', 1),
			],
		];
		$progress = [
			1 => $this->progress(1, 1, '2027-02-01'),
			2 => $this->progress(2, 1, '2027-01-15'),
		];

		$queue = $this->composer()->compose(
			[$lesson1, $lesson2],
			$wordsByLesson,
			$progress,
			self::TODAY,
		);

		// Lesson 2 is closed for new words, but its due word is still reviewed.
		$this->assertSame([2], array_column($queue, 'word_id'));
	}

	public function testLockOnlyAppliesWithinTheSameLanguagePair(): void {
		$english1 = $this->lesson(1, 0, 'papa', 'en', 'fr');
		$english2 = $this->lesson(2, 1, 'papa', 'en', 'fr');
		$german1 = $this->lesson(3, 2, 'papa', 'de', 'fr');
		$wordsByLesson = [
			1 => [$this->word(1, 1, 'a', 'a1', 0)],
			2 => [$this->word(2, 2, 'b', 'b1', 0)],
			3 => [$this->word(3, 3, 'c', 'c1', 0)],
		];
		$progress = [1 => $this->progress(1, 1, '2027-02-01')];

		$queue = $this->composer()->compose(
			[$english1, $english2, $german1],
			$wordsByLesson,
			$progress,
			self::TODAY,
		);

		$this->assertSame([3], array_column($queue, 'word_id'));
	}

	public function testFirstLessonOfPairIsNeverLocked(): void {
		$lesson1 = $this->lesson(1, 0);
		$lesson2 = $this->lesson(2, 1);
		$wordsByLesson = [
			1 => [$this->word(1, 1, 'a', 'a1', 0)],
			2 => [$this->word(2, 2, 'b', 'b1', 0)],
		];

		$queue = $this->composer()->compose(
			[$lesson2, $lesson1],
			$wordsByLesson,
			[],
			self::TODAY,
		);

		$this->assertSame([1], array_column($queue, 'word_id'));
	}

	public function testNewWordsSortedBySortOrderThenId(): void {
		$lesson = $this->lesson(1);
		$words = [
			$this->word(30, 1, 'w30', 'm30', 2),
			$this->word(10, 1, 'w10', 'm10', 0),
			$this->word(11, 1, 'w11', 'm11', 0),
			$this->word(20, 1, 'w20', 'm20', 1),
		];

		$queue = $this->composer()->compose([$lesson], [1 => $words], [], self::TODAY);

		$this->assertSame([10, 11, 20, 30], array_column($queue, 'word_id'));
	}

	public function testExerciseChoiceFollowsBoxAndPhraseRules(): void {
		$lesson = $this->lesson(1);
		$words = [
			$this->word(1, 1, 'apple', 'pomme', 0),
			$this->word(2, 1, 'cat', 'chat', 1),
			$this->word(3, 1, 'get up', 'se lever', 2),
			$this->word(4, 1, 'dog', 'chien', 3),
			$this->word(5, 1, 'house', 'maison', 4),
			$this->word(6, 1, 'new word', 'nouveau', 5),
		];
		$progress = [
			1 => $this->progress(1, 1, '2027-01-14'),
			2 => $this->progress(2, 3, '2027-01-14'),
			3 => $this->progress(3, 4, '2027-01-14'),
		];

		$queue = $this->composer()->compose([$lesson], [1 => $words], $progress, self::TODAY);

		$byWord = [];
		foreach ($queue as $item) {
			$byWord[$item['word_id']] = $item;
		}

		// Box 1 single word -> QCM with 4 frozen option ids.
		$this->assertSame(ExerciseSelector::EXERCISE_QCM, $byWord[1]['exercise']);
		$this->assertCount(4, $byWord[1]['option_ids']);
		$this->assertContains(1, $byWord[1]['option_ids']);
		// Box 3 single word, odd (2 + 3) parity -> typing, no options.
		$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $byWord[2]['exercise']);
		$this->assertArrayNotHasKey('option_ids', $byWord[2]);
		// Box 4 phrase -> QCM.
		$this->assertSame(ExerciseSelector::EXERCISE_QCM, $byWord[3]['exercise']);
		$this->assertCount(4, $byWord[3]['option_ids']);
		// Never seen words 4, 5 and 6 -> QCM.
		foreach ([4, 5, 6] as $newWordId) {
			$this->assertSame(ExerciseSelector::EXERCISE_QCM, $byWord[$newWordId]['exercise']);
			$this->assertCount(4, $byWord[$newWordId]['option_ids']);
			$this->assertContains($newWordId, $byWord[$newWordId]['option_ids']);
		}
	}

	public function testDailyProductionBoxesAlternateDictationAndTypingDeterministically(): void {
		$lesson = $this->lesson(1);
		$words = [
			$this->word(10, 1, 'chair', 'la chaise', 0), // box 3, 13 odd -> typing
			$this->word(11, 1, 'table', 'la table', 1), // box 3, 14 even -> dictation
			$this->word(12, 1, 'door', 'la porte', 2), // box 4, 16 even -> dictation
			$this->word(13, 1, 'window', 'la fenêtre', 3), // box 5, 18 even -> dictation
			$this->word(14, 1, 'garden', 'le jardin', 4), // box 5, 19 odd -> typing
			$this->word(16, 1, 'grey/gray', 'gris', 5), // box 4, 20 even but ineligible -> typing
			$this->word(17, 1, 'big cat', 'gros chat', 6), // phrase -> QCM
		];
		$progress = [
			10 => $this->progress(10, 3, '2027-01-14'),
			11 => $this->progress(11, 3, '2027-01-14'),
			12 => $this->progress(12, 4, '2027-01-14'),
			13 => $this->progress(13, 5, '2027-01-14'),
			14 => $this->progress(14, 5, '2027-01-14'),
			16 => $this->progress(16, 4, '2027-01-14'),
			17 => $this->progress(17, 5, '2027-01-14'),
		];

		$queue = $this->composer()->compose([$lesson], [1 => $words], $progress, self::TODAY);

		$byWord = [];
		foreach ($queue as $item) {
			$byWord[$item['word_id']] = $item;
		}
		$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $byWord[10]['exercise']);
		$this->assertArrayNotHasKey('option_ids', $byWord[10]);
		$this->assertSame(ExerciseSelector::EXERCISE_DICTATION, $byWord[11]['exercise']);
		$this->assertArrayNotHasKey('option_ids', $byWord[11]);
		$this->assertSame(ExerciseSelector::EXERCISE_DICTATION, $byWord[12]['exercise']);
		$this->assertSame(ExerciseSelector::EXERCISE_DICTATION, $byWord[13]['exercise']);
		$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $byWord[14]['exercise']);
		$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $byWord[16]['exercise']);
		$this->assertSame(ExerciseSelector::EXERCISE_QCM, $byWord[17]['exercise']);
		$this->assertArrayHasKey('option_ids', $byWord[17]);
	}

	public function testLoneNewWordFallsBackToTyping(): void {
		$lesson = $this->lesson(1);
		$word = $this->word(1, 1, 'apple', 'pomme', 0);

		$queue = $this->composer()->compose([$lesson], [1 => [$word]], [], self::TODAY);

		$this->assertCount(1, $queue);
		$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $queue[0]['exercise']);
		$this->assertArrayNotHasKey('option_ids', $queue[0]);
	}

	public function testDistractorOptionsComeOnlyFromSameLanguagePair(): void {
		$englishLesson = $this->lesson(1, 0, 'papa', 'en', 'fr');
		$germanLesson = $this->lesson(2, 1, 'papa', 'de', 'fr');
		$englishWords = [
			$this->word(1, 1, 'apple', 'pomme', 0),
			$this->word(2, 1, 'cat', 'chat', 1),
			$this->word(3, 1, 'dog', 'chien', 2),
			$this->word(4, 1, 'house', 'maison', 3),
		];
		$germanWords = [
			$this->word(10, 2, 'Apfel', 'pomme', 0),
			$this->word(11, 2, 'Katze', 'chat', 1),
			$this->word(12, 2, 'Hund', 'chien', 2),
			$this->word(13, 2, 'Haus', 'maison', 3),
		];
		$progress = [];
		foreach ([2, 3, 4, 10, 11, 12, 13] as $id) {
			$progress[$id] = $this->progress($id, 2, '2027-02-01');
		}

		$queue = $this->composer()->compose(
			[$englishLesson, $germanLesson],
			[1 => $englishWords, 2 => $germanWords],
			$progress,
			self::TODAY,
		);

		$item = null;
		foreach ($queue as $candidate) {
			if ($candidate['word_id'] === 1) {
				$item = $candidate;
			}
		}
		$this->assertNotNull($item);
		$this->assertSame(ExerciseSelector::EXERCISE_QCM, $item['exercise']);
		foreach ($item['option_ids'] as $optionId) {
			$this->assertLessThan(10, $optionId);
		}
	}

	public function testInjectedShuffleProducesDeterministicOptionOrder(): void {
		$lesson = $this->lesson(1);
		$words = [
			$this->word(1, 1, 'apple', 'pomme', 0),
			$this->word(2, 1, 'cat', 'chat', 1),
			$this->word(3, 1, 'dog', 'chien', 2),
			$this->word(4, 1, 'house', 'maison', 3),
		];
		$progress = [
			2 => $this->progress(2, 2, '2027-02-01'),
			3 => $this->progress(3, 2, '2027-02-01'),
			4 => $this->progress(4, 2, '2027-02-01'),
		];

		$identity = $this->composer()->compose([$lesson], [1 => $words], $progress, self::TODAY);
		$reversed = $this->composer(static fn (array $items): array => array_reverse($items))
			->compose([$lesson], [1 => $words], $progress, self::TODAY);

		$this->assertSame([1, 2, 3, 4], $identity[0]['option_ids']);
		$this->assertSame([2, 3, 4, 1], $reversed[0]['option_ids']);
	}
}
