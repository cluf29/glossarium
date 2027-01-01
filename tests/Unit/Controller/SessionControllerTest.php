<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Controller;

use OCA\Glossarium\Controller\SessionController;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\SessionService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SessionControllerTest extends TestCase {
	private SessionService&MockObject $service;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->service = $this->createMock(SessionService::class);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'fils'): SessionController {
		return new SessionController($this->request, $userId, $this->service);
	}

	public function testAllEndpointsRequireAuthentication(): void {
		$controller = $this->controller(null);
		$this->service->expects($this->never())->method('createOrResume');
		$this->service->expects($this->never())->method('getSession');
		$this->service->expects($this->never())->method('answer');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->create()->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->show(1)->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->answer(1)->getStatus());
	}

	public function testCreateReturnsSessionAndQuestion(): void {
		$payload = ['sessionId' => 12, 'question' => ['wordId' => 1, 'exercise' => 'qcm']];
		$this->service->expects($this->once())->method('createOrResume')->with('fils')->willReturn($payload);

		$response = $this->controller()->create();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($payload, $response->getData());
	}

	public function testCreateNothingToDoReturnsNulls(): void {
		$this->service->method('createOrResume')
			->willReturn(['sessionId' => null, 'question' => null]);

		$response = $this->controller()->create();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['sessionId' => null, 'question' => null], $response->getData());
	}

	public function testCreateValidationErrorReturns400(): void {
		$this->service->method('createOrResume')->willThrowException(new ValidationException('Erreur'));

		$response = $this->controller()->create();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Erreur', $response->getData()['error']);
	}

	public function testShowReturnsSessionState(): void {
		$state = ['sessionId' => 12, 'finished' => false, 'question' => ['wordId' => 1], 'index' => 1, 'total' => 3];
		$this->service->expects($this->once())->method('getSession')
			->with('fils', 12)
			->willReturn($state);

		$response = $this->controller()->show(12);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($state, $response->getData());
	}

	public function testShowNotFoundReturns404(): void {
		$this->service->method('getSession')->willThrowException(new NotFoundException('Session introuvable'));

		$response = $this->controller()->show(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('Session introuvable', $response->getData()['error']);
	}

	public function testShowValidationErrorReturns400(): void {
		$this->service->method('getSession')->willThrowException(new ValidationException('Erreur'));

		$response = $this->controller()->show(12);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testAnswerPassesWordIdAndAnswerToService(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key): mixed => $key === 'wordId' ? 7 : 'apple'
		);
		$result = [
			'correct' => true,
			'expected' => 'pomme',
			'next' => null,
			'summary' => [
				'total' => 1,
				'firstTryCorrect' => 1,
				'wrongWords' => [],
				'xpGained' => 30,
				'gamification' => ['xp' => 30, 'level' => 1],
			],
		];
		$this->service->expects($this->once())->method('answer')
			->with('fils', 12, ['wordId' => 7, 'answer' => 'apple'])
			->willReturn($result);

		$response = $this->controller()->answer(12);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($result, $response->getData());
	}

	public function testAnswerNotFoundReturns404(): void {
		$this->request->method('getParam')->willReturn(null);
		$this->service->method('answer')->willThrowException(new NotFoundException('Session introuvable'));

		$response = $this->controller()->answer(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testAnswerValidationErrorReturns400(): void {
		$this->request->method('getParam')->willReturn(null);
		$this->service->method('answer')
			->willThrowException(new ValidationException('La réponse est requise'));

		$response = $this->controller()->answer(12);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('La réponse est requise', $response->getData()['error']);
	}
}
