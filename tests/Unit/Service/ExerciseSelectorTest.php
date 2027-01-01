<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Service;

use DateTime;
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Service\ExerciseSelector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExerciseSelectorTest extends TestCase {
	private function selector(?callable $shuffle = null): ExerciseSelector {
		return new ExerciseSelector($shuffle ?? static fn (array $items): array => $items);
	}

	private function word(int $id, int $lessonId, string $source, string $target, int $sortOrder = 0): Word {
		$word = new Word();
		$word->setId($id);
		$word->setLessonId($lessonId);
		$word->setSourceText($source);
		$word->setTargetText($target);
		$word->setSortOrder($sortOrder);
		$word->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $word;
	}

	/** @return list<Word> */
	private function pool(int $lessonId = 1): array {
		return [
			$this->word(1, $lessonId, 'apple', 'pomme'),
			$this->word(2, $lessonId, 'cat', 'chat'),
			$this->word(3, $lessonId, 'dog', 'chien'),
			$this->word(4, $lessonId, 'house', 'maison'),
			$this->word(5, $lessonId, 'school', 'école'),
		];
	}

	public function testNeverSeenSingleWordGetsQcmWithFourOptions(): void {
		$pool = $this->pool();
		$result = $this->selector()->select($pool[0], null, $pool);

		$this->assertSame(ExerciseSelector::EXERCISE_QCM, $result['exercise']);
		$this->assertSame([1, 2, 3, 4], $result['optionIds']);
		$this->assertCount(4, $result['optionIds']);
		$this->assertContains(1, $result['optionIds']);
	}

	public function testBoxOneAndTwoUseQcmEvenForBoxTwo(): void {
		$pool = $this->pool();
		foreach ([1, 2] as $box) {
			$result = $this->selector()->select($pool[0], $box, $pool);
			$this->assertSame(ExerciseSelector::EXERCISE_QCM, $result['exercise'], 'box ' . $box);
			$this->assertCount(4, $result['optionIds']);
		}
	}

	public function testBoxThreeToFiveAlternateDictationAndTypingByWordIdAndBoxParity(): void {
		$pool = $this->pool();
		// Word 1: (1 + 3) even -> dictation, (1 + 4) odd -> typing.
		$expectedForWord1 = [
			3 => ExerciseSelector::EXERCISE_DICTATION,
			4 => ExerciseSelector::EXERCISE_TYPING,
			5 => ExerciseSelector::EXERCISE_DICTATION,
		];
		foreach ($expectedForWord1 as $box => $exercise) {
			$result = $this->selector()->select($pool[0], $box, $pool);
			$this->assertSame($exercise, $result['exercise'], 'word 1 box ' . $box);
			$this->assertSame([], $result['optionIds']);
		}
		// Word 2 flips the parity for the same boxes.
		$expectedForWord2 = [
			3 => ExerciseSelector::EXERCISE_TYPING,
			4 => ExerciseSelector::EXERCISE_DICTATION,
			5 => ExerciseSelector::EXERCISE_TYPING,
		];
		foreach ($expectedForWord2 as $box => $exercise) {
			$result = $this->selector()->select($pool[1], $box, $pool);
			$this->assertSame($exercise, $result['exercise'], 'word 2 box ' . $box);
			$this->assertSame([], $result['optionIds']);
		}
	}

	public function testBoxThreeToFiveIneligibleSingleWordNeverUsesDictation(): void {
		$ineligible = [
			$this->word(2, 1, 'grey/gray', 'gris'),
			$this->word(2, 1, '(one)', 'une heure'),
			$this->word(2, 1, 'a', 'un'),
			$this->word(2, 1, '42', 'quarante-deux'),
		];
		foreach ($ineligible as $word) {
			// Box 4 with word id 2 has even parity, so eligibility is the only
			// reason dictation is not selected.
			$result = $this->selector()->select($word, 4, [$word]);
			$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $result['exercise'], $word->getSourceText());
			$this->assertSame([], $result['optionIds']);
		}
	}

	public function testPhraseUsesQcmInEveryBox(): void {
		$pool = [
			$this->word(10, 1, 'get up', 'se lever'),
			$this->word(11, 1, 'wake up', 'se réveiller'),
			$this->word(12, 1, 'go to bed', 'aller se coucher'),
			$this->word(13, 1, 'get dressed', "s'habiller"),
		];
		foreach ([null, 1, 2, 3, 4, 5] as $box) {
			$result = $this->selector()->select($pool[0], $box, $pool);
			$this->assertSame(ExerciseSelector::EXERCISE_QCM, $result['exercise'], 'box ' . var_export($box, true));
			$this->assertCount(4, $result['optionIds']);
		}
	}

	public function testDistractorsPreferSameLesson(): void {
		$word = $this->word(1, 1, 'apple', 'pomme');
		$pool = [
			$word,
			$this->word(2, 2, 'cat', 'chat'),
			$this->word(3, 2, 'dog', 'chien'),
			$this->word(4, 1, 'house', 'maison'),
			$this->word(5, 1, 'school', 'école'),
			$this->word(6, 2, 'tree', 'arbre'),
		];

		$result = $this->selector()->select($word, null, $pool);

		$this->assertSame(ExerciseSelector::EXERCISE_QCM, $result['exercise']);
		$this->assertSame([1, 4, 5, 2], $result['optionIds']);
	}

	public function testDistractorsFallBackToOtherLessonsWhenNeeded(): void {
		$word = $this->word(1, 1, 'apple', 'pomme');
		$pool = [
			$word,
			$this->word(2, 1, 'cat', 'chat'),
			$this->word(3, 2, 'dog', 'chien'),
			$this->word(4, 2, 'house', 'maison'),
		];

		$result = $this->selector()->select($word, null, $pool);

		$this->assertSame([1, 2, 3, 4], $result['optionIds']);
	}

	public function testDistractorWithSameTranslationIsSkipped(): void {
		$word = $this->word(1, 1, 'apple', 'pomme');
		$pool = [
			$word,
			$this->word(2, 1, 'cat', 'chat'),
			$this->word(3, 1, 'kitty', 'chat'),
			$this->word(4, 1, 'dog', 'chien'),
			$this->word(5, 1, 'house', 'maison'),
		];

		$result = $this->selector()->select($word, null, $pool);

		$this->assertSame([1, 2, 4, 5], $result['optionIds']);
		$this->assertCount(4, array_unique($result['optionIds']));
	}

	public function testNoDistractorPresentFallsBackToTwoOptionQcm(): void {
		$word = $this->word(1, 1, 'apple', 'pomme');
		$pool = [$word, $this->word(2, 1, 'cat', 'chat')];

		$result = $this->selector()->select($word, null, $pool);

		$this->assertSame(ExerciseSelector::EXERCISE_QCM, $result['exercise']);
		$this->assertSame([1, 2], $result['optionIds']);
	}

	public function testTwoDistractorsStillFallBackToTwoOptions(): void {
		$word = $this->word(1, 1, 'apple', 'pomme');
		$pool = [
			$word,
			$this->word(2, 1, 'cat', 'chat'),
			$this->word(3, 1, 'dog', 'chien'),
		];

		$result = $this->selector()->select($word, null, $pool);

		$this->assertSame([1, 2], $result['optionIds']);
	}

	public function testLoneWordFallsBackToTypingWhenNoQcmCanBeBuilt(): void {
		$word = $this->word(1, 1, 'apple', 'pomme');
		$result = $this->selector()->select($word, null, [$word]);

		$this->assertSame(ExerciseSelector::EXERCISE_TYPING, $result['exercise']);
		$this->assertSame([], $result['optionIds']);
	}

	public function testInjectedShuffleDeterminesOptionOrder(): void {
		$pool = $this->pool();
		$selector = $this->selector(static fn (array $items): array => array_reverse($items));

		$result = $selector->select($pool[0], null, $pool);

		// Same-lesson candidates [2, 3, 4, 5] reversed to [5, 4, 3, 2], the
		// first three are kept: options [1, 5, 4, 3] then reversed.
		$this->assertSame([3, 4, 5, 1], $result['optionIds']);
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
		$this->assertSame($expected, ExerciseSelector::isDictationEligible($source));
	}

	public function testDefaultShuffleStillBuildsValidOptionSet(): void {
		$pool = $this->pool();
		$selector = new ExerciseSelector();

		$result = $selector->select($pool[0], null, $pool);

		$this->assertSame(ExerciseSelector::EXERCISE_QCM, $result['exercise']);
		$this->assertCount(4, $result['optionIds']);
		$this->assertContains(1, $result['optionIds']);
		foreach ($result['optionIds'] as $id) {
			$this->assertContains($id, [1, 2, 3, 4, 5]);
		}
	}
}
