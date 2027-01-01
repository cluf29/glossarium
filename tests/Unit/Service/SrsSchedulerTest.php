<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Glossarium\Service\SrsScheduler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SrsSchedulerTest extends TestCase {
	private SrsScheduler $scheduler;

	protected function setUp(): void {
		$this->scheduler = new SrsScheduler();
	}

	public function testFixedIntervals(): void {
		$this->assertSame(5, SrsScheduler::BOX_COUNT);
		$this->assertSame([1 => 1, 2 => 3, 3 => 7, 4 => 16, 5 => 35], SrsScheduler::INTERVALS);
		foreach ([1 => 1, 2 => 3, 3 => 7, 4 => 16, 5 => 35] as $box => $days) {
			$this->assertSame($days, $this->scheduler->intervalForBox($box));
		}
	}

	public function testUnknownBoxIntervalThrows(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->scheduler->intervalForBox(6);
	}

	public function testTodayIsLocalIsoDate(): void {
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $this->scheduler->today());
	}

	public function testNextDueDateAddsCalendarDays(): void {
		$this->assertSame('2027-01-16', $this->scheduler->nextDueDate('2027-01-15', 1));
		$this->assertSame('2027-01-18', $this->scheduler->nextDueDate('2027-01-15', 2));
		$this->assertSame('2027-01-22', $this->scheduler->nextDueDate('2027-01-15', 3));
		$this->assertSame('2027-01-31', $this->scheduler->nextDueDate('2027-01-15', 4));
		$this->assertSame('2027-02-19', $this->scheduler->nextDueDate('2027-01-15', 5));
	}

	public function testNextDueDateAcrossYearBoundary(): void {
		$this->assertSame('2028-01-01', $this->scheduler->nextDueDate('2027-12-31', 1));
	}

	public function testAddDaysRejectsInvalidDate(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->scheduler->addDays('2027-02-30', 1);
	}

	/**
	 * @return iterable<string, array{0: ?string, 1: bool}>
	 */
	public static function dueDateCases(): iterable {
		yield 'yesterday is due' => ['2027-01-14', true];
		yield 'today is due' => ['2027-01-15', true];
		yield 'tomorrow is not due' => ['2027-01-16', false];
		yield 'far past is due' => ['2026-12-01', true];
		yield 'null is not due' => [null, false];
		yield 'empty is not due' => ['', false];
	}

	#[DataProvider('dueDateCases')]
	public function testIsDueComparesToToday(?string $dueDate, bool $expected): void {
		$this->assertSame($expected, $this->scheduler->isDue($dueDate, '2027-01-15'));
	}

	/**
	 * @return iterable<string, array{0: bool}>
	 */
	public static function neverSeenResults(): iterable {
		yield 'correct' => [true];
		yield 'wrong' => [false];
	}

	#[DataProvider('neverSeenResults')]
	public function testNeverSeenEntersBoxOneDueTomorrow(bool $correct): void {
		$result = $this->scheduler->schedule(null, $correct, '2027-01-15');

		$this->assertSame([
			'box' => 1,
			'dueDate' => '2027-01-16',
			'boxBefore' => 0,
		], $result);
	}

	/**
	 * @return iterable<string, array{0: int, 1: int, 2: string, 3: int}>
	 */
	public static function correctTransitions(): iterable {
		yield 'box 1 -> 2, +3d' => [1, 2, '2027-01-18', 1];
		yield 'box 2 -> 3, +7d' => [2, 3, '2027-01-22', 2];
		yield 'box 3 -> 4, +16d' => [3, 4, '2027-01-31', 3];
		yield 'box 4 -> 5, +35d' => [4, 5, '2027-02-19', 4];
		yield 'box 5 stays 5, +35d' => [5, 5, '2027-02-19', 5];
	}

	#[DataProvider('correctTransitions')]
	public function testCorrectAnswerTransitions(int $from, int $to, string $dueDate, int $boxBefore): void {
		$result = $this->scheduler->schedule($from, true, '2027-01-15');

		$this->assertSame([
			'box' => $to,
			'dueDate' => $dueDate,
			'boxBefore' => $boxBefore,
		], $result);
	}

	/**
	 * @return iterable<string, array{0: int}>
	 */
	public static function wrongBoxes(): iterable {
		foreach ([1, 2, 3, 4, 5] as $box) {
			yield 'from box ' . $box => [$box];
		}
	}

	#[DataProvider('wrongBoxes')]
	public function testWrongAnswerResetsToBoxOneDueTomorrow(int $from): void {
		$result = $this->scheduler->schedule($from, false, '2027-01-15');

		$this->assertSame([
			'box' => 1,
			'dueDate' => '2027-01-16',
			'boxBefore' => $from,
		], $result);
	}
}
