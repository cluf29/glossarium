<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version010000Date20270101010000 extends SimpleMigrationStep {

	public function name(): string {
		return 'Schema v1.0.0 (Glossarium)';
	}

	public function description(): string {
		return 'Add exam columns to glossarium_session: kind, lesson_id, score_total, score_correct, passed + exam index.';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('glossarium_session')) {
			return null;
		}
		$table = $schema->getTable('glossarium_session');

		if (!$table->hasColumn('kind')) {
			$table->addColumn('kind', Types::STRING, [
				'notnull' => true,
				'length' => 16,
				'default' => 'daily',
			]);
		}
		if (!$table->hasColumn('lesson_id')) {
			$table->addColumn('lesson_id', Types::BIGINT, [
				'notnull' => false,
				'length' => 20,
			]);
		}
		if (!$table->hasColumn('score_total')) {
			$table->addColumn('score_total', Types::INTEGER, [
				'notnull' => false,
			]);
		}
		if (!$table->hasColumn('score_correct')) {
			$table->addColumn('score_correct', Types::INTEGER, [
				'notnull' => false,
			]);
		}
		if (!$table->hasColumn('passed')) {
			$table->addColumn('passed', Types::INTEGER, [
				'notnull' => false,
			]);
		}
		if (!$table->hasIndex('glossarium_session_exam')) {
			$table->addIndex(['user_id', 'kind', 'lesson_id'], 'glossarium_session_exam');
		}

		return $schema;
	}
}
