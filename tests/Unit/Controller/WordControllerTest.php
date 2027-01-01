<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Controller;

use OCA\Glossarium\Controller\WordController;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\PermissionDeniedException;
use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\LessonService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class WordControllerTest extends TestCase {
	private LessonService&MockObject $service;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->service = $this->createMock(LessonService::class);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'papa'): WordController {
		return new WordController($this->request, $userId, $this->service);
	}

	public function testEndpointsRequireAuthentication(): void {
		$controller = $this->controller(null);
		$this->service->expects($this->never())->method('updateWord');
		$this->service->expects($this->never())->method('deleteWord');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->update(7)->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->destroy(7)->getStatus());
	}

	public function testUpdateReturnsUpdatedWord(): void {
		$params = ['sourceText' => 'cat'];
		$this->request->method('getParams')->willReturn($params);
		$word = ['id' => 7, 'sourceText' => 'cat', 'targetText' => 'chat'];
		$this->service->expects($this->once())->method('updateWord')
			->with('papa', 7, $params)
			->willReturn($word);

		$response = $this->controller()->update(7);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($word, $response->getData());
	}

	public function testUpdateNotFoundReturns404(): void {
		$this->service->method('updateWord')->willThrowException(new NotFoundException('Mot introuvable'));

		$response = $this->controller()->update(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testUpdateAsSharedUserReturns403(): void {
		$this->request->method('getParams')->willReturn(['sourceText' => 'x']);
		$this->service->method('updateWord')
			->willThrowException(new PermissionDeniedException('Leçon en lecture seule'));

		$response = $this->controller()->update(7);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testUpdateValidationErrorReturns400(): void {
		$this->request->method('getParams')->willReturn(['targetText' => '']);
		$this->service->method('updateWord')->willThrowException(new ValidationException('Le texte cible est requis'));

		$response = $this->controller()->update(7);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testDestroyReturns204(): void {
		$this->service->expects($this->once())->method('deleteWord')->with('papa', 7);

		$response = $this->controller()->destroy(7);

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
	}

	public function testDestroyNotFoundReturns404(): void {
		$this->service->method('deleteWord')->willThrowException(new NotFoundException('Mot introuvable'));

		$response = $this->controller()->destroy(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testDestroyAsSharedUserReturns403(): void {
		$this->service->method('deleteWord')
			->willThrowException(new PermissionDeniedException('Leçon en lecture seule'));

		$response = $this->controller()->destroy(7);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}
}
