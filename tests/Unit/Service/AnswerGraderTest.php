<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Service;

use OCA\Glossarium\Service\AnswerGrader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AnswerGraderTest extends TestCase {
	private AnswerGrader $grader;

	protected function setUp(): void {
		$this->grader = new AnswerGrader();
	}

	public function testNormalizeIgnoresCaseAccentsSpacesAndFinalPunctuation(): void {
		$this->assertSame('ecole', $this->grader->normalize('  ÉCOLE  '));
		$this->assertSame('une ecole', $this->grader->normalize("Une   école !"));
		$this->assertSame('deja vu', $this->grader->normalize('Déjà   vu...'));
		$this->assertSame('est-ce que', $this->grader->normalize('Est-ce que ?'));
		$this->assertSame("o'clock", $this->grader->normalize('  O’Clock.  '));
		$this->assertSame('oeuf', $this->grader->normalize('Œuf'));
	}

	public function testNormalizeStripsAllTrailingPunctuation(): void {
		$this->assertSame('hello', $this->grader->normalize('hello?!'));
		$this->assertSame('hello', $this->grader->normalize('hello…'));
	}

	public function testNormalizeConvertsTypographicDashesToHyphen(): void {
		$this->assertSame('t-shirt', $this->grader->normalize('T–shirt'));
		$this->assertSame('t-shirt', $this->grader->normalize('T—shirt'));
		$this->assertSame('t-shirt', $this->grader->normalize('T−shirt'));
		$this->assertSame('ice-cream', $this->grader->normalize('ice–cream'));
		// Regular hyphen is untouched.
		$this->assertSame('t-shirt', $this->grader->normalize('T-shirt'));
	}

	public function testNormalizeKeepsApostropheMeaningful(): void {
		$this->assertNotSame($this->grader->normalize("don't"), $this->grader->normalize('dont'));
		$this->assertTrue($this->grader->gradeTyping("DON'T", "don't"));
		$this->assertFalse($this->grader->gradeTyping('dont', "don't"));
	}

	public function testDictationUsesTheSameTypingCorrection(): void {
		$this->assertTrue($this->grader->gradeTyping('T–shirt', 'T-shirt'));
		$this->assertTrue($this->grader->gradeTyping('  t-shirt! ', 'T-shirt'));
		$this->assertTrue($this->grader->gradeTyping('CHAIR', 'chair'));
		$this->assertFalse($this->grader->gradeTyping('chare', 'chair'));
	}

	public function testAcceptedAnswersSplitsSlashSemicolonComma(): void {
		$this->assertSame(
			['mum', 'mother', 'ma'],
			$this->grader->acceptedAnswers('mum/mother; ma'),
		);
		$this->assertSame(
			['big', 'large', 'huge'],
			$this->grader->acceptedAnswers('big, large / huge'),
		);
	}

	public function testAcceptedAnswersMakesParenthesesOptional(): void {
		$accepted = $this->grader->acceptedAnswers("(one) o'clock");
		$this->assertContains("o'clock", $accepted);
		$this->assertContains("one o'clock", $accepted);
		$this->assertCount(2, $accepted);

		$multi = $this->grader->acceptedAnswers('(the) big (red) cat');
		$this->assertContains('big cat', $multi);
		$this->assertContains('the big cat', $multi);
		$this->assertContains('big red cat', $multi);
		$this->assertContains('the big red cat', $multi);
	}

	public function testAcceptedAnswersDoesNotExplodeOnManyParentheses(): void {
		$source = str_repeat('(a)', 30) . ' test';
		$accepted = $this->grader->acceptedAnswers($source);

		// Beyond the caps the segment is kept literally: one variant, no 2^30 blowup.
		$this->assertCount(1, $accepted);
		$this->assertSame($this->grader->normalize($source), $accepted[0]);
		$this->assertTrue($this->grader->gradeTyping($source, $source));
	}

	public function testAcceptedAnswersStopsExpandingAtVariantCap(): void {
		$six = '(a) (b) (c) (d) (e) (f)';
		$sixVariants = $this->grader->acceptedAnswers($six);
		// 2^6 combinations minus the empty one.
		$this->assertCount(63, $sixVariants);
		$this->assertContains('a b c d e f', $sixVariants);
		$this->assertContains('f', $sixVariants);

		$seven = '(a) (b) (c) (d) (e) (f) (g)';
		$sevenVariants = $this->grader->acceptedAnswers($seven);
		$this->assertCount(1, $sevenVariants);
		$this->assertSame($this->grader->normalize($seven), $sevenVariants[0]);
	}

	public function testAcceptedAnswersNormalisesAlternativesAndDeduplicates(): void {
		$this->assertSame(
			['ecole', 'school'],
			$this->grader->acceptedAnswers('École;school;école.'),
		);
	}

	public function testGradeTypingAcceptsExpectedVariants(): void {
		$this->assertTrue($this->grader->gradeTyping('o’clock', "(one) o'clock"));
		$this->assertTrue($this->grader->gradeTyping('one o\'clock!', "(one) o'clock"));
		$this->assertTrue($this->grader->gradeTyping('  ECOLE  ', 'école'));
		$this->assertTrue($this->grader->gradeTyping('mother', 'mum/mother'));
		$this->assertTrue($this->grader->gradeTyping('large', 'big, large'));
	}

	public function testGradeTypingRejectsWrongAndEmptyAnswers(): void {
		$this->assertFalse($this->grader->gradeTyping('house', 'mum/mother'));
		$this->assertFalse($this->grader->gradeTyping('', 'apple'));
		$this->assertFalse($this->grader->gradeTyping('   ', 'apple'));
		$this->assertFalse($this->grader->gradeTyping('o\'clock!', 'apple'));
	}

	public function testGradeTypingHandlesEmptySourceText(): void {
		$this->assertSame([], $this->grader->acceptedAnswers(''));
		$this->assertFalse($this->grader->gradeTyping('anything', ''));
	}

	/**
	 * @return iterable<string, array{0: mixed, 1: int, 2: bool}>
	 */
	public static function qcmCases(): iterable {
		yield 'correct int' => [12, 12, true];
		yield 'correct numeric string' => ['12', 12, true];
		yield 'correct padded string' => [' 12 ', 12, true];
		yield 'wrong id' => [13, 12, false];
		yield 'wrong numeric string' => ['13', 12, false];
		yield 'non numeric string' => ['apple', 12, false];
		yield 'null' => [null, 12, false];
		yield 'bool' => [true, 12, false];
		yield 'float' => [12.0, 12, false];
		yield 'array' => [[12], 12, false];
	}

	#[DataProvider('qcmCases')]
	public function testGradeQcmComparesOptionId(mixed $answer, int $correctId, bool $expected): void {
		$this->assertSame($expected, $this->grader->gradeQcm($answer, $correctId));
	}
}
