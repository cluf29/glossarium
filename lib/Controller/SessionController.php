<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Controller;

use OCA\Glossarium\AppInfo\Application;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\SessionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

class SessionController extends Controller {

	public function __construct(
		IRequest $request,
		private readonly ?string $userId,
		private readonly SessionService $sessionService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function create(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		try {
			return new DataResponse($this->sessionService->createOrResume($this->userId));
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function show(int $id): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		try {
			return new DataResponse($this->sessionService->getSession($this->userId, $id));
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function answer(int $id): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$payload = [
			'wordId' => $this->request->getParam('wordId'),
			'answer' => $this->request->getParam('answer'),
		];
		try {
			return new DataResponse($this->sessionService->answer($this->userId, $id, $payload));
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	private function unauthorized(): DataResponse {
		return new DataResponse(['error' => 'Non authentifié'], Http::STATUS_UNAUTHORIZED);
	}
}
