/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Quiz session state. The queue lives server-side: this store is a small
 * "question -> answer -> feedback -> next" loop that survives a reload
 * because POST /sessions resumes the user's open daily session and
 * POST /lessons/{id}/exam resumes the lesson's open exam.
 */

import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { translate as t } from '@nextcloud/l10n'
import { createExam, createSession, getLesson, listLessons, submitAnswer } from '@/api/client'
import { errorMessage } from '@/utils/errorMessage'
import type { ExamInfo, QuizQuestion, SessionSummary, Word } from '@/types/api'

export type QuizPhase = 'idle' | 'loading' | 'question' | 'feedback' | 'summary' | 'empty' | 'error'

export type QuizMode = 'daily' | 'exam'

export interface QuizFeedback {
	correct: boolean
	expected: string
}

export const useQuizStore = defineStore('quiz', () => {
	const phase = ref<QuizPhase>('idle')
	const mode = ref<QuizMode>('daily')
	const sessionId = ref<number | null>(null)
	const question = ref<QuizQuestion | null>(null)
	const feedback = ref<QuizFeedback | null>(null)
	const summary = ref<SessionSummary | null>(null)
	const error = ref('')
	const submitting = ref(false)
	const answeredWordIds = ref<number[]>([])
	const wordsById = ref<Record<number, Word>>({})
	const lessonTitle = ref<string | null>(null)
	const exam = ref<ExamInfo | null>(null)

	let pendingNext: QuizQuestion | null = null
	let pendingSummary: SessionSummary | null = null

	const isRetryQuestion = computed(() => (
		question.value !== null && answeredWordIds.value.includes(question.value.wordId)
	))

	const currentWord = computed<Word | null>(() => {
		if (question.value === null) {
			return null
		}
		return wordsById.value[question.value.wordId] ?? null
	})

	function reset(): void {
		phase.value = 'idle'
		mode.value = 'daily'
		sessionId.value = null
		question.value = null
		feedback.value = null
		summary.value = null
		error.value = ''
		submitting.value = false
		answeredWordIds.value = []
		wordsById.value = {}
		lessonTitle.value = null
		exam.value = null
		pendingNext = null
		pendingSummary = null
	}

	async function loadWords(): Promise<void> {
		try {
			const lessons = await listLessons()
			const details = await Promise.all(lessons.map(lesson => getLesson(lesson.id)))
			const map: Record<number, Word> = {}
			for (const detail of details) {
				for (const word of detail.words) {
					map[word.id] = word
				}
			}
			wordsById.value = map
		} catch {
			// Examples are a bonus: the quiz still works without word details.
			wordsById.value = {}
		}
	}

	async function start(): Promise<void> {
		reset()
		phase.value = 'loading'
		try {
			const started = await createSession()
			sessionId.value = started.sessionId
			if (started.question === null) {
				phase.value = 'empty'
				return
			}
			question.value = started.question
			phase.value = 'question'
			void loadWords()
		} catch (e) {
			error.value = errorMessage(e, t('glossarium', 'Impossible de démarrer le quiz'))
			phase.value = 'error'
		}
	}

	async function startExam(lessonId: number): Promise<void> {
		reset()
		mode.value = 'exam'
		phase.value = 'loading'
		try {
			const started = await createExam(lessonId)
			sessionId.value = started.sessionId
			lessonTitle.value = started.lessonTitle
			exam.value = started.exam
			if (started.question === null) {
				phase.value = 'empty'
				return
			}
			question.value = started.question
			phase.value = 'question'
			void loadWords()
		} catch (e) {
			error.value = errorMessage(e, t('glossarium', 'Impossible de démarrer l’examen'))
			phase.value = 'error'
		}
	}

	async function answer(value: number | string): Promise<void> {
		const current = question.value
		if (current === null || sessionId.value === null || submitting.value || phase.value !== 'question') {
			return
		}
		submitting.value = true
		error.value = ''
		try {
			const result = await submitAnswer(sessionId.value, {
				wordId: current.wordId,
				answer: value,
			})
			feedback.value = {
				correct: result.correct,
				expected: result.expected,
			}
			pendingNext = result.next
			pendingSummary = result.summary ?? null
			if (!answeredWordIds.value.includes(current.wordId)) {
				answeredWordIds.value = [...answeredWordIds.value, current.wordId]
			}
			phase.value = 'feedback'
		} catch (e) {
			error.value = errorMessage(e, t('glossarium', 'La réponse n’a pas pu être envoyée. Réessaie.'))
		} finally {
			submitting.value = false
		}
	}

	function next(): void {
		if (phase.value !== 'feedback') {
			return
		}
		feedback.value = null
		if (pendingSummary !== null) {
			summary.value = pendingSummary
			pendingSummary = null
			pendingNext = null
			question.value = null
			phase.value = 'summary'
			return
		}
		if (pendingNext !== null) {
			question.value = pendingNext
			pendingNext = null
			phase.value = 'question'
			return
		}
		phase.value = 'summary'
	}

	return {
		phase,
		mode,
		sessionId,
		question,
		feedback,
		summary,
		error,
		submitting,
		answeredWordIds,
		wordsById,
		lessonTitle,
		exam,
		isRetryQuestion,
		currentWord,
		reset,
		start,
		startExam,
		answer,
		next,
	}
})
