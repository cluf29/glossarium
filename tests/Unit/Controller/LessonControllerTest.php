<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Controller;

use OCA\Glossarium\Controller\LessonController;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\PermissionDeniedException;
use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\LessonService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class LessonControllerTest extends TestCase {
	private LessonService&MockObject $service;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->service = $this->createMock(LessonService::class);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'papa'): LessonController {
		return new LessonController($this->request, $userId, $this->service);
	}

	public function testAllEndpointsRequireAuthentication(): void {
		$controller = $this->controller(null);
		$this->service->expects($this->never())->method('listLessons');
		$this->service->expects($this->never())->method('createLesson');
		$this->service->expects($this->never())->method('getLesson');
		$this->service->expects($this->never())->method('updateLesson');
		$this->service->expects($this->never())->method('deleteLesson');
		$this->service->expects($this->never())->method('addWord');
		$this->service->expects($this->never())->method('importWords');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->index()->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->create()->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->show(1)->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->update(1)->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->destroy(1)->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->addWord(1)->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->import(1)->getStatus());
	}

	public function testIndexReturnsAccessibleLessons(): void {
		$lessons = [['id' => 1, 'role' => 'owner', 'wordCount' => 3]];
		$this->service->expects($this->once())->method('listLessons')->with('papa')->willReturn($lessons);

		$response = $this->controller()->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($lessons, $response->getData());
	}

	public function testShowReturnsLesson(): void {
		$lesson = ['id' => 1, 'title' => 'Unit 1', 'role' => 'shared', 'words' => []];
		$this->service->expects($this->once())->method('getLesson')->with('papa', 1)->willReturn($lesson);

		$response = $this->controller()->show(1);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($lesson, $response->getData());
	}

	public function testShowNotFoundReturns404(): void {
		$this->service->method('getLesson')->willThrowException(new NotFoundException('Leçon introuvable'));

		$response = $this->controller()->show(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('Leçon introuvable', $response->getData()['error']);
	}

	public function testCreateReturns201(): void {
		$params = ['title' => 'Unit 1'];
		$this->request->method('getParams')->willReturn($params);
		$created = ['id' => 5, 'title' => 'Unit 1', 'role' => 'owner', 'words' => []];
		$this->service->expects($this->once())->method('createLesson')
			->with('papa', $params)
			->willReturn($created);

		$response = $this->controller()->create();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame($created, $response->getData());
	}

	public function testCreateValidationErrorReturns400(): void {
		$this->request->method('getParams')->willReturn(['title' => '']);
		$this->service->method('createLesson')->willThrowException(new ValidationException('Le titre est requis'));

		$response = $this->controller()->create();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Le titre est requis', $response->getData()['error']);
	}

	public function testUpdateReturnsUpdatedLesson(): void {
		$params = ['title' => 'Unit 1 bis'];
		$this->request->method('getParams')->willReturn($params);
		$updated = ['id' => 1, 'title' => 'Unit 1 bis', 'role' => 'owner', 'words' => []];
		$this->service->expects($this->once())->method('updateLesson')
			->with('papa', 1, $params)
			->willReturn($updated);

		$response = $this->controller()->update(1);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($updated, $response->getData());
	}

	public function testUpdateAsSharedUserReturns403(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Hack']);
		$this->service->method('updateLesson')
			->willThrowException(new PermissionDeniedException('Leçon en lecture seule'));

		$response = $this->controller()->update(1);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testUpdateNotFoundReturns404(): void {
		$this->service->method('updateLesson')->willThrowException(new NotFoundException('Leçon introuvable'));

		$response = $this->controller()->update(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testUpdateValidationErrorReturns400(): void {
		$this->request->method('getParams')->willReturn(['sourceLang' => 'EN']);
		$this->service->method('updateLesson')->willThrowException(new ValidationException('Langue invalide'));

		$response = $this->controller()->update(1);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testDestroyReturns204(): void {
		$this->service->expects($this->once())->method('deleteLesson')->with('papa', 1);

		$response = $this->controller()->destroy(1);

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
	}

	public function testDestroyAsSharedUserReturns403(): void {
		$this->service->method('deleteLesson')
			->willThrowException(new PermissionDeniedException('Leçon en lecture seule'));

		$response = $this->controller()->destroy(1);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testDestroyNotFoundReturns404(): void {
		$this->service->method('deleteLesson')->willThrowException(new NotFoundException('Leçon introuvable'));

		$response = $this->controller()->destroy(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testAddWordReturns201(): void {
		$params = ['sourceText' => 'apple', 'targetText' => 'pomme'];
		$this->request->method('getParams')->willReturn($params);
		$word = ['id' => 8, 'lessonId' => 1, 'sourceText' => 'apple', 'targetText' => 'pomme'];
		$this->service->expects($this->once())->method('addWord')
			->with('papa', 1, $params)
			->willReturn($word);

		$response = $this->controller()->addWord(1);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame($word, $response->getData());
	}

	public function testAddWordAsSharedUserReturns403(): void {
		$this->request->method('getParams')->willReturn(['sourceText' => 'x', 'targetText' => 'y']);
		$this->service->method('addWord')
			->willThrowException(new PermissionDeniedException('Leçon en lecture seule'));

		$response = $this->controller()->addWord(1);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testAddWordNotFoundReturns404(): void {
		$this->service->method('addWord')->willThrowException(new NotFoundException('Leçon introuvable'));

		$response = $this->controller()->addWord(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testAddWordValidationErrorReturns400(): void {
		$this->request->method('getParams')->willReturn(['sourceText' => '']);
		$this->service->method('addWord')->willThrowException(new ValidationException('Le texte source est requis'));

		$response = $this->controller()->addWord(1);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testImportReturnsReport(): void {
		$text = "EN\tFR\napple\tpomme";
		$this->request->method('getParam')->with('text')->willReturn($text);
		$report = ['imported' => 1, 'skipped' => [['line' => 1, 'reason' => 'en-tête']]];
		$this->service->expects($this->once())->method('importWords')
			->with('papa', 1, $text)
			->willReturn($report);

		$response = $this->controller()->import(1);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($report, $response->getData());
	}

	public function testImportMissingTextReturns400(): void {
		$this->request->method('getParam')->with('text')->willReturn(null);
		$this->service->expects($this->never())->method('importWords');

		$response = $this->controller()->import(1);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testImportNonStringTextReturns400(): void {
		$this->request->method('getParam')->with('text')->willReturn(['not', 'a', 'string']);
		$this->service->expects($this->never())->method('importWords');

		$response = $this->controller()->import(1);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testImportAsSharedUserReturns403(): void {
		$this->request->method('getParam')->with('text')->willReturn('apple = pomme');
		$this->service->method('importWords')
			->willThrowException(new PermissionDeniedException('Leçon en lecture seule'));

		$response = $this->controller()->import(1);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testImportValidationErrorReturns400(): void {
		$this->request->method('getParam')->with('text')->willReturn('x');
		$this->service->method('importWords')->willThrowException(new ValidationException('Le texte collé dépasse 500 lignes'));

		$response = $this->controller()->import(1);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testImportNotFoundReturns404(): void {
		$this->request->method('getParam')->with('text')->willReturn('apple = pomme');
		$this->service->method('importWords')->willThrowException(new NotFoundException('Leçon introuvable'));

		$response = $this->controller()->import(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}
}
