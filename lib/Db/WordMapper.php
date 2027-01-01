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
 * @template-extends QBMapper<Word>
 */
class WordMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'glossarium_word', Word::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function find(int $id): Word {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/** @return Word[] */
	public function findByLesson(int $lessonId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('lesson_id', $qb->createNamedParameter($lessonId, IQueryBuilder::PARAM_INT)))
			->orderBy('sort_order', 'ASC')
			->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/** @return list<int> */
	public function findIdsByLesson(int $lessonId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->tableName)
			->where($qb->expr()->eq('lesson_id', $qb->createNamedParameter($lessonId, IQueryBuilder::PARAM_INT)))
			->orderBy('sort_order', 'ASC')
			->addOrderBy('id', 'ASC');
		$result = $qb->executeQuery();
		$ids = [];
		foreach ($result->fetchAllAssociative() as $row) {
			$ids[] = (int)$row['id'];
		}
		return $ids;
	}

	/**
	 * Counts words per lesson for the given lesson ids.
	 *
	 * @param int[] $lessonIds
	 * @return array<int, int> lesson id => word count
	 */
	public function countByLessonIds(array $lessonIds): array {
		if ($lessonIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('lesson_id')
			->selectAlias($qb->func()->count('id'), 'word_count')
			->from($this->tableName)
			->where($qb->expr()->in(
				'lesson_id',
				$qb->createNamedParameter(array_values($lessonIds), IQueryBuilder::PARAM_INT_ARRAY)
			))
			->groupBy('lesson_id');
		$result = $qb->executeQuery();
		$counts = [];
		foreach ($result->fetchAllAssociative() as $row) {
			$counts[(int)$row['lesson_id']] = (int)$row['word_count'];
		}
		return $counts;
	}

	/** Next sort_order value (append at the end of the lesson). */
	public function nextSortOrder(int $lessonId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->max('sort_order'), 'max_order')
			->from($this->tableName)
			->where($qb->expr()->eq('lesson_id', $qb->createNamedParameter($lessonId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$row = $result->fetchAssociative();
		if ($row === false || $row['max_order'] === null) {
			return 0;
		}
		return (int)$row['max_order'] + 1;
	}

	public function deleteByLesson(int $lessonId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('lesson_id', $qb->createNamedParameter($lessonId, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	/**
	 * Removes the per-learner progress rows attached to deleted words. The
	 * review journal is append-only and deliberately kept.
	 *
	 * @param int[] $wordIds
	 */
	public function deleteProgressByWordIds(array $wordIds): void {
		if ($wordIds === []) {
			return;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->delete('glossarium_progress')
			->where($qb->expr()->in(
				'word_id',
				$qb->createNamedParameter(array_values($wordIds), IQueryBuilder::PARAM_INT_ARRAY)
			));
		$qb->executeStatement();
	}
}
