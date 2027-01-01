<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Controller;

use OCA\Glossarium\Controller\ShareController;
use OCA\Glossarium\Db\ShareMapper;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\ShareService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ShareControllerTest extends TestCase {
	private ShareService&MockObject $service;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->service = $this->createMock(ShareService::class);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'papa'): ShareController {
		return new ShareController($this->request, $userId, $this->service);
	}

	public function testAllEndpointsRequireAuthentication(): void {
		$controller = $this->controller(null);
		$this->service->expects($this->never())->method('listShares');
		$this->service->expects($this->never())->method('addShare');
		$this->service->expects($this->never())->method('removeShare');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->index()->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->create()->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->destroy('fils')->getStatus());
	}

	public function testIndexReturnsSharesOfSessionUser(): void {
		$shares = [['userId' => 'fils', 'displayName' => 'Fils', 'createdAt' => '2027-01-01T10:00:00+00:00']];
		$this->service->expects($this->once())->method('listShares')->with('papa')->willReturn($shares);

		$response = $this->controller()->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($shares, $response->getData());
	}

	public function testCreateReturns201(): void {
		$this->request->method('getParam')->with('userId')->willReturn('fils');
		$share = ['userId' => 'fils', 'displayName' => 'Fils', 'createdAt' => '2027-01-01T10:00:00+00:00'];
		$this->service->expects($this->once())->method('addShare')->with('papa', 'fils')->willReturn($share);

		$response = $this->controller()->create();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame($share, $response->getData());
	}

	public function testCreateNonStringUserIdReturns400(): void {
		$this->request->method('getParam')->with('userId')->willReturn(['fils']);
		$this->service->expects($this->once())->method('addShare')
			->with('papa', '')
			->willThrowException(new ValidationException('L\'identifiant utilisateur est requis'));

		$response = $this->controller()->create();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testCreateSelfShareIsRejectedWith400(): void {
		$shareMapper = $this->createMock(ShareMapper::class);
		$userManager = $this->createMock(IUserManager::class);
		$shareMapper->expects($this->never())->method('insert');
		$userManager->expects($this->never())->method('userExists');
		$controller = new ShareController(
			$this->request,
			'papa',
			new ShareService($shareMapper, $userManager),
		);
		$this->request->method('getParam')->with('userId')->willReturn('papa');

		$response = $controller->create();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('soi-même', $response->getData()['error']);
	}

	public function testCreateUnknownUserIsRejectedWith400(): void {
		$shareMapper = $this->createMock(ShareMapper::class);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->with('nobody')->willReturn(false);
		$shareMapper->expects($this->never())->method('insert');
		$controller = new ShareController(
			$this->request,
			'papa',
			new ShareService($shareMapper, $userManager),
		);
		$this->request->method('getParam')->with('userId')->willReturn('nobody');

		$response = $controller->create();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('introuvable', $response->getData()['error']);
	}

	public function testDestroyReturns204(): void {
		$this->service->expects($this->once())->method('removeShare')->with('papa', 'fils');

		$response = $this->controller()->destroy('fils');

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
	}

	public function testDestroyNotFoundReturns404(): void {
		$this->service->method('removeShare')->willThrowException(new NotFoundException('Partage introuvable'));

		$response = $this->controller()->destroy('fils');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testDestroyValidationErrorReturns400(): void {
		$this->service->method('removeShare')->willThrowException(new ValidationException('Identifiant requis'));

		$response = $this->controller()->destroy(' ');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}
}
