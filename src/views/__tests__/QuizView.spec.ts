/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia, type Pinia } from 'pinia'
import type {
	AnswerInput,
	AnswerResult,
	LessonDetail,
	LessonSummary,
	QuizQuestion,
	SessionStart,
	Word,
} from '@/types/api'

const createSession = vi.fn<() => Promise<SessionStart>>()
const submitAnswer = vi.fn<(id: number, input: AnswerInput) => Promise<AnswerResult>>()
const listLessons = vi.fn<() => Promise<LessonSummary[]>>()
const getLesson = vi.fn<(id: number) => Promise<LessonDetail>>()
const pushMock = vi.fn()

vi.mock('@/api/client', () => ({
	createSession: () => createSession(),
	submitAnswer: (id: number, input: AnswerInput) => submitAnswer(id, input),
	listLessons: () => listLessons(),
	getLesson: (id: number) => getLesson(id),
}))

vi.mock('vue-router', () => ({
	useRouter: () => ({ push: pushMock }),
}))

vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: {
		name: 'NcButton',
		props: ['variant', 'disabled', 'size'],
		emits: ['click'],
		template: '<button class="stub-button" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
}))

vi.mock('@/components/ConfirmDialog.vue', () => ({
	default: {
		name: 'ConfirmDialog',
		props: ['open', 'name', 'message', 'confirmLabel', 'cancelLabel'],
		emits: ['close', 'confirm'],
		template: `
			<div v-if="open" class="stub-confirm">
				<button class="stub-confirm__cancel" @click="$emit('close')">cancel</button>
				<button class="stub-confirm__confirm" @click="$emit('confirm')">confirm</button>
			</div>
		`,
	},
}))

import QuizView from '@/views/QuizView.vue'

const appleWord: Word = {
	id: 10,
	lessonId: 1,
	sourceText: 'apple',
	targetText: 'pomme',
	exampleSource: 'An apple.',
	exampleTarget: 'Une pomme.',
	sortOrder: 0,
	createdAt: null,
	box: 1,
	dueDate: null,
	lastReviewedAt: null,
	correctCount: 1,
	wrongCount: 0,
	seen: true,
}

const lessonDetail: LessonDetail = {
	id: 1,
	ownerUserId: 'parent',
	title: 'Unit 1',
	description: null,
	sourceLang: 'en',
	targetLang: 'fr',
	sortOrder: 0,
	createdAt: null,
	updatedAt: null,
	role: 'shared',
	wordCount: 1,
	words: [appleWord],
}

const qcmQuestion: QuizQuestion = {
	wordId: 10,
	exercise: 'qcm',
	direction: 'en_fr',
	prompt: 'apple',
	options: [
		{ wordId: 10, text: 'pomme' },
		{ wordId: 11, text: 'chat' },
		{ wordId: 12, text: 'chien' },
		{ wordId: 13, text: 'maison' },
	],
	index: 1,
	total: 2,
}

const typingQuestion: QuizQuestion = {
	wordId: 20,
	exercise: 'typing',
	direction: 'fr_en',
	prompt: 'chat',
	index: 2,
	total: 2,
}

let pinia: Pinia

function mountQuiz() {
	return mount(QuizView, {
		global: {
			plugins: [pinia],
		},
	})
}

function buttonByText(wrapper: ReturnType<typeof mount>, text: string) {
	const button = wrapper.findAll('button').find(item => item.text().trim() === text)
	if (!button) {
		throw new Error(`Button not found: ${text}`)
	}
	return button
}

describe('QuizView', () => {
	beforeEach(() => {
		pinia = createPinia()
		setActivePinia(pinia)
		createSession.mockReset()
		submitAnswer.mockReset()
		listLessons.mockReset()
		getLesson.mockReset()
		pushMock.mockReset()
		listLessons.mockResolvedValue([lessonDetail])
		getLesson.mockResolvedValue(lessonDetail)
	})

	it('runs a full session: question, answer, feedback, next question, summary', async () => {
		createSession.mockResolvedValue({ sessionId: 5, question: qcmQuestion })
		submitAnswer
			.mockResolvedValueOnce({ correct: true, expected: 'pomme', next: typingQuestion })
			.mockResolvedValueOnce({
				correct: true,
				expected: 'cat',
				next: null,
				summary: { total: 2, firstTryCorrect: 2, wrongWords: [] },
			})

		const wrapper = mountQuiz()
		await flushPromises()

		expect(wrapper.find('.quiz-view__progress-label').text()).toBe('1 / 2')
		expect(wrapper.find('.quiz-view__prompt').text()).toBe('apple')
		expect(wrapper.findAll('.quiz-view__option')).toHaveLength(4)

		await buttonByText(wrapper, 'pomme').trigger('click')
		await flushPromises()

		expect(submitAnswer).toHaveBeenCalledWith(5, { wordId: 10, answer: 10 })
		expect(wrapper.find('.quiz-view__feedback--correct').text()).toContain('Bravo !')
		expect(wrapper.find('.quiz-view__feedback--correct').text()).toContain('An apple.')
		expect(wrapper.findAll('.quiz-view__option')).toHaveLength(0)

		await buttonByText(wrapper, 'Suivant').trigger('click')

		expect(wrapper.find('.quiz-view__prompt').text()).toBe('chat')
		expect(wrapper.find('.quiz-view__progress-label').text()).toBe('2 / 2')
		await wrapper.find('.quiz-view__input').setValue('cat')
		await buttonByText(wrapper, 'Valider').trigger('click')
		await flushPromises()

		expect(submitAnswer).toHaveBeenCalledWith(5, { wordId: 20, answer: 'cat' })
		expect(wrapper.find('.quiz-view__feedback--correct').text()).toContain('Bravo !')

		await buttonByText(wrapper, 'Suivant').trigger('click')

		const summary = wrapper.find('.quiz-view__summary')
		expect(summary.exists()).toBe(true)
		expect(summary.text()).toContain('Session terminée !')
		expect(summary.text()).toContain('2 / 2')
		expect(summary.text()).toContain('Tous les mots du premier coup')

		await buttonByText(wrapper, 'Retour à l\'accueil').trigger('click')
		expect(pushMock).toHaveBeenCalledWith({ name: 'learn' })
	})

	it('shows the right answer and example on a miss, then replays the word as a retry', async () => {
		createSession.mockResolvedValue({
			sessionId: 7,
			question: { ...qcmQuestion, index: 1, total: 1 },
		})
		const retryQuestion: QuizQuestion = {
			...qcmQuestion,
			index: 2,
			total: 2,
		}
		submitAnswer
			.mockResolvedValueOnce({ correct: false, expected: 'pomme', next: retryQuestion })
			.mockResolvedValueOnce({
				correct: true,
				expected: 'pomme',
				next: null,
				summary: {
					total: 1,
					firstTryCorrect: 0,
					wrongWords: [{ wordId: 10, sourceText: 'apple', targetText: 'pomme' }],
				},
			})

		const wrapper = mountQuiz()
		await flushPromises()

		await buttonByText(wrapper, 'chat').trigger('click')
		await flushPromises()

		const feedback = wrapper.find('.quiz-view__feedback--wrong')
		expect(feedback.exists()).toBe(true)
		expect(feedback.text()).toContain('Presque !')
		expect(feedback.text()).toContain('pomme')
		expect(feedback.text()).toContain('An apple.')
		expect(feedback.text()).toContain('Une pomme.')

		await buttonByText(wrapper, 'Suivant').trigger('click')

		expect(wrapper.find('.quiz-view__retry').exists()).toBe(true)
		expect(wrapper.find('.quiz-view__progress-label').text()).toBe('2 / 2')

		await buttonByText(wrapper, 'pomme').trigger('click')
		await flushPromises()

		expect(submitAnswer).toHaveBeenLastCalledWith(7, { wordId: 10, answer: 10 })
		expect(wrapper.find('.quiz-view__feedback--correct').text()).toContain('Bravo !')

		await buttonByText(wrapper, 'Suivant').trigger('click')

		const summary = wrapper.find('.quiz-view__summary')
		expect(summary.text()).toContain('0 / 1')
		expect(summary.text()).toContain('Les mots à revoir')
		expect(summary.text()).toContain('apple')
		expect(summary.text()).toContain('pomme')
	})

	it('resumes an open session returned by POST /sessions', async () => {
		createSession.mockResolvedValue({
			sessionId: 9,
			question: { ...qcmQuestion, index: 3, total: 5 },
		})

		const wrapper = mountQuiz()
		await flushPromises()

		expect(createSession).toHaveBeenCalledTimes(1)
		expect(wrapper.find('.quiz-view__progress-label').text()).toBe('3 / 5')
		expect(wrapper.find('.quiz-view__prompt').text()).toBe('apple')
	})

	it('asks for confirmation before quitting and keeps the session resumable', async () => {
		createSession.mockResolvedValue({ sessionId: 5, question: qcmQuestion })

		const wrapper = mountQuiz()
		await flushPromises()

		await buttonByText(wrapper, 'Quitter').trigger('click')
		expect(wrapper.find('.stub-confirm').exists()).toBe(true)

		await wrapper.find('.stub-confirm__cancel').trigger('click')
		expect(wrapper.find('.stub-confirm').exists()).toBe(false)
		expect(wrapper.find('.quiz-view__question').exists()).toBe(true)
		expect(pushMock).not.toHaveBeenCalled()

		await buttonByText(wrapper, 'Quitter').trigger('click')
		await wrapper.find('.stub-confirm__confirm').trigger('click')

		expect(pushMock).toHaveBeenCalledWith({ name: 'learn' })
		expect(submitAnswer).not.toHaveBeenCalled()
	})

	it('shows the up-to-date state when the server has nothing to ask', async () => {
		createSession.mockResolvedValue({ sessionId: null, question: null })

		const wrapper = mountQuiz()
		await flushPromises()

		expect(wrapper.text()).toContain('Tout est à jour. À demain !')
	})
})
