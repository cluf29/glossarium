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
use OCA\Glossarium\Service\ShareService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/**
 * Notebook sharing, always scoped to the real session user: a shared user
 * cannot list, add or revoke shares.
 */
class ShareController extends Controller {

	public function __construct(
		IRequest $request,
		private readonly ?string $userId,
		private readonly ShareService $shareService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		return new DataResponse($this->shareService->listShares($this->userId));
	}

	#[NoAdminRequired]
	public function create(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$sharedUserId = $this->request->getParam('userId');
		$sharedUserId = is_string($sharedUserId) ? $sharedUserId : '';
		try {
			$share = $this->shareService->addShare($this->userId, $sharedUserId);
			return new DataResponse($share, Http::STATUS_CREATED);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function destroy(string $userId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		try {
			$this->shareService->removeShare($this->userId, $userId);
			return new DataResponse(null, Http::STATUS_NO_CONTENT);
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
