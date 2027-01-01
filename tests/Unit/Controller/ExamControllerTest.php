<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Controller;

use OCA\Glossarium\Controller\ExamController;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\ExamService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ExamControllerTest extends TestCase {
	private ExamService&MockObject $service;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->service = $this->createMock(ExamService::class);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'fils'): ExamController {
		return new ExamController($this->request, $userId, $this->service);
	}

	public function testCreateRequiresAuthentication(): void {
		$this->service->expects($this->never())->method('startExam');

		$response = $this->controller(null)->create(3);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame('Non authentifié', $response->getData()['error']);
	}

	public function testCreateReturnsExamStartPayload(): void {
		$payload = [
			'sessionId' => 12,
			'lessonId' => 3,
			'lessonTitle' => 'Unit 2 — School',
			'question' => [
				'wordId' => 1,
				'exercise' => 'dictation',
				'direction' => 'fr_en',
				'prompt' => 'la chaise',
				'spokenText' => 'chair',
				'index' => 1,
				'total' => 10,
			],
			'exam' => ['passPercent' => 80, 'required' => 8, 'total' => 10],
		];
		$this->service->expects($this->once())->method('startExam')
			->with('fils', 3)
			->willReturn($payload);

		$response = $this->controller()->create(3);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($payload, $response->getData());
	}

	public function testCreateResumedExamReturnsSameShape(): void {
		$payload = [
			'sessionId' => 12,
			'lessonId' => 3,
			'lessonTitle' => 'Unit 2 — School',
			'question' => null,
			'exam' => ['passPercent' => 80, 'required' => 8, 'total' => 10],
		];
		$this->service->method('startExam')->willReturn($payload);

		$response = $this->controller()->create(3);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($payload, $response->getData());
	}

	public function testCreateNotFoundReturns404(): void {
		$this->service->method('startExam')
			->willThrowException(new NotFoundException('Leçon introuvable'));

		$response = $this->controller()->create(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('Leçon introuvable', $response->getData()['error']);
	}

	public function testCreateValidationErrorReturns400(): void {
		$this->service->method('startExam')
			->willThrowException(new ValidationException('Découvre d\'abord tous les mots de la leçon'));

		$response = $this->controller()->create(3);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Découvre d\'abord tous les mots de la leçon', $response->getData()['error']);
	}

	public function testCreateSameDayRetryRefusalReturns400(): void {
		$this->service->method('startExam')
			->willThrowException(new ValidationException('Tu as déjà passé cet examen aujourd\'hui. Réessaie demain.'));

		$response = $this->controller()->create(3);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('Réessaie demain', $response->getData()['error']);
	}

	public function testCreateLockedLessonReturns400(): void {
		$this->service->method('startExam')
			->willThrowException(new ValidationException('Réussis d\'abord l\'examen de la leçon précédente'));

		$response = $this->controller()->create(2);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Réussis d\'abord l\'examen de la leçon précédente', $response->getData()['error']);
	}
}
