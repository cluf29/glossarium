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
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method ?string getDescription()
 * @method void setDescription(?string $description)
 * @method string getSourceLang()
 * @method void setSourceLang(string $sourceLang)
 * @method string getTargetLang()
 * @method void setTargetLang(string $targetLang)
 * @method int getSortOrder()
 * @method void setSortOrder(int $sortOrder)
 * @method DateTime getCreatedAt()
 * @method void setCreatedAt(DateTime $createdAt)
 * @method DateTime getUpdatedAt()
 * @method void setUpdatedAt(DateTime $updatedAt)
 */
class Lesson extends Entity implements JsonSerializable {
	protected ?string $ownerUserId = null;
	protected ?string $title = null;
	protected ?string $description = null;
	protected ?string $sourceLang = null;
	protected ?string $targetLang = null;
	protected ?int $sortOrder = null;
	protected ?DateTime $createdAt = null;
	protected ?DateTime $updatedAt = null;

	public function __construct() {
		$this->addType('ownerUserId', Types::STRING);
		$this->addType('title', Types::STRING);
		$this->addType('description', Types::STRING);
		$this->addType('sourceLang', Types::STRING);
		$this->addType('targetLang', Types::STRING);
		$this->addType('sortOrder', Types::INTEGER);
		$this->addType('createdAt', Types::DATETIME);
		$this->addType('updatedAt', Types::DATETIME);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'ownerUserId' => $this->getOwnerUserId(),
			'title' => $this->getTitle(),
			'description' => $this->getDescription(),
			'sourceLang' => $this->getSourceLang(),
			'targetLang' => $this->getTargetLang(),
			'sortOrder' => $this->getSortOrder() ?? 0,
			'createdAt' => $this->getCreatedAt()?->format(DateTime::ATOM),
			'updatedAt' => $this->getUpdatedAt()?->format(DateTime::ATOM),
		];
	}
}
