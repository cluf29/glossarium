<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

/**
 * Objective answer correction for both exercise types.
 *
 * QCM answers are option ids (the word id of the chosen option). Typing
 * answers are compared after normalisation on both sides: case, accents,
 * multiple spaces, typographic apostrophes and trailing punctuation are
 * ignored. Accepted answers come from `source_text` split on `/`, `;`, `,`
 * with parenthesised groups rendered optional.
 */
class AnswerGrader {
	/**
	 * Hard caps on optional-parentheses expansion. Each group doubles the
	 * number of variants (2^N), so a malicious or malformed source text with
	 * many `(...)` would otherwise hang the worker / exhaust memory. Beyond
	 * these caps the segment is returned literally (no expansion).
	 */
	private const MAX_PARENTHESES_GROUPS = 8;
	private const MAX_PARENTHESES_VARIANTS = 64;

	private const ACCENT_MAP = [
		'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
		'ā' => 'a', 'ă' => 'a', 'ą' => 'a',
		'ç' => 'c', 'ć' => 'c', 'č' => 'c',
		'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ė' => 'e',
		'ę' => 'e', 'ě' => 'e',
		'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i', 'į' => 'i',
		'ñ' => 'n', 'ń' => 'n', 'ň' => 'n',
		'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
		'ō' => 'o', 'ő' => 'o',
		'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u', 'ů' => 'u',
		'ű' => 'u',
		'ý' => 'y', 'ÿ' => 'y',
		'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe',
	];

	/**
	 * Canonical form used on both the expected answers and the user input.
	 */
	public function normalize(string $text): string {
		$value = trim($text);
		$value = str_replace(["\xC2\xA0", "\xE2\x80\xAF"], ' ', $value);
		$value = mb_strtolower($value, 'UTF-8');
		$value = strtr($value, self::ACCENT_MAP);
		$value = str_replace(['’', '‘', '`', '´'], "'", $value);
		$value = str_replace(['–', '—', '−'], '-', $value);
		$value = preg_replace('/\s+/u', ' ', $value) ?? $value;
		$value = trim($value);
		$value = preg_replace('/[.!?…]+$/u', '', $value) ?? $value;
		return trim($value);
	}

	/**
	 * Normalised accepted answers for a word's `source_text`.
	 *
	 * @return list<string>
	 */
	public function acceptedAnswers(string $sourceText): array {
		$accepted = [];
		foreach ($this->expandAlternatives($sourceText) as $variant) {
			$normalized = $this->normalize($variant);
			if ($normalized !== '' && !in_array($normalized, $accepted, true)) {
				$accepted[] = $normalized;
			}
		}
		return $accepted;
	}

	public function gradeTyping(string $answer, string $sourceText): bool {
		$normalized = $this->normalize($answer);
		if ($normalized === '') {
			return false;
		}
		return in_array($normalized, $this->acceptedAnswers($sourceText), true);
	}

	public function gradeQcm(mixed $answer, int $correctWordId): bool {
		if (is_int($answer)) {
			return $answer === $correctWordId;
		}
		if (is_string($answer) && preg_match('/^-?\d+$/', trim($answer)) === 1) {
			return (int)trim($answer) === $correctWordId;
		}
		return false;
	}

	/**
	 * @return list<string> raw variants (trimmed) before normalisation
	 */
	private function expandAlternatives(string $sourceText): array {
		$variants = [];
		foreach ($this->splitAlternatives($sourceText) as $segment) {
			foreach ($this->expandParentheses($segment) as $variant) {
				if ($variant !== '') {
					$variants[] = $variant;
				}
			}
		}
		return $variants;
	}

	/**
	 * Split on `/`, `;` and `,` outside parentheses.
	 *
	 * @return list<string>
	 */
	private function splitAlternatives(string $text): array {
		$segments = [];
		$buffer = '';
		$depth = 0;
		$chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
		if ($chars === false) {
			return [$text];
		}
		foreach ($chars as $char) {
			if ($char === '(') {
				$depth++;
			} elseif ($char === ')' && $depth > 0) {
				$depth--;
			}
			if ($depth === 0 && ($char === '/' || $char === ';' || $char === ',')) {
				$segments[] = $buffer;
				$buffer = '';
				continue;
			}
			$buffer .= $char;
		}
		$segments[] = $buffer;
		return $segments;
	}

	/**
	 * Expand parenthesised groups: each `(x)` can be kept or dropped.
	 *
	 * @return list<string>
	 */
	private function expandParentheses(string $segment): array {
		$groups = substr_count($segment, '(');
		if (
			$groups > self::MAX_PARENTHESES_GROUPS
			|| ($groups > 0 && (1 << $groups) > self::MAX_PARENTHESES_VARIANTS)
		) {
			// Too many optional groups: keep the segment literally instead of
			// expanding 2^N combinations.
			return [$this->cleanSpaces($segment)];
		}
		if (preg_match('/\(([^()]*)\)/u', $segment, $match, PREG_OFFSET_CAPTURE) !== 1) {
			return [$this->cleanSpaces($segment)];
		}
		$whole = $match[0][0];
		$inner = $match[1][0];
		$offset = $match[0][1];
		$before = substr($segment, 0, $offset);
		$after = substr($segment, $offset + strlen($whole));

		$results = [];
		foreach ($this->expandParentheses($before . $inner . $after) as $kept) {
			$results[] = $kept;
		}
		foreach ($this->expandParentheses($before . $after) as $removed) {
			$results[] = $removed;
		}
		return array_values(array_unique($results));
	}

	private function cleanSpaces(string $text): string {
		$text = preg_replace('/\s+/u', ' ', $text) ?? $text;
		return trim($text);
	}
}
