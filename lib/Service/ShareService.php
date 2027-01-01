<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use DateTime;
use DateTimeZone;
use OCA\Glossarium\Db\Share;
use OCA\Glossarium\Db\ShareMapper;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\ValidationException;
use OCP\IUserManager;

/**
 * Manages owner-level notebook sharing (whole notebook, read-only for the
 * shared user).
 */
class ShareService {
	public const MAX_USER_ID_LENGTH = 64;
	public const SHARE_ERROR = 'Impossible de partager le carnet avec cet utilisateur';

	public function __construct(
		private readonly ShareMapper $shareMapper,
		private readonly IUserManager $userManager,
	) {
	}

	/**
	 * Shares granted by the caller.
	 *
	 * @return list<array{userId: string, displayName: string, createdAt: ?string}>
	 */
	public function listShares(string $ownerUserId): array {
		$entries = [];
		foreach ($this->shareMapper->findByOwner($ownerUserId) as $share) {
			$entries[] = $this->toEntry($share);
		}
		return $entries;
	}

	/**
	 * Grants read access on the caller's notebook to another Nextcloud user.
	 *
	 * An unknown target and an already existing share are rejected with the
	 * same generic error so the response does not reveal whether an account
	 * exists. The target's display name is not returned either.
	 *
	 * @return array{userId: string, createdAt: ?string}
	 * @throws ValidationException on invalid input, unknown target or duplicate share
	 */
	public function addShare(string $ownerUserId, string $sharedUserId): array {
		$ownerUserId = trim($ownerUserId);
		$sharedUserId = trim($sharedUserId);
		if ($sharedUserId === '') {
			throw new ValidationException('L\'identifiant utilisateur est requis');
		}
		if (mb_strlen($sharedUserId) > self::MAX_USER_ID_LENGTH) {
			throw new ValidationException(sprintf(
				'L\'identifiant utilisateur ne doit pas dépasser %d caractères',
				self::MAX_USER_ID_LENGTH
			));
		}
		if ($sharedUserId === $ownerUserId) {
			throw new ValidationException('Impossible de partager le carnet avec soi-même');
		}
		if (!$this->userManager->userExists($sharedUserId)) {
			throw new ValidationException(self::SHARE_ERROR);
		}

		$existing = $this->shareMapper->findOneByPair($ownerUserId, $sharedUserId);
		if ($existing !== null) {
			throw new ValidationException(self::SHARE_ERROR);
		}

		$share = new Share();
		$share->setOwnerUserId($ownerUserId);
		$share->setSharedUserId($sharedUserId);
		$share->setCreatedAt(new DateTime('now', new DateTimeZone('UTC')));
		$share = $this->shareMapper->insert($share);

		return [
			'userId' => (string)$share->getSharedUserId(),
			'createdAt' => $share->getCreatedAt()?->format(DateTime::ATOM),
		];
	}

	/**
	 * Revokes a share granted by the caller.
	 *
	 * @throws NotFoundException when the share does not exist
	 */
	public function removeShare(string $ownerUserId, string $sharedUserId): void {
		$ownerUserId = trim($ownerUserId);
		$sharedUserId = trim($sharedUserId);
		if ($sharedUserId === '') {
			throw new ValidationException('L\'identifiant utilisateur est requis');
		}
		$deleted = $this->shareMapper->deleteByPair($ownerUserId, $sharedUserId);
		if ($deleted === 0) {
			throw new NotFoundException('Partage introuvable');
		}
	}

	/**
	 * @return array{userId: string, displayName: string, createdAt: ?string}
	 */
	private function toEntry(Share $share): array {
		$userId = (string)$share->getSharedUserId();
		$displayName = $this->userManager->getDisplayName($userId);
		if ($displayName === null || $displayName === '') {
			$displayName = $userId;
		}
		return [
			'userId' => $userId,
			'displayName' => $displayName,
			'createdAt' => $share->getCreatedAt()?->format(DateTime::ATOM),
		];
	}
}
