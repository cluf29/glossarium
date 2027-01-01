<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use OCA\Glossarium\Exception\ValidationException;

/**
 * Parses pasted vocabulary lists into words for a lesson.
 *
 * Accepted line formats:
 * - TSV: `EN<TAB>FR` (extra columns ignored)
 * - equals: `EN = FR`
 * - Markdown table rows: `| EN | FR |` (extra columns ignored)
 *
 * Header lines and Markdown separator rows are reported as skipped with their
 * line number and a human-readable reason, as are malformed lines. Blank lines
 * are ignored silently. Limits: 256 KiB and 500 lines.
 */
class LessonImportParser {
	public const MAX_BYTES = 262144; // 256 KiB
	public const MAX_LINES = 500;
	public const MAX_WORD_LENGTH = 255;

	private const HEADER_SOURCE_TOKENS = ['en', 'english', 'anglais', 'source', 'word', 'mot'];
	private const HEADER_TARGET_TOKENS = ['fr', 'french', 'français', 'francais', 'target', 'traduction', 'translation'];

	/**
	 * @return array{
	 *     words: list<array{line: int, sourceText: string, targetText: string}>,
	 *     skipped: list<array{line: int, reason: string}>
	 * }
	 * @throws ValidationException when the text exceeds the size or line limit
	 */
	public function parse(string $text): array {
		$text = $this->stripByteOrderMark($text);
		if (strlen($text) > self::MAX_BYTES) {
			throw new ValidationException('Le texte collé dépasse 256 Ko');
		}

		$lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
		if ($lines !== [] && end($lines) === '') {
			array_pop($lines);
		}
		if (count($lines) > self::MAX_LINES) {
			throw new ValidationException(sprintf('Le texte collé dépasse %d lignes', self::MAX_LINES));
		}

		$words = [];
		$skipped = [];
		foreach ($lines as $index => $rawLine) {
			$lineNo = $index + 1;
			if (trim($rawLine) === '') {
				continue;
			}
			// Keep leading/trailing tabs: they carry empty TSV cells.
			$line = trim($rawLine, " \r\n");

			$parsed = $this->splitLine($line);
			if ($parsed === null) {
				$skipped[] = ['line' => $lineNo, 'reason' => 'séparateur manquant'];
				continue;
			}
			$type = $parsed['type'];
			$cells = $parsed['cells'];

			if ($type === 'markdown' && $this->isSeparatorRow($cells)) {
				$skipped[] = ['line' => $lineNo, 'reason' => 'séparateur Markdown'];
				continue;
			}
			if (count($cells) < 2) {
				$skipped[] = [
					'line' => $lineNo,
					'reason' => $type === 'markdown' ? 'colonnes insuffisantes' : 'séparateur manquant',
				];
				continue;
			}

			$source = $cells[0];
			$target = $cells[1];
			if ($this->isHeader($source, $target)) {
				$skipped[] = ['line' => $lineNo, 'reason' => 'en-tête'];
				continue;
			}
			if ($source === '') {
				$skipped[] = ['line' => $lineNo, 'reason' => 'mot source manquant'];
				continue;
			}
			if ($target === '') {
				$skipped[] = ['line' => $lineNo, 'reason' => 'mot cible manquant'];
				continue;
			}
			if (mb_strlen($source) > self::MAX_WORD_LENGTH || mb_strlen($target) > self::MAX_WORD_LENGTH) {
				$skipped[] = [
					'line' => $lineNo,
					'reason' => sprintf('texte trop long (max %d caractères)', self::MAX_WORD_LENGTH),
				];
				continue;
			}

			$words[] = [
				'line' => $lineNo,
				'sourceText' => $source,
				'targetText' => $target,
			];
		}

		return ['words' => $words, 'skipped' => $skipped];
	}

	private function stripByteOrderMark(string $text): string {
		if (str_starts_with($text, "\xEF\xBB\xBF")) {
			return substr($text, 3);
		}
		return $text;
	}

	/**
	 * @return array{type: string, cells: list<string>}|null null when no separator was found
	 */
	private function splitLine(string $line): ?array {
		if (str_contains($line, "\t")) {
			return ['type' => 'tsv', 'cells' => array_map('trim', explode("\t", $line))];
		}
		if (str_contains($line, '|')) {
			$cells = array_map('trim', explode('|', $line));
			if ($cells !== [] && $cells[0] === '') {
				array_shift($cells);
			}
			if ($cells !== [] && end($cells) === '') {
				array_pop($cells);
			}
			return ['type' => 'markdown', 'cells' => $cells];
		}
		if (str_contains($line, '=')) {
			return ['type' => 'equals', 'cells' => array_map('trim', explode('=', $line, 2))];
		}
		return null;
	}

	/** @param list<string> $cells */
	private function isSeparatorRow(array $cells): bool {
		if ($cells === []) {
			return false;
		}
		foreach ($cells as $cell) {
			if (preg_match('/^:?-+:?$/', $cell) !== 1) {
				return false;
			}
		}
		return true;
	}

	private function isHeader(string $source, string $target): bool {
		$source = mb_strtolower(trim($source));
		$target = mb_strtolower(trim($target));
		return in_array($source, self::HEADER_SOURCE_TOKENS, true)
			&& in_array($target, self::HEADER_TARGET_TOKENS, true);
	}
}
