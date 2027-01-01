/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mocks = vi.hoisted(() => ({
	get: vi.fn(),
	post: vi.fn(),
	patch: vi.fn(),
	delete: vi.fn(),
}))

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: mocks.get,
		post: mocks.post,
		patch: mocks.patch,
		delete: mocks.delete,
	},
}))

vi.mock('@nextcloud/router', () => ({
	generateUrl: (url: string) => `/index.php${url}`,
}))

import {
	addShare,
	addWord,
	createExam,
	createLesson,
	createSession,
	deleteLesson,
	deleteWord,
	getHome,
	getLesson,
	getProgress,
	getSession,
	importWords,
	listLessons,
	listShares,
	removeShare,
	submitAnswer,
	updateLesson,
	updateWord,
} from '@/api/client'
import type { QuizQuestion } from '@/types/api'

const BASE = '/index.php/apps/glossarium/api/v1'

describe('api client', () => {
	beforeEach(() => {
		mocks.get.mockReset()
		mocks.post.mockReset()
		mocks.patch.mockReset()
		mocks.delete.mockReset()
	})

	it('lists lessons through GET /lessons', async () => {
		const lessons = [{ id: 1, title: 'Unit 1', role: 'owner', wordCount: 3 }]
		mocks.get.mockResolvedValue({ data: lessons })

		await expect(listLessons()).resolves.toEqual(lessons)
		expect(mocks.get).toHaveBeenCalledWith(`${BASE}/lessons`)
	})

	it('fetches a lesson detail through GET /lessons/{id}', async () => {
		const detail = { id: 7, title: 'Unit 2', role: 'owner', wordCount: 0, words: [] }
		mocks.get.mockResolvedValue({ data: detail })

		await expect(getLesson(7)).resolves.toEqual(detail)
		expect(mocks.get).toHaveBeenCalledWith(`${BASE}/lessons/7`)
	})

	it('creates a lesson with the JSON body at the root', async () => {
		const input = {
			title: 'Unit 1',
			description: 'Basic vocabulary',
			sourceLang: 'en',
			targetLang: 'fr',
			sortOrder: 2,
		}
		const created = { id: 9, ...input, role: 'owner', wordCount: 0, words: [] }
		mocks.post.mockResolvedValue({ data: created })

		await expect(createLesson(input)).resolves.toEqual(created)
		expect(mocks.post).toHaveBeenCalledWith(`${BASE}/lessons`, input)
	})

	it('updates and deletes a lesson', async () => {
		mocks.patch.mockResolvedValue({ data: { id: 4 } })

		await updateLesson(4, { title: 'Renamed' })
		expect(mocks.patch).toHaveBeenCalledWith(`${BASE}/lessons/4`, { title: 'Renamed' })

		mocks.delete.mockResolvedValue({ data: null })
		await deleteLesson(4)
		expect(mocks.delete).toHaveBeenCalledWith(`${BASE}/lessons/4`)
	})

	it('adds, updates and deletes words', async () => {
		mocks.post.mockResolvedValue({ data: { id: 12 } })

		await addWord(4, { sourceText: 'apple', targetText: 'pomme' })
		expect(mocks.post).toHaveBeenCalledWith(`${BASE}/lessons/4/words`, {
			sourceText: 'apple',
			targetText: 'pomme',
		})

		mocks.patch.mockResolvedValue({ data: { id: 12 } })
		const wordInput = {
			sourceText: 'apple',
			targetText: 'pomme',
			exampleSource: 'An apple.',
			exampleTarget: 'Une pomme.',
			sortOrder: 0,
		}
		await updateWord(12, wordInput)
		expect(mocks.patch).toHaveBeenCalledWith(`${BASE}/words/12`, wordInput)

		mocks.delete.mockResolvedValue({ data: null })
		await deleteWord(12)
		expect(mocks.delete).toHaveBeenCalledWith(`${BASE}/words/12`)
	})

	it('imports pasted text with { text } at the root', async () => {
		const result = { imported: 2, skipped: [{ line: 1, reason: 'en-tête' }] }
		mocks.post.mockResolvedValue({ data: result })

		await expect(importWords(4, 'apple = pomme')).resolves.toEqual(result)
		expect(mocks.post).toHaveBeenCalledWith(`${BASE}/lessons/4/import`, {
			text: 'apple = pomme',
		})
	})

	it('manages notebook shares', async () => {
		mocks.get.mockResolvedValue({ data: [] })
		await expect(listShares()).resolves.toEqual([])
		expect(mocks.get).toHaveBeenCalledWith(`${BASE}/shares`)

		const share = { userId: 'eleve', displayName: 'Élève test', createdAt: null }
		mocks.post.mockResolvedValue({ data: share })
		await expect(addShare('eleve')).resolves.toEqual(share)
		expect(mocks.post).toHaveBeenCalledWith(`${BASE}/shares`, { userId: 'eleve' })

		mocks.delete.mockResolvedValue({ data: null })
		await removeShare('eleve')
		expect(mocks.delete).toHaveBeenCalledWith(`${BASE}/shares/eleve`)
	})

	it('encodes the shared user id in the delete URL', async () => {
		mocks.delete.mockResolvedValue({ data: null })

		await removeShare('first.last')

		expect(mocks.delete).toHaveBeenCalledWith(`${BASE}/shares/first.last`)
	})

	it('wraps axios errors into an ApiError with status and server message', async () => {
		mocks.patch.mockRejectedValue({
			response: { status: 403, data: { error: 'Leçon en lecture seule' } },
		})

		await expect(updateLesson(3, { title: 'x' })).rejects.toEqual({
			status: 403,
			message: 'Leçon en lecture seule',
		})
	})

	it('falls back to the axios message when the server sends none', async () => {
		mocks.get.mockRejectedValue({ message: 'Network Error' })

		await expect(listLessons()).rejects.toEqual({ status: 0, message: 'Network Error' })
	})

	it('fetches the learner home summary through GET /home', async () => {
		const home = { dueToday: 2, newAvailable: 3, upToDate: false }
		mocks.get.mockResolvedValue({ data: home })

		await expect(getHome()).resolves.toEqual(home)
		expect(mocks.get).toHaveBeenCalledWith(`${BASE}/home`)
	})

	it('creates or resumes a session through POST /sessions', async () => {
		const started = { sessionId: 5, question: null }
		mocks.post.mockResolvedValue({ data: started })

		await expect(createSession()).resolves.toEqual(started)
		expect(mocks.post).toHaveBeenCalledWith(`${BASE}/sessions`, {})
	})

	it('fetches a session through GET /sessions/{id}', async () => {
		const state = { sessionId: 5, finished: false, question: null, index: 1, total: 2 }
		mocks.get.mockResolvedValue({ data: state })

		await expect(getSession(5)).resolves.toEqual(state)
		expect(mocks.get).toHaveBeenCalledWith(`${BASE}/sessions/5`)
	})

	it('submits an answer to POST /sessions/{id}/answers', async () => {
		const result = { correct: false, expected: 'pomme', next: null }
		mocks.post.mockResolvedValue({ data: result })

		await expect(submitAnswer(5, { wordId: 10, answer: 'apple' })).resolves.toEqual(result)
		expect(mocks.post).toHaveBeenCalledWith(`${BASE}/sessions/5/answers`, {
			wordId: 10,
			answer: 'apple',
		})
	})

	it('fetches learner progress through GET /progress', async () => {
		const progress = { lessons: [], totals: { total: 0, seen: 0, dueToday: 0, mastered: 0, byBox: {} } }
		mocks.get.mockResolvedValue({ data: progress })

		await expect(getProgress()).resolves.toEqual(progress)
		expect(mocks.get).toHaveBeenCalledWith(`${BASE}/progress`)
	})

	it('creates or resumes a lesson exam through POST /lessons/{id}/exam', async () => {
		const dictation: QuizQuestion = {
			wordId: 30,
			exercise: 'dictation',
			direction: 'fr_en',
			prompt: 'la chaise',
			spokenText: 'chair',
			index: 1,
			total: 10,
		}
		const started = {
			sessionId: 42,
			lessonId: 3,
			lessonTitle: 'Unit 2 — Food',
			question: dictation,
			exam: { passPercent: 80, required: 8, total: 10 },
		}
		mocks.post.mockResolvedValue({ data: started })

		await expect(createExam(3)).resolves.toEqual(started)
		expect(mocks.post).toHaveBeenCalledWith(`${BASE}/lessons/3/exam`, {})
	})

	it('encodes the lesson id in the exam URL', async () => {
		mocks.post.mockResolvedValue({ data: { sessionId: 1, exam: {} } })

		await createExam(12)

		expect(mocks.post).toHaveBeenCalledWith(`${BASE}/lessons/12/exam`, {})
	})
})
