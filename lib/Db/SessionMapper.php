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
 * @template-extends QBMapper<Session>
 */
class SessionMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'glossarium_session', Session::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function find(int $id): Session {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * The user's current unfinished daily session, if any (most recent first).
	 * Exam sessions are deliberately excluded so they never interfere with the
	 * daily quiz flow of older clients.
	 */
	public function findOpenByUser(string $userId): ?Session {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter(Session::KIND_DAILY)))
			->andWhere($qb->expr()->isNull('finished_at'))
			->orderBy('started_at', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults(1);
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * The user's unfinished exam for a given lesson, if any.
	 */
	public function findOpenExamByUserAndLesson(string $userId, int $lessonId): ?Session {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter(Session::KIND_EXAM)))
			->andWhere($qb->expr()->eq('lesson_id', $qb->createNamedParameter($lessonId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('finished_at'))
			->orderBy('started_at', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults(1);
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * All sessions of a user with the given kind (most recent first).
	 *
	 * @return Session[]
	 */
	public function findByUserAndKind(string $userId, string $kind): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter($kind)))
			->orderBy('started_at', 'DESC')
			->addOrderBy('id', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * Finished exam sessions of a user, oldest first (chronological history).
	 *
	 * @return Session[]
	 */
	public function findFinishedExamsByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter(Session::KIND_EXAM)))
			->andWhere($qb->expr()->isNotNull('finished_at'))
			->orderBy('finished_at', 'ASC')
			->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * All finished sessions of a user (daily and exam), oldest first.
	 * Feeds derived gamification (streak, XP bonuses, lesson validation).
	 *
	 * @return Session[]
	 */
	public function findFinishedByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->isNotNull('finished_at'))
			->orderBy('finished_at', 'ASC')
			->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}
}
