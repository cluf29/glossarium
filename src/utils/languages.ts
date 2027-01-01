/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

export interface LangPairOption {
	value: string
	sourceLang: string
	targetLang: string
	label: string
	sourceName: string
	targetName: string
}

const LANG_NAMES: Record<string, string> = {
	en: 'Anglais',
	de: 'Allemand',
	fr: 'Français',
}

export function languageName(code: string): string {
	return LANG_NAMES[code] ?? code.toUpperCase()
}

export function pairKeyFor(sourceLang: string, targetLang: string): string {
	return `${sourceLang}-${targetLang}`
}

export function makeLangPair(sourceLang: string, targetLang: string): LangPairOption {
	const sourceName = languageName(sourceLang)
	const targetName = languageName(targetLang)
	return {
		value: pairKeyFor(sourceLang, targetLang),
		sourceLang,
		targetLang,
		label: `${sourceName} → ${targetName}`,
		sourceName,
		targetName,
	}
}

export const LANG_PAIRS: LangPairOption[] = [
	makeLangPair('en', 'fr'),
	makeLangPair('de', 'fr'),
]

export function languagePairLabel(sourceLang: string, targetLang: string): string {
	const pair = LANG_PAIRS.find(p => p.sourceLang === sourceLang && p.targetLang === targetLang)
	return pair?.label ?? makeLangPair(sourceLang, targetLang).label
}
