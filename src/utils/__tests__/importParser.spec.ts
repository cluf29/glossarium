/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { describe, expect, it } from 'vitest'
import { MAX_IMPORT_LINES, parseImportText } from '@/utils/importParser'

describe('parseImportText', () => {
	it('parses TSV, equals and Markdown table rows', () => {
		const result = parseImportText('apple\tpomme\ncat=chat\n| dog | chien | extra |')

		expect(result.error).toBeNull()
		expect(result.words).toEqual([
			{ line: 1, sourceText: 'apple', targetText: 'pomme' },
			{ line: 2, sourceText: 'cat', targetText: 'chat' },
			{ line: 3, sourceText: 'dog', targetText: 'chien' },
		])
		expect(result.skipped).toEqual([])
	})

	it('reports headers, Markdown separators and malformed lines', () => {
		const result = parseImportText([
			'EN\tFR',
			'|---|---|',
			'ligne sans separateur',
			'= cible orpheline',
			'| une seule colonne |',
			'',
			'apple\tpomme',
		].join('\n'))

		expect(result.words).toEqual([{ line: 7, sourceText: 'apple', targetText: 'pomme' }])
		expect(result.skipped).toEqual([
			{ line: 1, reason: 'en-tête' },
			{ line: 2, reason: 'séparateur Markdown' },
			{ line: 3, reason: 'séparateur manquant' },
			{ line: 4, reason: 'mot source manquant' },
			{ line: 5, reason: 'colonnes insuffisantes' },
		])
	})

	it('handles CRLF and a byte order mark', () => {
		const result = parseImportText('\uFEFFEN\tFR\r\napple\tpomme\r\n')

		expect(result.words).toEqual([{ line: 2, sourceText: 'apple', targetText: 'pomme' }])
		expect(result.skipped).toEqual([{ line: 1, reason: 'en-tête' }])
	})

	it('reports too many lines as an error', () => {
		const text = Array.from({ length: MAX_IMPORT_LINES + 1 }, () => 'a = b').join('\n')
		const result = parseImportText(text)

		expect(result.error).toContain('500 lignes')
		expect(result.words).toEqual([])
	})

	it('returns an empty preview for blank text', () => {
		expect(parseImportText('')).toEqual({ words: [], skipped: [], error: null })
	})
})
