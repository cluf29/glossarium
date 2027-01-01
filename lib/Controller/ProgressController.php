<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Controller;

use OCA\Glossarium\AppInfo\Application;
use OCA\Glossarium\Service\ProgressService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

class ProgressController extends Controller {

	public function __construct(
		IRequest $request,
		private readonly ?string $userId,
		private readonly ProgressService $progressService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Non authentifié'], Http::STATUS_UNAUTHORIZED);
		}
		return new DataResponse($this->progressService->getProgress($this->userId));
	}
}
