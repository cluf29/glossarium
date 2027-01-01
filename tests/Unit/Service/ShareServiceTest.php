<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Service;

use DateTime;
use DateTimeZone;
use OCA\Glossarium\Db\Share;
use OCA\Glossarium\Db\ShareMapper;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\ShareService;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ShareServiceTest extends TestCase {
	private ShareMapper&MockObject $shareMapper;
	private IUserManager&MockObject $userManager;
	private ShareService $service;

	protected function setUp(): void {
		$this->shareMapper = $this->createMock(ShareMapper::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->service = new ShareService($this->shareMapper, $this->userManager);
	}

	private function share(int $id, string $owner, string $shared, string $createdAt = '2027-01-01T10:00:00+00:00'): Share {
		$share = new Share();
		$share->setId($id);
		$share->setOwnerUserId($owner);
		$share->setSharedUserId($shared);
		$share->setCreatedAt(new DateTime($createdAt));
		return $share;
	}

	public function testListSharesMapsUserIdDisplayNameAndDate(): void {
		$this->shareMapper->method('findByOwner')->with('papa')->willReturn([
			$this->share(1, 'papa', 'fils'),
			$this->share(2, 'papa', 'ghost'),
		]);
		$this->userManager->method('getDisplayName')->willReturnMap([
			['fils', 'Fils'],
			['ghost', null],
		]);

		$shares = $this->service->listShares('papa');

		$this->assertSame([
			['userId' => 'fils', 'displayName' => 'Fils', 'createdAt' => '2027-01-01T10:00:00+00:00'],
			['userId' => 'ghost', 'displayName' => 'ghost', 'createdAt' => '2027-01-01T10:00:00+00:00'],
		], $shares);
	}

	public function testAddShareRejectsEmptyUserId(): void {
		$this->shareMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->addShare('papa', '   ');
	}

	public function testAddShareRejectsOverlongUserId(): void {
		$this->shareMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->addShare('papa', str_repeat('a', ShareService::MAX_USER_ID_LENGTH + 1));
	}

	public function testAddShareRejectsSelfShare(): void {
		$this->userManager->expects($this->never())->method('userExists');
		$this->shareMapper->expects($this->never())->method('insert');

		try {
			$this->service->addShare('papa', 'papa');
			$this->fail('Self-share should be rejected');
		} catch (ValidationException $e) {
			$this->assertStringContainsString('soi-même', $e->getMessage());
		}
	}

	public function testAddShareRejectsUnknownUser(): void {
		$this->userManager->method('userExists')->with('nobody')->willReturn(false);
		$this->userManager->expects($this->never())->method('getDisplayName');
		$this->shareMapper->expects($this->never())->method('findOneByPair');
		$this->shareMapper->expects($this->never())->method('insert');

		try {
			$this->service->addShare('papa', 'nobody');
			$this->fail('Unknown user should be rejected');
		} catch (ValidationException $e) {
			$this->assertSame(ShareService::SHARE_ERROR, $e->getMessage());
			$this->assertStringNotContainsString('introuvable', $e->getMessage());
		}
	}

	public function testAddShareRejectsExistingShareWithSameErrorAsUnknownUser(): void {
		$existing = $this->share(5, 'papa', 'fils');
		$this->userManager->method('userExists')->with('fils')->willReturn(true);
		$this->shareMapper->method('findOneByPair')->with('papa', 'fils')->willReturn($existing);
		$this->userManager->expects($this->never())->method('getDisplayName');
		$this->shareMapper->expects($this->never())->method('insert');

		try {
			$this->service->addShare('papa', '  fils  ');
			$this->fail('Existing share should be rejected');
		} catch (ValidationException $e) {
			$this->assertSame(ShareService::SHARE_ERROR, $e->getMessage());
		}
	}

	public function testAddShareTrimsAndInserts(): void {
		$this->userManager->method('userExists')->with('fils')->willReturn(true);
		$this->shareMapper->method('findOneByPair')->with('papa', 'fils')->willReturn(null);
		$this->userManager->expects($this->never())->method('getDisplayName');
		$inserted = null;
		$this->shareMapper->expects($this->once())->method('insert')->willReturnCallback(
			function (Share $share) use (&$inserted): Share {
				$inserted = $share;
				$share->setId(9);
				return $share;
			}
		);

		$before = new DateTime('now', new DateTimeZone('UTC'));
		$entry = $this->service->addShare('papa', '  fils  ');

		$this->assertSame(['userId', 'createdAt'], array_keys($entry));
		$this->assertSame('fils', $entry['userId']);
		$this->assertNotNull($entry['createdAt']);
		$this->assertArrayNotHasKey('displayName', $entry);
		$this->assertInstanceOf(Share::class, $inserted);
		$this->assertSame('papa', $inserted->getOwnerUserId());
		$this->assertSame('fils', $inserted->getSharedUserId());
		$this->assertInstanceOf(DateTime::class, $inserted->getCreatedAt());
		$this->assertGreaterThanOrEqual($before->getTimestamp(), $inserted->getCreatedAt()->getTimestamp());
	}

	public function testRemoveShareRejectsEmptyUserId(): void {
		$this->expectException(ValidationException::class);
		$this->service->removeShare('papa', '  ');
	}

	public function testRemoveShareThrowsWhenNothingDeleted(): void {
		$this->shareMapper->method('deleteByPair')->with('papa', 'fils')->willReturn(0);

		$this->expectException(NotFoundException::class);
		$this->service->removeShare('papa', 'fils');
	}

	public function testRemoveShareDeletesRow(): void {
		$this->shareMapper->expects($this->once())->method('deleteByPair')
			->with('papa', 'fils')->willReturn(1);

		$this->service->removeShare('papa', 'fils');
		$this->addToAssertionCount(1);
	}
}
