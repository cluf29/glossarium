<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Controller;

use OCA\Glossarium\Controller\ProgressController;
use OCA\Glossarium\Service\ProgressService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ProgressControllerTest extends TestCase {
	private ProgressService&MockObject $service;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->service = $this->createMock(ProgressService::class);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'fils'): ProgressController {
		return new ProgressController($this->request, $userId, $this->service);
	}

	public function testIndexRequiresAuthentication(): void {
		$this->service->expects($this->never())->method('getProgress');

		$response = $this->controller(null)->index();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testIndexReturnsProgressSynthesis(): void {
		$progress = [
			'lessons' => [
				['lessonId' => 1, 'title' => 'Unit 1', 'role' => 'shared', 'total' => 3, 'seen' => 1, 'dueToday' => 1, 'mastered' => 0, 'byBox' => [1 => 1, 2 => 0, 3 => 0, 4 => 0, 5 => 0]],
			],
			'totals' => ['total' => 3, 'seen' => 1, 'dueToday' => 1, 'mastered' => 0, 'byBox' => [1 => 1, 2 => 0, 3 => 0, 4 => 0, 5 => 0]],
		];
		$this->service->expects($this->once())->method('getProgress')->with('fils')->willReturn($progress);

		$response = $this->controller()->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($progress, $response->getData());
	}
}
