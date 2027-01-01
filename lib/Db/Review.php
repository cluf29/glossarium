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
 * Append-only review journal entry.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getWordId()
 * @method void setWordId(int $wordId)
 * @method ?int getSessionId()
 * @method void setSessionId(?int $sessionId)
 * @method DateTime getReviewedAt()
 * @method void setReviewedAt(DateTime $reviewedAt)
 * @method string getResult()
 * @method void setResult(string $result)
 * @method string getExercise()
 * @method void setExercise(string $exercise)
 * @method int getBoxBefore()
 * @method void setBoxBefore(int $boxBefore)
 * @method int getBoxAfter()
 * @method void setBoxAfter(int $boxAfter)
 */
class Review extends Entity implements JsonSerializable {
	protected ?string $userId = null;
	protected ?int $wordId = null;
	protected ?int $sessionId = null;
	protected ?DateTime $reviewedAt = null;
	protected ?string $result = null;
	protected ?string $exercise = null;
	// Nullable on purpose: Entity::setter() skips markFieldUpdated() when the
	// new value equals the current one, so a 0 default would omit box_before
	// from the INSERT for the first answer (box_before = 0, never seen).
	protected ?int $boxBefore = null;
	protected ?int $boxAfter = null;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('wordId', Types::INTEGER);
		$this->addType('sessionId', Types::INTEGER);
		$this->addType('reviewedAt', Types::DATETIME);
		$this->addType('result', Types::STRING);
		$this->addType('exercise', Types::STRING);
		$this->addType('boxBefore', Types::INTEGER);
		$this->addType('boxAfter', Types::INTEGER);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'userId' => $this->getUserId(),
			'wordId' => $this->getWordId(),
			'sessionId' => $this->getSessionId(),
			'reviewedAt' => $this->getReviewedAt()?->format(DateTime::ATOM),
			'result' => $this->getResult(),
			'exercise' => $this->getExercise(),
			'boxBefore' => $this->getBoxBefore() ?? 0,
			'boxAfter' => $this->getBoxAfter() ?? 0,
		];
	}
}
