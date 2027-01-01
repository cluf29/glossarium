<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Migration;

use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Ask ISchemaWrapper which table/column class it returns instead of hard-coding
 * one Nextcloud major version (Doctrine Table/Column up to NC 34, OCP\DB\Schema
 * interfaces afterwards).
 */
trait SchemaTypenTrait {

	private static function tabellenKlasse(): string {
		$typ = (new ReflectionMethod(ISchemaWrapper::class, 'createTable'))->getReturnType();
		return $typ instanceof ReflectionNamedType ? $typ->getName() : Table::class;
	}

	private static function spaltenKlasse(): string {
		$typ = (new ReflectionMethod(self::tabellenKlasse(), 'addColumn'))->getReturnType();
		return $typ instanceof ReflectionNamedType ? $typ->getName() : Column::class;
	}
}
