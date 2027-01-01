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

class Version000100Date20270101000000 extends SimpleMigrationStep {

	public function name(): string {
		return 'Schema v0.1.0 (Glossarium)';
	}

	public function description(): string {
		return 'Create initial schema: lesson, word, share, progress, session, review.';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$this->createLessonTable($schema);
		$this->createWordTable($schema);
		$this->createShareTable($schema);
		$this->createProgressTable($schema);
		$this->createSessionTable($schema);
		$this->createReviewTable($schema);

		return $schema;
	}

	private function createLessonTable(ISchemaWrapper $schema): void {
		if ($schema->hasTable('glossarium_lesson')) {
			return;
		}
		$table = $schema->createTable('glossarium_lesson');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
		$table->addColumn('owner_user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('description', Types::TEXT, ['notnull' => false]);
		$table->addColumn('source_lang', Types::STRING, ['notnull' => true, 'length' => 8]);
		$table->addColumn('target_lang', Types::STRING, ['notnull' => true, 'length' => 8]);
		$table->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
		$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
		$table->addColumn('updated_at', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['owner_user_id'], 'glossarium_lesson_owner');
	}

	private function createWordTable(ISchemaWrapper $schema): void {
		if ($schema->hasTable('glossarium_word')) {
			return;
		}
		$table = $schema->createTable('glossarium_word');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
		$table->addColumn('lesson_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
		$table->addColumn('source_text', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('target_text', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('example_source', Types::STRING, ['notnull' => false, 'length' => 512]);
		$table->addColumn('example_target', Types::STRING, ['notnull' => false, 'length' => 512]);
		$table->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
		$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['lesson_id'], 'glossarium_word_lesson');
	}

	private function createShareTable(ISchemaWrapper $schema): void {
		if ($schema->hasTable('glossarium_share')) {
			return;
		}
		$table = $schema->createTable('glossarium_share');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
		$table->addColumn('owner_user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('shared_user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['shared_user_id'], 'glossarium_share_shared');
		$table->addUniqueIndex(['owner_user_id', 'shared_user_id'], 'glossarium_share_pair');
	}

	private function createProgressTable(ISchemaWrapper $schema): void {
		if ($schema->hasTable('glossarium_progress')) {
			return;
		}
		$table = $schema->createTable('glossarium_progress');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('word_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
		$table->addColumn('box', Types::INTEGER, ['notnull' => true, 'default' => 1]);
		$table->addColumn('due_date', Types::DATE, ['notnull' => true]);
		$table->addColumn('last_reviewed_at', Types::DATETIME, ['notnull' => false]);
		$table->addColumn('correct_count', Types::INTEGER, ['notnull' => true, 'default' => 0]);
		$table->addColumn('wrong_count', Types::INTEGER, ['notnull' => true, 'default' => 0]);
		$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['user_id', 'word_id'], 'glossarium_progress_word');
		$table->addIndex(['user_id', 'due_date'], 'glossarium_progress_due');
	}

	private function createSessionTable(ISchemaWrapper $schema): void {
		if ($schema->hasTable('glossarium_session')) {
			return;
		}
		$table = $schema->createTable('glossarium_session');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('started_at', Types::DATETIME, ['notnull' => true]);
		$table->addColumn('finished_at', Types::DATETIME, ['notnull' => false]);
		$table->addColumn('queue', Types::JSON, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'finished_at'], 'glossarium_session_user');
	}

	private function createReviewTable(ISchemaWrapper $schema): void {
		if ($schema->hasTable('glossarium_review')) {
			return;
		}
		$table = $schema->createTable('glossarium_review');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('word_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
		$table->addColumn('session_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
		$table->addColumn('reviewed_at', Types::DATETIME, ['notnull' => true]);
		$table->addColumn('result', Types::STRING, ['notnull' => true, 'length' => 8]);
		$table->addColumn('exercise', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('box_before', Types::INTEGER, ['notnull' => true]);
		$table->addColumn('box_after', Types::INTEGER, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'word_id'], 'glossarium_review_word');
		$table->addIndex(['user_id', 'reviewed_at'], 'glossarium_review_time');
	}
}
