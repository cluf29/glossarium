<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Service;

use DateTime;
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Service\ExamComposer;
use OCA\Glossarium\Service\ExerciseSelector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExamComposerTest extends TestCase {
	private function composer(?callable $shuffle = null): ExamComposer {
		return new ExamComposer($shuffle ?? static fn (array $items): array => $items);
	}

	private function word(int $id, string $source, string $target = 'mot', int $sortOrder = 0): Word {
		$word = new Word();
		$word->setId($id);
		$word->setLessonId(1);
		$word->setSourceText($source);
		$word->setTargetText($target);
		$word->setSortOrder($sortOrder);
		$word->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $word;
	}

	public function testComposeIncludesEveryWordOnceWithoutRetryOrQcm(): void {
		$words = [
			$this->word(1, 'chair', 'la chaise', 0),
			$this->word(2, 'T-shirt', 'le t-shirt', 1),
			$this->word(3, 'ice cream', 'la glace', 2),
			$this->word(4, 'grey / gray', 'gris', 3),
			$this->word(5, "(one) o'clock", 'une heure', 4),
		];

		$queue = $this->composer()->compose($words);

		$this->assertCount(5, $queue);
		$this->assertSame([1, 2, 3, 4, 5], array_column($queue, 'word_id'));
		$this->assertSame([false, false, false, false, false], array_column($queue, 'is_retry'));
		$this->assertSame([], array_values(array_filter(
			$queue,
			static fn (array $item): bool => $item['exercise'] === ExerciseSelector::EXERCISE_QCM,
		)));
		foreach ($queue as $item) {
			$this->assertArrayNotHasKey('option_ids', $item);
			$this->assertContains($item['exercise'], [
				ExerciseSelector::EXERCISE_DICTATION,
				ExerciseSelector::EXERCISE_TYPING,
			]);
		}
	}

	public function testComposeUsesDictationOnlyForEligibleWordsAndTypingForTheRest(): void {
		$queue = $this->composer()->compose([
			$this->word(1, 'chair', 'la chaise', 0),
			$this->word(2, 'T-shirt', 'le t-shirt', 1),
			$this->word(3, 'ice cream', 'la glace', 2),
			$this->word(4, 'grey / gray', 'gris', 3),
			$this->word(5, "(one) o'clock", 'une heure', 4),
			$this->word(6, 'a', 'un', 5),
		]);

		$byWord = [];
		foreach ($queue as $item) {
			$byWord[$item['word_id']] = $item['exercise'];
		}
		$this->assertSame(ExerciseSelector::EXERCISE_DICTATION, $byWord[1]);
		$this->assertSame(ExerciseSelector::EXERCISE_DICTATION, $byWord[2]);
		$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $byWord[3]);
		$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $byWord[4]);
		$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $byWord[5]);
		$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $byWord[6]);
	}

	public function testComposeUsesInjectedShuffleOrder(): void {
		$words = [
			$this->word(10, 'cat', 'chat', 0),
			$this->word(20, 'dog', 'chien', 1),
			$this->word(30, 'house', 'maison', 2),
		];

		$reversed = $this->composer(static fn (array $items): array => array_reverse($items))
			->compose($words);

		$this->assertSame([30, 20, 10], array_column($reversed, 'word_id'));
	}

	public function testComposeSortsByLessonOrderBeforeShuffling(): void {
		$words = [
			$this->word(3, 'third', 'trois', 2),
			$this->word(1, 'first', 'un', 0),
			$this->word(2, 'second', 'deux', 1),
		];

		$queue = $this->composer()->compose($words);

		$this->assertSame([1, 2, 3], array_column($queue, 'word_id'));
	}

	public function testComposeCapsAtThirtyQuestions(): void {
		$words = [];
		for ($i = 1; $i <= 35; $i++) {
			$words[] = $this->word($i, 'word' . $i, 'mot' . $i, $i);
		}

		$queue = $this->composer()->compose($words);

		$this->assertCount(ExamComposer::MAX_QUESTIONS, $queue);
		$this->assertSame(30, ExamComposer::MAX_QUESTIONS);
		$ids = array_column($queue, 'word_id');
		$this->assertCount(30, array_unique($ids));
		// Identity shuffle keeps the first 30 in lesson order.
		$this->assertSame(range(1, 30), $ids);
	}

	public function testComposeWithMoreThanThirtyUsesShuffleBeforeCapping(): void {
		$words = [];
		for ($i = 1; $i <= 35; $i++) {
			$words[] = $this->word($i, 'word' . $i, 'mot' . $i, $i);
		}

		$reversed = $this->composer(static fn (array $items): array => array_reverse($items))
			->compose($words);

		$this->assertCount(30, $reversed);
		$this->assertSame(range(35, 6, -1), array_column($reversed, 'word_id'));
	}

	public function testComposeWithNoWordsReturnsEmptyQueue(): void {
		$this->assertSame([], $this->composer()->compose([]));
	}

	/**
	 * @return iterable<string, array{0: string, 1: bool}>
	 */
	public static function dictationCases(): iterable {
		yield 'chair' => ['chair', true];
		yield 'T-shirt' => ['T-shirt', true];
		yield 'T–shirt en dash' => ['T–shirt', true];
		yield "o'clock" => ["o'clock", true];
		yield 'padded word' => ['  apple  ', true];
		yield 'two words' => ['ice cream', false];
		yield 'slash alternatives' => ['grey / gray', false];
		yield 'semicolon alternatives' => ['mum; mother', false];
		yield 'comma alternatives' => ['big, large', false];
		yield 'parentheses' => ["(one) o'clock", false];
		yield 'single letter' => ['a', false];
		yield 'empty' => ['', false];
		yield 'spaces only' => ['   ', false];
		yield 'digits only' => ['42', false];
		yield 'hyphen only' => ['--', false];
	}

	#[DataProvider('dictationCases')]
	public function testIsDictationEligible(string $source, bool $expected): void {
		$this->assertSame($expected, $this->composer()->isDictationEligible($source));
	}

	/**
	 * @return iterable<string, array{0: int, 1: int}>
	 */
	public static function requiredCases(): iterable {
		yield '10 words' => [10, 8];
		yield '9 words' => [9, 8];
		yield '12 words' => [12, 10];
		yield '8 words' => [8, 7];
		yield '1 word' => [1, 1];
		yield '0 words' => [0, 0];
		yield '30 words' => [30, 24];
	}

	#[DataProvider('requiredCases')]
	public function testRequiredCorrectRoundsUp(int $total, int $expected): void {
		$this->assertSame($expected, $this->composer()->requiredCorrect($total));
	}

	/**
	 * @return iterable<string, array{0: int, 1: int, 2: bool}>
	 */
	public static function passedCases(): iterable {
		yield '10 words exact threshold' => [8, 10, true];
		yield '10 words one below' => [7, 10, false];
		yield '9 words exact threshold' => [8, 9, true];
		yield '9 words one below' => [7, 9, false];
		yield '12 words exact threshold' => [10, 12, true];
		yield '12 words one below' => [9, 12, false];
		yield 'perfect' => [10, 10, true];
		yield 'zero correct' => [0, 10, false];
		yield 'zero words is a failure' => [0, 0, false];
		yield 'single word' => [1, 1, true];
	}

	#[DataProvider('passedCases')]
	public function testIsPassed(int $correct, int $total, bool $expected): void {
		$this->assertSame($expected, $this->composer()->isPassed($correct, $total));
	}

	public function testPercentRoundsAndHandlesZeroTotal(): void {
		$composer = $this->composer();
		$this->assertSame(90, $composer->percent(9, 10));
		$this->assertSame(100, $composer->percent(10, 10));
		$this->assertSame(67, $composer->percent(2, 3));
		$this->assertSame(0, $composer->percent(0, 0));
	}
}
