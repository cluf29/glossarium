<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Migration;

use Closure;
use OCA\Glossarium\Migration\Version000100Date20270101000000;
use OCA\Glossarium\Migration\Version010000Date20270101010000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MigrationTest extends TestCase {
	use SchemaTypenTrait;

	/** @var string[] */
	private array $createdTables = [];
	/** @var array<string, array<string, string>> table => [column => type] */
	private array $columnsPerTable = [];
	/** @var array<string, array<string, array<string, mixed>>> table => [column => options] */
	private array $columnOptionsPerTable = [];
	/** @var array<string, list<array{columns: list<string>, unique: bool, name: ?string}>> */
	private array $indexesPerTable = [];

	private function buildSchemaMock(): ISchemaWrapper&MockObject {
		$this->createdTables = [];
		$this->columnsPerTable = [];
		$this->columnOptionsPerTable = [];
		$this->indexesPerTable = [];

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->method('createTable')->willReturnCallback(function (string $name) {
			$this->createdTables[] = $name;
			$this->columnsPerTable[$name] = [];
			$this->indexesPerTable[$name] = [];
			return $this->buildTableMock($name);
		});
		return $schema;
	}

	private function buildTableMock(string $tableName): MockObject {
		$table = $this->createMock(self::tabellenKlasse());

		$table->method('hasColumn')->willReturn(false);
		$table->method('hasIndex')->willReturn(false);

		$table->method('addColumn')->willReturnCallback(
			function (string $colName, string $type, array $options = []) use ($tableName) {
				$this->columnsPerTable[$tableName][$colName] = $type;
				$this->columnOptionsPerTable[$tableName][$colName] = $options;
				$spalte = self::spaltenKlasse();
				$column = $this->createMock($spalte);
				foreach (['setDefault', 'setNotnull', 'setLength', 'setAutoincrement'] as $setter) {
					if (method_exists($spalte, $setter)) {
						$column->method($setter)->willReturnSelf();
					}
				}
				return $column;
			}
		);

		$table->method('setPrimaryKey')->willReturnSelf();

		$table->method('addIndex')->willReturnCallback(
			function (array $columns, ?string $name = null) use ($tableName) {
				$this->indexesPerTable[$tableName][] = [
					'columns' => $columns,
					'unique' => false,
					'name' => $name,
				];
				return $this->buildTableMock($tableName);
			}
		);

		$table->method('addUniqueIndex')->willReturnCallback(
			function (array $columns, ?string $name = null) use ($tableName) {
				$this->indexesPerTable[$tableName][] = [
					'columns' => $columns,
					'unique' => true,
					'name' => $name,
				];
				return $this->buildTableMock($tableName);
			}
		);

		return $table;
	}

	private function runMigration(): void {
		$migration = new Version000100Date20270101000000();
		$output = $this->createMock(IOutput::class);
		$schema = $this->buildSchemaMock();
		$closure = static fn(): ISchemaWrapper => $schema;

		$migration->changeSchema($output, $closure, []);
	}

	private function runV1Migration(): void {
		$this->createdTables = [];
		$this->columnsPerTable = [];
		$this->columnOptionsPerTable = [];
		$this->indexesPerTable = [];

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => $name === 'glossarium_session'
		);
		$table = $this->buildTableMock('glossarium_session');
		$schema->method('getTable')->with('glossarium_session')->willReturn($table);

		$migration = new Version010000Date20270101010000();
		$output = $this->createMock(IOutput::class);
		$closure = static fn(): ISchemaWrapper => $schema;

		$migration->changeSchema($output, $closure, []);
	}

	public function testSixTablesCreated(): void {
		$this->runMigration();
		$expected = [
			'glossarium_lesson', 'glossarium_word', 'glossarium_share',
			'glossarium_progress', 'glossarium_session', 'glossarium_review',
		];
		sort($expected);
		$actual = $this->createdTables;
		sort($actual);
		$this->assertSame($expected, $actual);
	}

	public function testLessonColumns(): void {
		$this->runMigration();
		$columns = $this->columnsPerTable['glossarium_lesson'];
		$this->assertSame('bigint', $columns['id']);
		$this->assertSame('string', $columns['owner_user_id']);
		$this->assertSame('string', $columns['title']);
		$this->assertSame('text', $columns['description']);
		$this->assertSame('string', $columns['source_lang']);
		$this->assertSame('string', $columns['target_lang']);
		$this->assertSame('integer', $columns['sort_order']);
		$this->assertArrayHasKey('created_at', $columns);
		$this->assertArrayHasKey('updated_at', $columns);
	}

	public function testProgressDateAndJsonTypes(): void {
		$this->runMigration();
		$this->assertSame('date', $this->columnsPerTable['glossarium_progress']['due_date']);
		$this->assertSame('json', $this->columnsPerTable['glossarium_session']['queue']);
	}

	public function testRequiredIndexes(): void {
		$this->runMigration();
		$this->assertIndexOnColumns('glossarium_lesson', ['owner_user_id'], false);
		$this->assertIndexOnColumns('glossarium_word', ['lesson_id'], false);
		$this->assertIndexOnColumns('glossarium_share', ['shared_user_id'], false);
		$this->assertIndexOnColumns('glossarium_share', ['owner_user_id', 'shared_user_id'], true);
		$this->assertIndexOnColumns('glossarium_progress', ['user_id', 'word_id'], true);
		$this->assertIndexOnColumns('glossarium_progress', ['user_id', 'due_date'], false);
		$this->assertIndexOnColumns('glossarium_session', ['user_id', 'finished_at'], false);
		$this->assertIndexOnColumns('glossarium_review', ['user_id', 'word_id'], false);
		$this->assertIndexOnColumns('glossarium_review', ['user_id', 'reviewed_at'], false);
	}

	public function testV1MigrationAddsExamColumnsToSessionTable(): void {
		$this->runV1Migration();

		$columns = $this->columnsPerTable['glossarium_session'] ?? [];
		$this->assertSame('string', $columns['kind'] ?? null);
		$this->assertSame('bigint', $columns['lesson_id'] ?? null);
		$this->assertSame('integer', $columns['score_total'] ?? null);
		$this->assertSame('integer', $columns['score_correct'] ?? null);
		$this->assertSame('integer', $columns['passed'] ?? null);

		$kind = $this->columnOptionsPerTable['glossarium_session']['kind'];
		$this->assertTrue($kind['notnull']);
		$this->assertSame(16, $kind['length']);
		$this->assertSame('daily', $kind['default']);

		foreach (['lesson_id', 'score_total', 'score_correct', 'passed'] as $nullable) {
			$options = $this->columnOptionsPerTable['glossarium_session'][$nullable];
			$this->assertFalse($options['notnull']);
		}
	}

	public function testV1MigrationAddsSessionExamIndex(): void {
		$this->runV1Migration();
		$this->assertIndexOnColumns('glossarium_session', ['user_id', 'kind', 'lesson_id'], false);
		$names = array_column($this->indexesPerTable['glossarium_session'], 'name');
		$this->assertContains('glossarium_session_exam', $names);
	}

	public function testV1MigrationReturnsNullWhenSessionTableMissing(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');
		$migration = new Version010000Date20270101010000();

		$result = $migration->changeSchema(
			$this->createMock(IOutput::class),
			static fn(): ISchemaWrapper => $schema,
			[],
		);
		$this->assertNull($result);
	}

	private function assertIndexOnColumns(string $table, array $columns, bool $unique): void {
		foreach ($this->indexesPerTable[$table] ?? [] as $idx) {
			if ($idx['columns'] === $columns && $idx['unique'] === $unique) {
				$this->addToAssertionCount(1);
				return;
			}
		}
		$this->fail(sprintf(
			'Expected %sindex on %s(%s), none found',
			$unique ? 'unique ' : '',
			$table,
			implode(',', $columns),
		));
	}
}
