<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Db;

use DateTime;
use JsonSerializable;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Per-learner mastery state for a word (Leitner box and next due date).
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getWordId()
 * @method void setWordId(int $wordId)
 * @method int getBox()
 * @method void setBox(int $box)
 * @method string getDueDate()
 * @method void setDueDate(string $dueDate)
 * @method ?DateTime getLastReviewedAt()
 * @method void setLastReviewedAt(?DateTime $lastReviewedAt)
 * @method int getCorrectCount()
 * @method void setCorrectCount(int $correctCount)
 * @method int getWrongCount()
 * @method void setWrongCount(int $wrongCount)
 * @method DateTime getCreatedAt()
 * @method void setCreatedAt(DateTime $createdAt)
 */
class Progress extends Entity implements JsonSerializable {
	protected ?string $userId = null;
	protected ?int $wordId = null;
	// Nullable defaults avoid Entity::setter() skipping the field from INSERT
	// when the first value happens to be 1 or 0 (counters, box).
	protected ?int $box = null;
	protected ?string $dueDate = null;
	protected ?DateTime $lastReviewedAt = null;
	protected ?int $correctCount = null;
	protected ?int $wrongCount = null;
	protected ?DateTime $createdAt = null;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('wordId', Types::INTEGER);
		$this->addType('box', Types::INTEGER);
		// Dates are stored and compared as ISO YYYY-MM-DD strings to avoid any
		// timezone conversion drift on a DATE column.
		$this->addType('dueDate', Types::STRING);
		$this->addType('lastReviewedAt', Types::DATETIME);
		$this->addType('correctCount', Types::INTEGER);
		$this->addType('wrongCount', Types::INTEGER);
		$this->addType('createdAt', Types::DATETIME);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'userId' => $this->getUserId(),
			'wordId' => $this->getWordId(),
			'box' => $this->getBox() ?? 0,
			'dueDate' => $this->getDueDate(),
			'lastReviewedAt' => $this->getLastReviewedAt()?->format(DateTime::ATOM),
			'correctCount' => $this->getCorrectCount() ?? 0,
			'wrongCount' => $this->getWrongCount() ?? 0,
			'createdAt' => $this->getCreatedAt()?->format(DateTime::ATOM),
		];
	}
}
