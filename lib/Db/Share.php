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
 * @method string getOwnerUserId()
 * @method void setOwnerUserId(string $ownerUserId)
 * @method string getSharedUserId()
 * @method void setSharedUserId(string $sharedUserId)
 * @method DateTime getCreatedAt()
 * @method void setCreatedAt(DateTime $createdAt)
 */
class Share extends Entity implements JsonSerializable {
	protected ?string $ownerUserId = null;
	protected ?string $sharedUserId = null;
	protected ?DateTime $createdAt = null;

	public function __construct() {
		$this->addType('ownerUserId', Types::STRING);
		$this->addType('sharedUserId', Types::STRING);
		$this->addType('createdAt', Types::DATETIME);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'ownerUserId' => $this->getOwnerUserId(),
			'sharedUserId' => $this->getSharedUserId(),
			'createdAt' => $this->getCreatedAt()?->format(DateTime::ATOM),
		];
	}
}
