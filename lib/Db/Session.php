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
 * `kind` is `daily` (default, historical sessions) or `exam`; exam sessions
 * additionally carry `lesson_id` and, once finished, `score_total`,
 * `score_correct` and `passed` (0/1).
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method ?string getKind()
 * @method void setKind(?string $kind)
 * @method ?int getLessonId()
 * @method void setLessonId(?int $lessonId)
 * @method DateTime getStartedAt()
 * @method void setStartedAt(DateTime $startedAt)
 * @method ?DateTime getFinishedAt()
 * @method void setFinishedAt(?DateTime $finishedAt)
 * @method array getQueue()
 * @method void setQueue(array $queue)
 * @method ?int getScoreTotal()
 * @method void setScoreTotal(?int $scoreTotal)
 * @method ?int getScoreCorrect()
 * @method void setScoreCorrect(?int $scoreCorrect)
 * @method ?int getPassed()
 * @method void setPassed(?int $passed)
 */
class Session extends Entity implements JsonSerializable {
	public const KIND_DAILY = 'daily';
	public const KIND_EXAM = 'exam';

	protected ?string $userId = null;
	protected ?string $kind = null;
	protected ?int $lessonId = null;
	protected ?DateTime $startedAt = null;
	protected ?DateTime $finishedAt = null;
	// Nullable so setting an empty queue still marks the JSON column as updated.
	protected ?array $queue = null;
	// Nullable defaults avoid Entity::setter() skipping 0 values from INSERT.
	protected ?int $scoreTotal = null;
	protected ?int $scoreCorrect = null;
	protected ?int $passed = null;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('kind', Types::STRING);
		$this->addType('lessonId', Types::INTEGER);
		$this->addType('startedAt', Types::DATETIME);
		$this->addType('finishedAt', Types::DATETIME);
		$this->addType('queue', Types::JSON);
		$this->addType('scoreTotal', Types::INTEGER);
		$this->addType('scoreCorrect', Types::INTEGER);
		$this->addType('passed', Types::INTEGER);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'userId' => $this->getUserId(),
			'kind' => $this->getKind() ?? self::KIND_DAILY,
			'lessonId' => $this->getLessonId(),
			'startedAt' => $this->getStartedAt()?->format(DateTime::ATOM),
			'finishedAt' => $this->getFinishedAt()?->format(DateTime::ATOM),
			'queue' => $this->getQueue() ?? [],
			'scoreTotal' => $this->getScoreTotal(),
			'scoreCorrect' => $this->getScoreCorrect(),
			'passed' => $this->getPassed(),
		];
	}
}
