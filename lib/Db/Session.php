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
 * A quiz session. The remaining queue lives server-side as JSON:
 * `[{word_id, exercise, option_ids?, is_retry}]`.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method DateTime getStartedAt()
 * @method void setStartedAt(DateTime $startedAt)
 * @method ?DateTime getFinishedAt()
 * @method void setFinishedAt(?DateTime $finishedAt)
 * @method array getQueue()
 * @method void setQueue(array $queue)
 */
class Session extends Entity implements JsonSerializable {
	protected ?string $userId = null;
	protected ?DateTime $startedAt = null;
	protected ?DateTime $finishedAt = null;
	// Nullable so setting an empty queue still marks the JSON column as updated.
	protected ?array $queue = null;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('startedAt', Types::DATETIME);
		$this->addType('finishedAt', Types::DATETIME);
		$this->addType('queue', Types::JSON);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'userId' => $this->getUserId(),
			'startedAt' => $this->getStartedAt()?->format(DateTime::ATOM),
			'finishedAt' => $this->getFinishedAt()?->format(DateTime::ATOM),
			'queue' => $this->getQueue() ?? [],
		];
	}
}
