<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Db;

use DateTime;
use OCA\Glossarium\Db\Lesson;
use OCA\Glossarium\Db\Progress;
use OCA\Glossarium\Db\Review;
use OCA\Glossarium\Db\Session;
use OCA\Glossarium\Db\Word;
use PHPUnit\Framework\TestCase;

/**
 * Regression guard for OCP\AppFramework\Db\Entity::setter(): it silently skips
 * markFieldUpdated() when the new value is identical to the current property
 * value. A 0/1 scalar default could therefore omit a NOT NULL column (with no
 * SQL default) from the INSERT. Entity scalar defaults must be null.
 */
class EntityDefaultsTest extends TestCase {
	public function testReviewMarksBoxBeforeZeroAndBoxAfterOneAsUpdated(): void {
		$review = new Review();
		$review->setBoxBefore(0);
		$review->setBoxAfter(1);

		$updated = $review->getUpdatedFields();

		$this->assertArrayHasKey('boxBefore', $updated);
		$this->assertArrayHasKey('boxAfter', $updated);
		$this->assertSame(0, $review->getBoxBefore());
		$this->assertSame(1, $review->getBoxAfter());
	}

	public function testProgressMarksBoxOneAndZeroCountersAsUpdated(): void {
		$progress = new Progress();
		$progress->setBox(1);
		$progress->setCorrectCount(0);
		$progress->setWrongCount(0);

		$updated = $progress->getUpdatedFields();

		$this->assertArrayHasKey('box', $updated);
		$this->assertArrayHasKey('correctCount', $updated);
		$this->assertArrayHasKey('wrongCount', $updated);
		$this->assertSame(1, $progress->getBox());
		$this->assertSame(0, $progress->getCorrectCount());
		$this->assertSame(0, $progress->getWrongCount());
	}

	public function testProgressMarksZeroBoxAndZeroCountersAsUpdated(): void {
		$progress = new Progress();
		$progress->setBox(0);
		$progress->setCorrectCount(0);
		$progress->setWrongCount(0);

		$updated = $progress->getUpdatedFields();

		$this->assertArrayHasKey('box', $updated);
		$this->assertArrayHasKey('correctCount', $updated);
		$this->assertArrayHasKey('wrongCount', $updated);
		$this->assertSame(0, $progress->getBox());
	}

	public function testSessionMarksEmptyQueueAsUpdated(): void {
		$session = new Session();
		$session->setQueue([]);

		$this->assertArrayHasKey('queue', $session->getUpdatedFields());
		$this->assertSame([], $session->getQueue());
	}

	public function testSessionMarksExamFieldsIncludingZeroScoreAndPassedAsUpdated(): void {
		$session = new Session();
		$session->setKind(Session::KIND_EXAM);
		$session->setLessonId(3);
		$session->setScoreTotal(0);
		$session->setScoreCorrect(0);
		$session->setPassed(0);

		$updated = $session->getUpdatedFields();
		$this->assertArrayHasKey('kind', $updated);
		$this->assertArrayHasKey('lessonId', $updated);
		$this->assertArrayHasKey('scoreTotal', $updated);
		$this->assertArrayHasKey('scoreCorrect', $updated);
		$this->assertArrayHasKey('passed', $updated);
		$this->assertSame('exam', $session->getKind());
		$this->assertSame(3, $session->getLessonId());
		$this->assertSame(0, $session->getScoreTotal());
		$this->assertSame(0, $session->getScoreCorrect());
		$this->assertSame(0, $session->getPassed());
	}

	public function testSessionRoundTripFromRowAndSerializationDefaultsToDaily(): void {
		$session = Session::fromRow([
			'id' => 4,
			'user_id' => 'fils',
			'kind' => 'daily',
			'started_at' => '2027-01-15 10:00:00',
			'finished_at' => null,
			'queue' => '[]',
		]);

		$this->assertSame(Session::KIND_DAILY, $session->getKind());
		$this->assertSame([], $session->getUpdatedFields());
		$serialized = $session->jsonSerialize();
		$this->assertSame('daily', $serialized['kind']);
		$this->assertNull($serialized['lessonId']);
		$this->assertNull($serialized['scoreTotal']);
		$this->assertNull($serialized['scoreCorrect']);
		$this->assertNull($serialized['passed']);

		$legacy = Session::fromRow([
			'id' => 5,
			'user_id' => 'fils',
			'started_at' => '2027-01-15 10:00:00',
			'finished_at' => null,
			'queue' => '[]',
		]);
		$this->assertSame('daily', $legacy->jsonSerialize()['kind']);
	}

	public function testLessonAndWordMarkZeroSortOrderAsUpdated(): void {
		$lesson = new Lesson();
		$lesson->setSortOrder(0);
		$word = new Word();
		$word->setSortOrder(0);

		$this->assertArrayHasKey('sortOrder', $lesson->getUpdatedFields());
		$this->assertArrayHasKey('sortOrder', $word->getUpdatedFields());
		$this->assertSame(0, $lesson->getSortOrder());
		$this->assertSame(0, $word->getSortOrder());
	}

	public function testReviewRoundTripFromRowAndSerialization(): void {
		$review = Review::fromRow([
			'id' => 3,
			'user_id' => 'fils',
			'word_id' => 12,
			'session_id' => 4,
			'reviewed_at' => '2027-01-15 10:00:00',
			'result' => 'ok',
			'exercise' => 'qcm',
			'box_before' => 0,
			'box_after' => 1,
		]);

		$this->assertSame(0, $review->getBoxBefore());
		$this->assertSame(1, $review->getBoxAfter());
		$this->assertSame([], $review->getUpdatedFields());
		$this->assertSame(0, $review->jsonSerialize()['boxBefore']);
		$this->assertSame(1, $review->jsonSerialize()['boxAfter']);
	}

	public function testProgressRoundTripFromRowAndSerialization(): void {
		$progress = Progress::fromRow([
			'id' => 2,
			'user_id' => 'fils',
			'word_id' => 7,
			'box' => 1,
			'due_date' => '2027-01-16',
			'last_reviewed_at' => '2027-01-15 10:00:00',
			'correct_count' => 0,
			'wrong_count' => 0,
			'created_at' => '2027-01-15 10:00:00',
		]);

		$this->assertSame(1, $progress->getBox());
		$this->assertSame(0, $progress->getCorrectCount());
		$this->assertSame(0, $progress->getWrongCount());
		$this->assertSame('2027-01-16', $progress->getDueDate());
		$this->assertInstanceOf(DateTime::class, $progress->getCreatedAt());
		$this->assertSame(1, $progress->jsonSerialize()['box']);
	}
}
