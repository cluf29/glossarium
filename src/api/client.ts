/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Typed HTTP client wrapping @nextcloud/axios. Session and CSRF token are
 * handled by @nextcloud/axios automatically.
 */

import axios, { type AxiosError } from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import type {
	AnswerInput,
	AnswerResult,
	ApiError,
	ExamStart,
	HomeSummary,
	ImportResult,
	LessonDetail,
	LessonInput,
	LessonSummary,
	ProgressSummary,
	SessionStart,
	SessionState,
	ShareEntry,
	Word,
	WordInput,
} from '@/types/api'

export function apiUrl(path: string): string {
	return generateUrl(`/apps/glossarium/api/v1${path}`)
}

function wrapError(error: unknown): ApiError {
	const axiosError = error as AxiosError<{ error?: string }>
	const status = axiosError?.response?.status ?? 0
	const message = axiosError?.response?.data?.error ?? axiosError?.message ?? 'Erreur inconnue'
	return { status, message }
}

export async function apiGet<T>(path: string): Promise<T> {
	try {
		const { data } = await axios.get<T>(apiUrl(path))
		return data
	} catch (e) {
		throw wrapError(e)
	}
}

export async function apiPost<T, B = unknown>(path: string, body: B): Promise<T> {
	try {
		const { data } = await axios.post<T>(apiUrl(path), body)
		return data
	} catch (e) {
		throw wrapError(e)
	}
}

export async function apiPatch<T, B = unknown>(path: string, body: B): Promise<T> {
	try {
		const { data } = await axios.patch<T>(apiUrl(path), body)
		return data
	} catch (e) {
		throw wrapError(e)
	}
}

export async function apiDelete<T = void>(path: string): Promise<T> {
	try {
		const { data } = await axios.delete<T>(apiUrl(path))
		return data
	} catch (e) {
		throw wrapError(e)
	}
}

// Lessons

export function listLessons(): Promise<LessonSummary[]> {
	return apiGet<LessonSummary[]>('/lessons')
}

export function getLesson(id: number): Promise<LessonDetail> {
	return apiGet<LessonDetail>(`/lessons/${encodeURIComponent(String(id))}`)
}

export function createLesson(input: LessonInput): Promise<LessonDetail> {
	return apiPost<LessonDetail, LessonInput>('/lessons', input)
}

export function updateLesson(id: number, input: LessonInput): Promise<LessonDetail> {
	return apiPatch<LessonDetail, LessonInput>(`/lessons/${encodeURIComponent(String(id))}`, input)
}

export function deleteLesson(id: number): Promise<void> {
	return apiDelete<void>(`/lessons/${encodeURIComponent(String(id))}`)
}

// Words

export function addWord(lessonId: number, input: WordInput): Promise<Word> {
	return apiPost<Word, WordInput>(`/lessons/${encodeURIComponent(String(lessonId))}/words`, input)
}

export function updateWord(wordId: number, input: WordInput): Promise<Word> {
	return apiPatch<Word, WordInput>(`/words/${encodeURIComponent(String(wordId))}`, input)
}

export function deleteWord(wordId: number): Promise<void> {
	return apiDelete<void>(`/words/${encodeURIComponent(String(wordId))}`)
}

// Import

export function importWords(lessonId: number, text: string): Promise<ImportResult> {
	return apiPost<ImportResult, { text: string }>(
		`/lessons/${encodeURIComponent(String(lessonId))}/import`,
		{ text },
	)
}

// Sharing

export function listShares(): Promise<ShareEntry[]> {
	return apiGet<ShareEntry[]>('/shares')
}

export function addShare(userId: string): Promise<ShareEntry> {
	return apiPost<ShareEntry, { userId: string }>('/shares', { userId })
}

export function removeShare(userId: string): Promise<void> {
	return apiDelete<void>(`/shares/${encodeURIComponent(userId)}`)
}

// Learner path: home, quiz sessions and progress

export function getHome(): Promise<HomeSummary> {
	return apiGet<HomeSummary>('/home')
}

export function createSession(): Promise<SessionStart> {
	return apiPost<SessionStart, Record<string, never>>('/sessions', {})
}

export function createExam(lessonId: number): Promise<ExamStart> {
	return apiPost<ExamStart, Record<string, never>>(
		`/lessons/${encodeURIComponent(String(lessonId))}/exam`,
		{},
	)
}

export function getSession(id: number): Promise<SessionState> {
	return apiGet<SessionState>(`/sessions/${encodeURIComponent(String(id))}`)
}

export function submitAnswer(id: number, input: AnswerInput): Promise<AnswerResult> {
	return apiPost<AnswerResult, AnswerInput>(
		`/sessions/${encodeURIComponent(String(id))}/answers`,
		input,
	)
}

export function getProgress(): Promise<ProgressSummary> {
	return apiGet<ProgressSummary>('/progress')
}
