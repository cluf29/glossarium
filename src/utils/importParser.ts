/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Client-side mirror of LessonImportParser (PHP) used for the paste preview.
 * The server re-parses the pasted text on import and remains authoritative.
 */

export const MAX_IMPORT_BYTES = 262144 // 256 KiB
export const MAX_IMPORT_LINES = 500
export const MAX_IMPORT_WORD_LENGTH = 255

const HEADER_SOURCE_TOKENS = ['en', 'english', 'anglais', 'source', 'word', 'mot']
const HEADER_TARGET_TOKENS = ['fr', 'french', 'français', 'francais', 'target', 'traduction', 'translation']

export interface ParsedImportWord {
	line: number
	sourceText: string
	targetText: string
}

export interface ParsedImportSkip {
	line: number
	reason: string
}

export interface ImportPreview {
	words: ParsedImportWord[]
	skipped: ParsedImportSkip[]
	error: string | null
}

type LineType = 'tsv' | 'markdown' | 'equals'

function byteLength(text: string): number {
	return new TextEncoder().encode(text).length
}

function charLength(text: string): number {
	return [...text].length
}

function splitLine(line: string): { type: LineType, cells: string[] } | null {
	if (line.includes('\t')) {
		return { type: 'tsv', cells: line.split('\t').map(cell => cell.trim()) }
	}
	if (line.includes('|')) {
		const cells = line.split('|').map(cell => cell.trim())
		if (cells.length > 0 && cells[0] === '') cells.shift()
		if (cells.length > 0 && cells[cells.length - 1] === '') cells.pop()
		return { type: 'markdown', cells }
	}
	if (line.includes('=')) {
		const index = line.indexOf('=')
		return { type: 'equals', cells: [line.slice(0, index).trim(), line.slice(index + 1).trim()] }
	}
	return null
}

function isSeparatorRow(cells: string[]): boolean {
	return cells.length > 0 && cells.every(cell => /^:?-+:?$/.test(cell))
}

function isHeader(source: string, target: string): boolean {
	const s = source.trim().toLowerCase()
	const t = target.trim().toLowerCase()
	return HEADER_SOURCE_TOKENS.includes(s) && HEADER_TARGET_TOKENS.includes(t)
}

export function parseImportText(raw: string): ImportPreview {
	const text = raw.startsWith('\uFEFF') ? raw.slice(1) : raw
	if (byteLength(text) > MAX_IMPORT_BYTES) {
		return { words: [], skipped: [], error: 'Le texte collé dépasse 256 Ko' }
	}

	const lines = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n')
	if (lines.length > 0 && lines[lines.length - 1] === '') lines.pop()
	if (lines.length > MAX_IMPORT_LINES) {
		return { words: [], skipped: [], error: `Le texte collé dépasse ${MAX_IMPORT_LINES} lignes` }
	}

	const words: ParsedImportWord[] = []
	const skipped: ParsedImportSkip[] = []

	lines.forEach((rawLine, index) => {
		const lineNo = index + 1
		if (rawLine.trim() === '') return
		// Keep leading/trailing tabs: they carry empty TSV cells.
		const line = rawLine.replace(/^[ \r\n]+|[ \r\n]+$/g, '')

		const parsed = splitLine(line)
		if (parsed === null) {
			skipped.push({ line: lineNo, reason: 'séparateur manquant' })
			return
		}
		const { type, cells } = parsed

		if (type === 'markdown' && isSeparatorRow(cells)) {
			skipped.push({ line: lineNo, reason: 'séparateur Markdown' })
			return
		}
		if (cells.length < 2) {
			skipped.push({
				line: lineNo,
				reason: type === 'markdown' ? 'colonnes insuffisantes' : 'séparateur manquant',
			})
			return
		}

		const source = cells[0]
		const target = cells[1]
		if (isHeader(source, target)) {
			skipped.push({ line: lineNo, reason: 'en-tête' })
			return
		}
		if (source === '') {
			skipped.push({ line: lineNo, reason: 'mot source manquant' })
			return
		}
		if (target === '') {
			skipped.push({ line: lineNo, reason: 'mot cible manquant' })
			return
		}
		if (charLength(source) > MAX_IMPORT_WORD_LENGTH || charLength(target) > MAX_IMPORT_WORD_LENGTH) {
			skipped.push({
				line: lineNo,
				reason: `texte trop long (max ${MAX_IMPORT_WORD_LENGTH} caractères)`,
			})
			return
		}

		words.push({ line: lineNo, sourceText: source, targetText: target })
	})

	return { words, skipped, error: null }
}
