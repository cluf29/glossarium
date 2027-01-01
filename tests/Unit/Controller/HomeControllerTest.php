<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Controller;

use OCA\Glossarium\Controller\HomeController;
use OCA\Glossarium\Service\ProgressService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class HomeControllerTest extends TestCase {
	private ProgressService&MockObject $service;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->service = $this->createMock(ProgressService::class);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'fils'): HomeController {
		return new HomeController($this->request, $userId, $this->service);
	}

	public function testIndexRequiresAuthentication(): void {
		$this->service->expects($this->never())->method('getHome');

		$response = $this->controller(null)->index();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame('Non authentifié', $response->getData()['error']);
	}

	public function testIndexReturnsHomeSummary(): void {
		$home = [
			'dueToday' => 2,
			'newAvailable' => 4,
			'currentLesson' => ['id' => 1, 'title' => 'Unit 1', 'role' => 'shared', 'seen' => 3, 'total' => 7],
			'totals' => ['lessons' => 1, 'words' => 7, 'seen' => 3, 'dueToday' => 2, 'mastered' => 0, 'byBox' => []],
			'openSession' => null,
			'upToDate' => false,
			'examReady' => ['lessonId' => 3, 'title' => 'Unit 2', 'open' => false],
			'gate' => [
				'lessonId' => 3,
				'title' => 'Unit 2',
				'open' => false,
				'canRetry' => false,
				'retryFrom' => '2027-01-16',
			],
			'gamification' => [
				'xp' => 430,
				'level' => 3,
				'levelName' => 'Explorateur',
				'levelMinXp' => 250,
				'nextLevelXp' => 450,
				'streak' => 4,
				'bestStreak' => 6,
				'daysActive' => 12,
				'sessionsFinished' => 18,
				'lessonsValidated' => 2,
				'badges' => [],
			],
		];
		$this->service->expects($this->once())->method('getHome')->with('fils')->willReturn($home);

		$response = $this->controller()->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($home, $response->getData());
		$this->assertArrayHasKey('gamification', $response->getData());
		$this->assertArrayHasKey('examReady', $response->getData());
		$this->assertArrayHasKey('gate', $response->getData());
		$this->assertSame($home['gate'], $response->getData()['gate']);
	}
}
