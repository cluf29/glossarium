<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Db;

use OCA\Glossarium\Db\Session;
use OCA\Glossarium\Db\SessionMapper;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Query-shape guard for the session mapper filters added in v1.0: daily
 * resume must never pick up an exam, and exam lookups stay scoped to the
 * user, the exam kind and the lesson.
 */
class SessionMapperTest extends TestCase {
	/** @var array<string, mixed> */
	private array $namedParams = [];
	/** @var list<array{0: string, 1: string}> */
	private array $eqCalls = [];
	/** @var list<string> */
	private array $isNullCalls = [];
	/** @var list<string> */
	private array $isNotNullCalls = [];

	private function mapper(): SessionMapper {
		$this->namedParams = [];
		$this->eqCalls = [];
		$this->isNullCalls = [];
		$this->isNotNullCalls = [];

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(false);
		$result->method('fetchAssociative')->willReturn(false);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(function (string $x, string $y): string {
			$this->eqCalls[] = [$x, $y];
			return $x . ' = ' . $y;
		});
		$expr->method('isNull')->willReturnCallback(function (string $x): string {
			$this->isNullCalls[] = $x;
			return $x . ' IS NULL';
		});
		$expr->method('isNotNull')->willReturnCallback(function (string $x): string {
			$this->isNotNullCalls[] = $x;
			return $x . ' IS NOT NULL';
		});

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy', 'addOrderBy', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value): string {
				$name = ':p' . count($this->namedParams);
				$this->namedParams[$name] = $value;
				return $name;
			}
		);
		$qb->method('executeQuery')->willReturn($result);
		$qb->method('getSQL')->willReturn('SELECT 1');

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		return new SessionMapper($db);
	}

	/**
	 * @return list<mixed> values bound to eq() predicates for a column
	 */
	private function eqValues(string $column): array {
		$values = [];
		foreach ($this->eqCalls as [$col, $param]) {
			if ($col === $column && isset($this->namedParams[$param])) {
				$values[] = $this->namedParams[$param];
			}
		}
		return $values;
	}

	public function testFindOpenByUserOnlyLooksAtDailySessions(): void {
		$mapper = $this->mapper();

		$this->assertNull($mapper->findOpenByUser('fils'));

		$this->assertContains('fils', array_values($this->namedParams));
		$this->assertSame(['daily'], $this->eqValues('kind'));
		$this->assertContains('finished_at', $this->isNullCalls);
	}

	public function testFindOpenExamByUserAndLessonFiltersUserKindLessonAndUnfinished(): void {
		$mapper = $this->mapper();

		$this->assertNull($mapper->findOpenExamByUserAndLesson('fils', 42));

		$values = array_values($this->namedParams);
		$this->assertContains('fils', $values);
		$this->assertSame(['exam'], $this->eqValues('kind'));
		$this->assertSame([42], $this->eqValues('lesson_id'));
		$this->assertContains('finished_at', $this->isNullCalls);
	}

	public function testFindByUserAndKindFiltersUserAndKind(): void {
		$mapper = $this->mapper();

		$this->assertSame([], $mapper->findByUserAndKind('fils', Session::KIND_EXAM));

		$this->assertContains('fils', array_values($this->namedParams));
		$this->assertSame(['exam'], $this->eqValues('kind'));
	}

	public function testFindFinishedExamsByUserFiltersExamKindAndFinishedNotNull(): void {
		$mapper = $this->mapper();

		$this->assertSame([], $mapper->findFinishedExamsByUser('fils'));

		$this->assertContains('fils', array_values($this->namedParams));
		$this->assertSame(['exam'], $this->eqValues('kind'));
		$this->assertContains('finished_at', $this->isNotNullCalls);
	}

	public function testFindFinishedByUserFiltersUserAndFinishedNotNullWithoutKind(): void {
		$mapper = $this->mapper();

		$this->assertSame([], $mapper->findFinishedByUser('fils'));

		$this->assertContains('fils', array_values($this->namedParams));
		$this->assertSame([], $this->eqValues('kind'));
		$this->assertContains('finished_at', $this->isNotNullCalls);
	}
}
