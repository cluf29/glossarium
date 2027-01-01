<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Share>
 */
class ShareMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'glossarium_share', Share::class);
	}

	/** @return Share[] shares granted by the owner. */
	public function findByOwner(string $ownerUserId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('owner_user_id', $qb->createNamedParameter($ownerUserId)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/** @return Share[] shares received by the user. */
	public function findBySharedUser(string $sharedUserId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('shared_user_id', $qb->createNamedParameter($sharedUserId)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function findOneByPair(string $ownerUserId, string $sharedUserId): ?Share {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('owner_user_id', $qb->createNamedParameter($ownerUserId)))
			->andWhere($qb->expr()->eq('shared_user_id', $qb->createNamedParameter($sharedUserId)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function deleteByPair(string $ownerUserId, string $sharedUserId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('owner_user_id', $qb->createNamedParameter($ownerUserId)))
			->andWhere($qb->expr()->eq('shared_user_id', $qb->createNamedParameter($sharedUserId)));
		return $qb->executeStatement();
	}
}
