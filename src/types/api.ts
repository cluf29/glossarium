/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

export type LessonRole = 'owner' | 'shared'

export interface Word {
	id: number
	lessonId: number
	sourceText: string
	targetText: string
	exampleSource: string | null
	exampleTarget: string | null
	sortOrder: number
	createdAt: string | null
}

export interface LessonSummary {
	id: number
	ownerUserId: string
	title: string
	description: string | null
	sourceLang: string
	targetLang: string
	sortOrder: number
	createdAt: string | null
	updatedAt: string | null
	role: LessonRole
	wordCount: number
}

export interface LessonDetail extends LessonSummary {
	words: Word[]
}

export interface LessonInput {
	title: string
	description?: string | null
	sourceLang?: string
	targetLang?: string
	sortOrder?: number
}

export interface WordInput {
	sourceText: string
	targetText: string
	exampleSource?: string | null
	exampleTarget?: string | null
	sortOrder?: number
}

export interface SkippedLine {
	line: number
	reason: string
}

export interface ImportResult {
	imported: number
	skipped: SkippedLine[]
}

export interface ShareEntry {
	userId: string
	displayName: string
	createdAt: string | null
}

export interface ApiError {
	status: number
	message: string
}
