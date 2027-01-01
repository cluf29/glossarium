<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Progress>
 */
class ProgressMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'glossarium_progress', Progress::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function find(int $id): Progress {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	public function findByUserAndWord(string $userId, int $wordId): ?Progress {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('word_id', $qb->createNamedParameter($wordId, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/** @return Progress[] */
	public function findByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * @param int[] $wordIds
	 * @return Progress[]
	 */
	public function findByUserAndWords(string $userId, array $wordIds): array {
		if ($wordIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->in(
				'word_id',
				$qb->createNamedParameter(array_values($wordIds), IQueryBuilder::PARAM_INT_ARRAY)
			));
		return $this->findEntities($qb);
	}

	/**
	 * Removes a learner's progress rows for the given words (failed exam
	 * lesson reset). The review journal is deliberately kept.
	 *
	 * @param int[] $wordIds
	 */
	public function deleteByUserAndWords(string $userId, array $wordIds): int {
		if ($wordIds === []) {
			return 0;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->in(
				'word_id',
				$qb->createNamedParameter(array_values($wordIds), IQueryBuilder::PARAM_INT_ARRAY)
			));
		return $qb->executeStatement();
	}

	/**
	 * Words due on or before the given local date, most overdue first.
	 *
	 * @return Progress[]
	 */
	public function findDueByUser(string $userId, string $today): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->lte('due_date', $qb->createNamedParameter($today)))
			->orderBy('due_date', 'ASC')
			->addOrderBy('word_id', 'ASC');
		return $this->findEntities($qb);
	}
}
