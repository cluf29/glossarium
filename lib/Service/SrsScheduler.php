<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Leitner spaced-repetition scheduler: 5 fixed boxes, fixed intervals.
 *
 * This is deliberately KISS (no ease factor, no SM-2, no FSRS): the rhythm
 * must be explainable to the parent and testable with a handful of assertions.
 *
 * Boxes and intervals (days before next recall):
 *   1: 1 day  (recognition)
 *   2: 3 days (recognition)
 *   3: 7 days (production)
 *   4: 16 days (production)
 *   5: 35 days (mastered, cycles forever)
 */
class SrsScheduler {
	public const BOX_COUNT = 5;
	public const INTERVALS = [1 => 1, 2 => 3, 3 => 7, 4 => 16, 5 => 35];

	/**
	 * Today's date in the server's local timezone (Europe/Zurich on
	 * nextcloud_home). The day flips at local midnight; no per-user timezone.
	 */
	public function today(): string {
		return (new DateTimeImmutable('now'))->format('Y-m-d');
	}

	/**
	 * Local date (YYYY-MM-DD) of a stored UTC moment, in the same timezone
	 * used by today().
	 */
	public function localDate(DateTimeInterface $moment): string {
		$instant = DateTimeImmutable::createFromInterface($moment);
		return $instant->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d');
	}

	public function intervalForBox(int $box): int {
		if (!isset(self::INTERVALS[$box])) {
			throw new InvalidArgumentException(sprintf('Boîte inconnue : %d', $box));
		}
		return self::INTERVALS[$box];
	}

	public function nextDueDate(string $today, int $box): string {
		return $this->addDays($today, $this->intervalForBox($box));
	}

	public function addDays(string $date, int $days): string {
		$base = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
		if ($base === false || $base->format('Y-m-d') !== $date) {
			throw new InvalidArgumentException(sprintf('Date invalide : %s', $date));
		}
		return $base->modify(sprintf('+%d days', $days))->format('Y-m-d');
	}

	/**
	 * A word is due when its next review date is today or in the past.
	 */
	public function isDue(?string $dueDate, string $today): bool {
		return $dueDate !== null && $dueDate !== '' && $dueDate <= $today;
	}

	/**
	 * Compute the box transition and next due date for an answer.
	 *
	 * @param ?int $currentBox null when the word was never seen (no progress row)
	 * @param bool $correct whether the answer was correct
	 * @param string $today local date YYYY-MM-DD
	 * @return array{box: int, dueDate: string, boxBefore: int}
	 */
	public function schedule(?int $currentBox, bool $correct, string $today): array {
		if ($currentBox === null || $currentBox < 1) {
			// Never seen: correct or wrong, the word enters box 1, due tomorrow.
			return [
				'box' => 1,
				'dueDate' => $this->nextDueDate($today, 1),
				'boxBefore' => 0,
			];
		}

		$boxBefore = min(self::BOX_COUNT, $currentBox);
		if (!$correct) {
			$boxAfter = 1;
		} elseif ($boxBefore >= self::BOX_COUNT) {
			$boxAfter = self::BOX_COUNT;
		} else {
			$boxAfter = $boxBefore + 1;
		}

		return [
			'box' => $boxAfter,
			'dueDate' => $this->nextDueDate($today, $boxAfter),
			'boxBefore' => $boxBefore,
		];
	}
}
