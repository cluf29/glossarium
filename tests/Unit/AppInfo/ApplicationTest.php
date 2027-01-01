<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\AppInfo;

use OCA\Glossarium\AppInfo\Application;
use PHPUnit\Framework\TestCase;

class ApplicationTest extends TestCase {

	public function testAppId(): void {
		$this->assertSame('glossarium', Application::APP_ID);
	}

	public function testInfoXmlMatchesAppMetadata(): void {
		$info = simplexml_load_file(__DIR__ . '/../../../appinfo/info.xml');
		$this->assertNotFalse($info);
		$this->assertSame(Application::APP_ID, (string)$info->id);
		$this->assertSame('1.1.0', (string)$info->version);
		$this->assertSame('agpl', (string)$info->licence);
	}
}
