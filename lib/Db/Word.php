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
 * @method int getLessonId()
 * @method void setLessonId(int $lessonId)
 * @method string getSourceText()
 * @method void setSourceText(string $sourceText)
 * @method string getTargetText()
 * @method void setTargetText(string $targetText)
 * @method ?string getExampleSource()
 * @method void setExampleSource(?string $exampleSource)
 * @method ?string getExampleTarget()
 * @method void setExampleTarget(?string $exampleTarget)
 * @method int getSortOrder()
 * @method void setSortOrder(int $sortOrder)
 * @method DateTime getCreatedAt()
 * @method void setCreatedAt(DateTime $createdAt)
 */
class Word extends Entity implements JsonSerializable {
	protected ?int $lessonId = null;
	protected ?string $sourceText = null;
	protected ?string $targetText = null;
	protected ?string $exampleSource = null;
	protected ?string $exampleTarget = null;
	protected ?int $sortOrder = null;
	protected ?DateTime $createdAt = null;

	public function __construct() {
		$this->addType('lessonId', Types::INTEGER);
		$this->addType('sourceText', Types::STRING);
		$this->addType('targetText', Types::STRING);
		$this->addType('exampleSource', Types::STRING);
		$this->addType('exampleTarget', Types::STRING);
		$this->addType('sortOrder', Types::INTEGER);
		$this->addType('createdAt', Types::DATETIME);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'lessonId' => $this->getLessonId(),
			'sourceText' => $this->getSourceText(),
			'targetText' => $this->getTargetText(),
			'exampleSource' => $this->getExampleSource(),
			'exampleTarget' => $this->getExampleTarget(),
			'sortOrder' => $this->getSortOrder() ?? 0,
			'createdAt' => $this->getCreatedAt()?->format(DateTime::ATOM),
		];
	}
}
