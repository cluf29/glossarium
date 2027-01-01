<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Service;

use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\LessonImportParser;
use PHPUnit\Framework\TestCase;

class LessonImportParserTest extends TestCase {
	private LessonImportParser $parser;

	protected function setUp(): void {
		$this->parser = new LessonImportParser();
	}

	public function testParsesTsvLines(): void {
		$result = $this->parser->parse("apple\tpomme\ncat\tchat");

		$this->assertSame([
			['line' => 1, 'sourceText' => 'apple', 'targetText' => 'pomme'],
			['line' => 2, 'sourceText' => 'cat', 'targetText' => 'chat'],
		], $result['words']);
		$this->assertSame([], $result['skipped']);
	}

	public function testTsvIgnoresExtraColumns(): void {
		$result = $this->parser->parse("apple\tpomme\tan apple\ta red apple");

		$this->assertSame([
			['line' => 1, 'sourceText' => 'apple', 'targetText' => 'pomme'],
		], $result['words']);
		$this->assertSame([], $result['skipped']);
	}

	public function testParsesEqualsLines(): void {
		$result = $this->parser->parse("apple = pomme\ncat=chat\n  dog  =  chien  ");

		$this->assertSame([
			['line' => 1, 'sourceText' => 'apple', 'targetText' => 'pomme'],
			['line' => 2, 'sourceText' => 'cat', 'targetText' => 'chat'],
			['line' => 3, 'sourceText' => 'dog', 'targetText' => 'chien'],
		], $result['words']);
		$this->assertSame([], $result['skipped']);
	}

	public function testParsesMarkdownRowsAndIgnoresExtraColumns(): void {
		$result = $this->parser->parse("| apple | pomme |\n| cat | chat | an example |");

		$this->assertSame([
			['line' => 1, 'sourceText' => 'apple', 'targetText' => 'pomme'],
			['line' => 2, 'sourceText' => 'cat', 'targetText' => 'chat'],
		], $result['words']);
		$this->assertSame([], $result['skipped']);
	}

	public function testSkipsHeadersAndMarkdownSeparators(): void {
		$text = implode("\n", [
			"EN\tFR",
			'| English | French |',
			'|---|---|',
			'| :--- | ---: |',
			"apple\tpomme",
		]);

		$result = $this->parser->parse($text);

		$this->assertSame([
			['line' => 5, 'sourceText' => 'apple', 'targetText' => 'pomme'],
		], $result['words']);
		$this->assertSame([
			['line' => 1, 'reason' => 'en-tête'],
			['line' => 2, 'reason' => 'en-tête'],
			['line' => 3, 'reason' => 'séparateur Markdown'],
			['line' => 4, 'reason' => 'séparateur Markdown'],
		], $result['skipped']);
	}

	public function testSkipsEqualsHeader(): void {
		$result = $this->parser->parse("EN = FR\napple = pomme");

		$this->assertSame([
			['line' => 1, 'reason' => 'en-tête'],
		], $result['skipped']);
		$this->assertSame([
			['line' => 2, 'sourceText' => 'apple', 'targetText' => 'pomme'],
		], $result['words']);
	}

	public function testReportsMalformedLinesWithTheirLineNumber(): void {
		$text = implode("\n", [
			"apple\tpomme",
			'',
			'ligne sans separateur',
			"\tfr seulement",
			"en seulement\t",
			'= cible orpheline',
			'| une seule colonne |',
			'| EN | FR |',
		]);

		$result = $this->parser->parse($text);

		$this->assertSame([
			['line' => 1, 'sourceText' => 'apple', 'targetText' => 'pomme'],
		], $result['words']);
		$this->assertSame([
			['line' => 3, 'reason' => 'séparateur manquant'],
			['line' => 4, 'reason' => 'mot source manquant'],
			['line' => 5, 'reason' => 'mot cible manquant'],
			['line' => 6, 'reason' => 'mot source manquant'],
			['line' => 7, 'reason' => 'colonnes insuffisantes'],
			['line' => 8, 'reason' => 'en-tête'],
		], $result['skipped']);
	}

	public function testReportsOverlongWordAsSkipped(): void {
		$long = str_repeat('a', LessonImportParser::MAX_WORD_LENGTH + 1);

		$result = $this->parser->parse($long . " = mot\nok = bien");

		$this->assertSame([
			['line' => 2, 'sourceText' => 'ok', 'targetText' => 'bien'],
		], $result['words']);
		$this->assertCount(1, $result['skipped']);
		$this->assertSame(1, $result['skipped'][0]['line']);
		$this->assertStringContainsString('trop long', $result['skipped'][0]['reason']);
	}

	public function testHandlesMixedFormatsAndCrlf(): void {
		$text = "EN\tFR\r\napple\tpomme\r\ncat = chat\r\n| dog | chien |\r\n";

		$result = $this->parser->parse($text);

		$this->assertSame([
			['line' => 2, 'sourceText' => 'apple', 'targetText' => 'pomme'],
			['line' => 3, 'sourceText' => 'cat', 'targetText' => 'chat'],
			['line' => 4, 'sourceText' => 'dog', 'targetText' => 'chien'],
		], $result['words']);
		$this->assertSame([
			['line' => 1, 'reason' => 'en-tête'],
		], $result['skipped']);
	}

	public function testIgnoresBlankLinesSilently(): void {
		$result = $this->parser->parse("\n\napple\tpomme\n\n");

		$this->assertSame([
			['line' => 3, 'sourceText' => 'apple', 'targetText' => 'pomme'],
		], $result['words']);
		$this->assertSame([], $result['skipped']);
	}

	public function testStripsByteOrderMark(): void {
		$result = $this->parser->parse("\xEF\xBB\xBFEN\tFR\napple\tpomme");

		$this->assertSame([
			['line' => 1, 'reason' => 'en-tête'],
		], $result['skipped']);
		$this->assertSame([
			['line' => 2, 'sourceText' => 'apple', 'targetText' => 'pomme'],
		], $result['words']);
	}

	public function testRejectsTextLargerThan256KiB(): void {
		$this->expectException(ValidationException::class);
		$this->parser->parse(str_repeat('a', LessonImportParser::MAX_BYTES + 1));
	}

	public function testRejectsMoreThan500Lines(): void {
		$text = implode("\n", array_fill(0, LessonImportParser::MAX_LINES + 1, 'a = b'));

		$this->expectException(ValidationException::class);
		$this->parser->parse($text);
	}

	public function testAcceptsExactly500Lines(): void {
		$text = implode("\n", array_fill(0, LessonImportParser::MAX_LINES, 'a = b'));

		$result = $this->parser->parse($text);

		$this->assertCount(LessonImportParser::MAX_LINES, $result['words']);
		$this->assertSame([], $result['skipped']);
	}

	public function testEmptyTextYieldsNothing(): void {
		$result = $this->parser->parse('');

		$this->assertSame(['words' => [], 'skipped' => []], $result);
	}
}
