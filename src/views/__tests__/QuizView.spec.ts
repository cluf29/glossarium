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
	ExamStart,
	GamificationSnapshot,
	LessonDetail,
	LessonSummary,
	QuizQuestion,
	SessionStart,
	SessionSummary,
	Word,
} from '@/types/api'

const createSession = vi.fn<() => Promise<SessionStart>>()
const createExam = vi.fn<(lessonId: number) => Promise<ExamStart>>()
const submitAnswer = vi.fn<(id: number, input: AnswerInput) => Promise<AnswerResult>>()
const listLessons = vi.fn<() => Promise<LessonSummary[]>>()
const getLesson = vi.fn<(id: number) => Promise<LessonDetail>>()
const pushMock = vi.fn()

const speech = vi.hoisted(() => ({ supported: true, speak: vi.fn() }))
const sound = vi.hoisted(() => ({ enabled: true, play: vi.fn() }))
const motion = vi.hoisted(() => ({ reduced: false }))

vi.mock('@/api/client', () => ({
	createSession: () => createSession(),
	createExam: (lessonId: number) => createExam(lessonId),
	submitAnswer: (id: number, input: AnswerInput) => submitAnswer(id, input),
	listLessons: () => listLessons(),
	getLesson: (id: number) => getLesson(id),
}))

vi.mock('vue-router', () => ({
	useRouter: () => ({ push: pushMock }),
}))

vi.mock('@/utils/speech', () => ({
	SPEECH_LANG: 'en-GB',
	isSpeechSupported: () => speech.supported,
	speak: (text: string) => {
		if (!speech.supported) {
			return false
		}
		speech.speak(text)
		return true
	},
}))

vi.mock('@/utils/sound', () => ({
	SOUND_STORAGE_KEY: 'glossarium-sound',
	isSoundEnabled: () => sound.enabled,
	setSoundEnabled: (enabled: boolean) => {
		sound.enabled = enabled
	},
	toggleSound: () => {
		sound.enabled = !sound.enabled
		return sound.enabled
	},
	playSuccessSound: () => {
		sound.play()
		return sound.enabled
	},
}))

vi.mock('@/utils/motion', () => ({
	REDUCED_MOTION_QUERY: '(prefers-reduced-motion: reduce)',
	prefersReducedMotion: () => motion.reduced,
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
import { correctMessage, mascotMessage } from '@/utils/encouragements'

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

const dictationQuestion: QuizQuestion = {
	wordId: 30,
	exercise: 'dictation',
	direction: 'fr_en',
	prompt: 'la chaise',
	spokenText: 'chair',
	index: 1,
	total: 10,
}

const gamification: GamificationSnapshot = {
	xp: 430,
	level: 3,
	levelName: 'Explorateur',
	levelMinXp: 250,
	nextLevelXp: 450,
	streak: 4,
	bestStreak: 6,
	daysActive: 12,
	sessionsFinished: 18,
	lessonsValidated: 2,
	badges: [
		{ id: 'first-session', title: 'Première session', emoji: '🎉', unlocked: true },
		{ id: 'streak-7', title: 'Une semaine d’affilée', emoji: '⭐', unlocked: false },
	],
}

const gamificationAfterExam: GamificationSnapshot = {
	...gamification,
	xp: 570,
	level: 4,
	levelName: 'Aventurier',
	levelMinXp: 450,
	nextLevelXp: 700,
	streak: 5,
}

const examStart: ExamStart = {
	sessionId: 42,
	lessonId: 3,
	lessonTitle: 'Unit 2 — Food',
	question: dictationQuestion,
	exam: { passPercent: 80, required: 8, total: 10 },
}

const examSummaryPassed: SessionSummary = {
	total: 10,
	firstTryCorrect: 9,
	wrongWords: [{ wordId: 31, sourceText: 'table', targetText: 'la table' }],
	xpGained: 140,
	gamification: gamificationAfterExam,
	exam: {
		lessonId: 3,
		lessonTitle: 'Unit 2 — Food',
		percent: 90,
		required: 8,
		passPercent: 80,
		passed: true,
		alreadyValidated: false,
	},
}

const examSummaryFailed: SessionSummary = {
	total: 10,
	firstTryCorrect: 7,
	wrongWords: [
		{ wordId: 31, sourceText: 'table', targetText: 'la table' },
		{ wordId: 32, sourceText: 'chair', targetText: 'la chaise' },
		{ wordId: 33, sourceText: 'door', targetText: 'la porte' },
	],
	xpGained: 70,
	gamification: { ...gamification, xp: 500 },
	exam: {
		lessonId: 3,
		lessonTitle: 'Unit 2 — Food',
		percent: 70,
		required: 8,
		passPercent: 80,
		passed: false,
		alreadyValidated: false,
	},
}

let pinia: Pinia

function mountQuiz(props: { examLessonId?: number } = {}) {
	return mount(QuizView, {
		props,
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
		createExam.mockReset()
		submitAnswer.mockReset()
		listLessons.mockReset()
		getLesson.mockReset()
		pushMock.mockReset()
		speech.supported = true
		speech.speak.mockReset()
		sound.enabled = true
		sound.play.mockReset()
		motion.reduced = false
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
		expect(wrapper.find('.quiz-view__feedback--correct').text()).toContain(correctMessage(10))
		expect(wrapper.find('.quiz-view__feedback--correct').text()).toContain('An apple.')
		expect(wrapper.find('.quiz-view__feedback--pop').exists()).toBe(true)
		expect(sound.play).toHaveBeenCalled()
		expect(wrapper.findAll('.quiz-view__option')).toHaveLength(0)

		await buttonByText(wrapper, 'Suivant').trigger('click')

		expect(wrapper.find('.quiz-view__prompt').text()).toBe('chat')
		expect(wrapper.find('.quiz-view__progress-label').text()).toBe('2 / 2')
		await wrapper.find('.quiz-view__input').setValue('cat')
		await buttonByText(wrapper, 'Valider').trigger('click')
		await flushPromises()

		expect(submitAnswer).toHaveBeenCalledWith(5, { wordId: 20, answer: 'cat' })
		expect(wrapper.find('.quiz-view__feedback--correct').text()).toContain(correctMessage(20))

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
		expect(feedback.text()).toContain('on reverra ce mot')
		expect(sound.play).not.toHaveBeenCalled()

		await buttonByText(wrapper, 'Suivant').trigger('click')

		expect(wrapper.find('.quiz-view__retry').exists()).toBe(true)
		expect(wrapper.find('.quiz-view__progress-label').text()).toBe('2 / 2')

		await buttonByText(wrapper, 'pomme').trigger('click')
		await flushPromises()

		expect(submitAnswer).toHaveBeenLastCalledWith(7, { wordId: 10, answer: 10 })
		expect(wrapper.find('.quiz-view__feedback--correct').text()).toContain(correctMessage(10))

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

	it('enriches the daily summary with XP, streak, level, mascot and confetti', async () => {
		createSession.mockResolvedValue({ sessionId: 5, question: qcmQuestion })
		submitAnswer.mockResolvedValue({
			correct: true,
			expected: 'pomme',
			next: null,
			summary: {
				total: 1,
				firstTryCorrect: 1,
				wrongWords: [],
				xpGained: 140,
				gamification,
			},
		})

		const wrapper = mountQuiz()
		await flushPromises()

		await buttonByText(wrapper, 'pomme').trigger('click')
		await flushPromises()
		await buttonByText(wrapper, 'Suivant').trigger('click')

		const summary = wrapper.find('.quiz-view__summary')
		expect(summary.text()).toContain('Session terminée !')
		expect(summary.text()).toContain('+140 XP')
		expect(summary.text()).toContain('Niveau 3')
		expect(summary.text()).toContain('Explorateur')
		expect(summary.text()).toContain('430 / 450 XP')
		expect(summary.text()).toContain('4 jours d’affilée')
		expect(summary.text()).toContain(mascotMessage('summaryPerfect', 2))
		expect(wrapper.find('.mascot-bubble__parrot').text()).toBe('🦜')
		expect(wrapper.findAll('.quiz-view__confetti-piece')).toHaveLength(12)
	})

	it('renders a dictation question in a daily session without exam labels and completes the summary', async () => {
		createSession.mockResolvedValue({ sessionId: 12, question: dictationQuestion })
		submitAnswer
			.mockResolvedValueOnce({
				correct: false,
				expected: 'chair',
				next: { ...dictationQuestion, index: 2, total: 2 },
			})
			.mockResolvedValueOnce({
				correct: true,
				expected: 'chair',
				next: null,
				summary: {
					total: 1,
					firstTryCorrect: 0,
					wrongWords: [{ wordId: 30, sourceText: 'chair', targetText: 'la chaise' }],
					xpGained: 20,
					gamification,
				},
			})

		const wrapper = mountQuiz()
		await flushPromises()

		expect(createSession).toHaveBeenCalledTimes(1)
		expect(wrapper.find('.quiz-view__exam-header').exists()).toBe(false)
		expect(wrapper.find('.quiz-view__exam-title').exists()).toBe(false)
		expect(wrapper.find('.quiz-view__instruction').text()).toBe('Écoute et écris le mot en anglais.')
		expect(wrapper.find('.quiz-view__prompt').text()).toBe('la chaise')
		expect(wrapper.find('.quiz-view__progress-label').text()).toBe('1 / 10')

		// Auto-listen once, replayable with the button, English word never shown.
		expect(speech.speak).toHaveBeenCalledTimes(1)
		expect(speech.speak).toHaveBeenCalledWith('chair')
		expect(wrapper.html()).not.toContain('chair')
		const listen = wrapper.find('.listen-button')
		expect(listen.exists()).toBe(true)
		expect(listen.attributes('aria-label')).toBe('Écouter le mot')
		await listen.trigger('click')
		expect(speech.speak).toHaveBeenCalledTimes(2)

		const input = wrapper.find('.quiz-view__input')
		expect(input.exists()).toBe(true)
		await input.setValue('chare')
		await buttonByText(wrapper, 'Valider').trigger('click')
		await flushPromises()

		expect(submitAnswer).toHaveBeenCalledWith(12, { wordId: 30, answer: 'chare' })
		const feedback = wrapper.find('.quiz-view__feedback--wrong')
		expect(feedback.text()).toContain('Presque !')
		expect(feedback.text()).toContain('chair')
		expect(feedback.text()).toContain('on reverra ce mot')

		await buttonByText(wrapper, 'Suivant').trigger('click')
		expect(wrapper.find('.quiz-view__retry').exists()).toBe(true)
		expect(wrapper.find('.quiz-view__instruction').text()).toBe('Écoute et écris le mot en anglais.')
		expect(wrapper.find('.quiz-view__prompt').text()).toBe('la chaise')
		expect(speech.speak).toHaveBeenCalledTimes(3)

		await wrapper.find('.quiz-view__input').setValue('chair')
		await buttonByText(wrapper, 'Valider').trigger('click')
		await flushPromises()
		await buttonByText(wrapper, 'Suivant').trigger('click')

		const summary = wrapper.find('.quiz-view__summary')
		expect(summary.exists()).toBe(true)
		expect(summary.text()).toContain('Session terminée !')
		expect(summary.text()).not.toContain('Examen')
		expect(wrapper.find('.quiz-view__exam-panel').exists()).toBe(false)
		expect(summary.text()).toContain('+20 XP')
		expect(summary.text()).toContain('Les mots à revoir')
		expect(summary.text()).toContain('chair')

		await buttonByText(wrapper, 'Retour à l\'accueil').trigger('click')
		expect(pushMock).toHaveBeenCalledWith({ name: 'learn' })
	})

	it('starts an exam through createExam and renders the dictation question without audio hint', async () => {
		createExam.mockResolvedValue(examStart)

		const wrapper = mountQuiz({ examLessonId: 3 })
		await flushPromises()

		expect(createExam).toHaveBeenCalledWith(3)
		expect(createSession).not.toHaveBeenCalled()
		expect(wrapper.find('.quiz-view__exam-title').text()).toBe('Examen — Unit 2 — Food')
		expect(wrapper.find('.quiz-view__exam-goal').text()).toContain('8 / 10')
		expect(wrapper.find('.quiz-view__instruction').text()).toBe('Écris le mot en anglais.')
		expect(wrapper.find('.quiz-view__prompt').text()).toBe('la chaise')
		expect(wrapper.find('.quiz-view__progress-label').text()).toBe('1 / 10')

		// In an exam the English word is neither spoken nor offered before the
		// answer, and it is never displayed.
		expect(speech.speak).not.toHaveBeenCalled()
		expect(wrapper.html()).not.toContain('chair')
		expect(wrapper.text()).not.toContain('chair')
		expect(wrapper.find('.listen-button').exists()).toBe(false)

		const input = wrapper.find('.quiz-view__input')
		expect(input.exists()).toBe(true)
		await input.setValue('chaire')
		submitAnswer.mockResolvedValue({
			correct: false,
			expected: 'chair',
			next: null,
			summary: examSummaryFailed,
		})
		await buttonByText(wrapper, 'Valider').trigger('click')
		await flushPromises()

		expect(submitAnswer).toHaveBeenCalledWith(42, { wordId: 30, answer: 'chaire' })
		const feedback = wrapper.find('.quiz-view__feedback--wrong')
		expect(feedback.text()).toContain('chair')
		expect(feedback.text()).not.toContain('on reverra ce mot')

		// Once the answer is validated the feedback keeps the Écouter hint.
		expect(speech.speak).not.toHaveBeenCalled()
		const listen = feedback.find('.listen-button')
		expect(listen.exists()).toBe(true)
		expect(listen.attributes('aria-label')).toBe('Écouter « chair »')
		await listen.trigger('click')
		expect(speech.speak).toHaveBeenCalledTimes(1)
		expect(speech.speak).toHaveBeenCalledWith('chair')

		await buttonByText(wrapper, 'Suivant').trigger('click')
		expect(wrapper.findAll('.quiz-view__missed .listen-button')).toHaveLength(3)
	})

	it('never offers the Écouter button on an exam question, even EN→FR', async () => {
		createExam.mockResolvedValue({ ...examStart, question: qcmQuestion })

		const wrapper = mountQuiz({ examLessonId: 3 })
		await flushPromises()

		expect(wrapper.find('.quiz-view__prompt').text()).toBe('apple')
		expect(wrapper.find('.quiz-view__question .listen-button').exists()).toBe(false)
		expect(speech.speak).not.toHaveBeenCalled()
	})

	it('keeps the dictation question playable when speech synthesis is unavailable', async () => {
		speech.supported = false
		createExam.mockResolvedValue(examStart)

		const wrapper = mountQuiz({ examLessonId: 3 })
		await flushPromises()

		expect(wrapper.find('.listen-button').exists()).toBe(false)
		expect(speech.speak).not.toHaveBeenCalled()
		expect(wrapper.find('.quiz-view__prompt').text()).toBe('la chaise')
		expect(wrapper.html()).not.toContain('chair')

		const input = wrapper.find('.quiz-view__input')
		expect(input.exists()).toBe(true)
		expect(input.attributes('disabled')).toBeUndefined()
		await input.setValue('chair')
		submitAnswer.mockResolvedValue({
			correct: true,
			expected: 'chair',
			next: null,
			summary: examSummaryPassed,
		})
		await buttonByText(wrapper, 'Valider').trigger('click')
		await flushPromises()

		expect(submitAnswer).toHaveBeenCalledWith(42, { wordId: 30, answer: 'chair' })
	})

	it('shows the passed exam result with the validated badge, rewards and confetti', async () => {
		createExam.mockResolvedValue(examStart)
		submitAnswer.mockResolvedValue({
			correct: true,
			expected: 'chair',
			next: null,
			summary: examSummaryPassed,
		})

		const wrapper = mountQuiz({ examLessonId: 3 })
		await flushPromises()

		await wrapper.find('.quiz-view__input').setValue('chair')
		await buttonByText(wrapper, 'Valider').trigger('click')
		await flushPromises()
		await buttonByText(wrapper, 'Suivant').trigger('click')

		const summary = wrapper.find('.quiz-view__summary')
		expect(summary.text()).toContain('Examen réussi !')
		expect(wrapper.find('.quiz-view__score').text()).toContain('9 / 10')
		expect(wrapper.find('.quiz-view__score').text()).toContain('90 %')
		expect(wrapper.find('.quiz-view__exam-panel--passed').text()).toContain('Leçon validée 🏅')
		expect(wrapper.find('.quiz-view__rewards').text()).toContain('+140 XP')
		expect(wrapper.find('.quiz-view__rewards').text()).toContain('Niveau 4')
		expect(wrapper.find('.quiz-view__rewards').text()).toContain('Aventurier')
		expect(wrapper.find('.quiz-view__rewards').text()).toContain('570 / 700 XP')
		expect(wrapper.find('.quiz-view__rewards').text()).toContain('5 jours d’affilée')
		expect(wrapper.find('.mascot-bubble__text').text()).toBe(mascotMessage('examPassed', 3))
		expect(wrapper.findAll('.quiz-view__confetti-piece')).toHaveLength(12)
		expect(summary.text()).toContain('table')
		expect(summary.text()).toContain('la table')

		await buttonByText(wrapper, 'Retour à Mes leçons').trigger('click')
		expect(pushMock).toHaveBeenCalledWith({ name: 'learn-lessons' })

		await buttonByText(wrapper, 'Accueil').trigger('click')
		expect(pushMock).toHaveBeenCalledWith({ name: 'learn' })
	})

	it('shows the failed exam result with the threshold and the lesson reset message', async () => {
		const typingExam: ExamStart = {
			...examStart,
			question: {
				wordId: 31,
				exercise: 'typing',
				direction: 'fr_en',
				prompt: 'la table',
				index: 1,
				total: 10,
			},
		}
		createExam.mockResolvedValue(typingExam)
		submitAnswer.mockResolvedValue({
			correct: false,
			expected: 'table',
			next: null,
			summary: examSummaryFailed,
		})

		const wrapper = mountQuiz({ examLessonId: 3 })
		await flushPromises()

		await wrapper.find('.quiz-view__input').setValue('tabel')
		await buttonByText(wrapper, 'Valider').trigger('click')
		await flushPromises()

		const feedback = wrapper.find('.quiz-view__feedback--wrong')
		expect(feedback.text()).toContain('Presque !')
		expect(feedback.text()).toContain('table')
		expect(feedback.text()).not.toContain('on reverra ce mot')
		expect(sound.play).not.toHaveBeenCalled()

		await buttonByText(wrapper, 'Suivant').trigger('click')

		const summary = wrapper.find('.quiz-view__summary')
		expect(summary.text()).toContain('Examen terminé')
		expect(wrapper.find('.quiz-view__score').text()).toContain('7 / 10')
		expect(wrapper.find('.quiz-view__score').text()).toContain('70 %')
		const panel = wrapper.find('.quiz-view__exam-panel--failed')
		expect(panel.text()).toContain('Il te faut 8/10, tu as 7/10.')
		expect(panel.find('.quiz-view__exam-retry').text()).toBe(
			'La leçon est remise à zéro : refais ses mots dans ta session, puis repasse l’examen.',
		)
		expect(panel.text()).not.toContain('Réessaie l’examen demain.')
		expect(summary.text()).not.toContain('Leçon validée')
		expect(wrapper.find('.quiz-view__confetti').exists()).toBe(false)
		expect(wrapper.find('.mascot-bubble__text').text()).toBe(mascotMessage('examFailed', 3))
		const missed = wrapper.find('.quiz-view__missed').text()
		expect(missed).toContain('table')
		expect(missed).toContain('chair')
		expect(missed).toContain('door')
	})

	it('congratulates without giving the badge again when the lesson was already validated', async () => {
		createExam.mockResolvedValue(examStart)
		submitAnswer.mockResolvedValue({
			correct: true,
			expected: 'chair',
			next: null,
			summary: {
				...examSummaryPassed,
				exam: { ...examSummaryPassed.exam!, alreadyValidated: true },
			},
		})

		const wrapper = mountQuiz({ examLessonId: 3 })
		await flushPromises()

		await wrapper.find('.quiz-view__input').setValue('chair')
		await buttonByText(wrapper, 'Valider').trigger('click')
		await flushPromises()
		await buttonByText(wrapper, 'Suivant').trigger('click')

		const panel = wrapper.find('.quiz-view__exam-panel--passed')
		expect(panel.text()).toContain('Encore réussi !')
		expect(panel.text()).not.toContain('Leçon validée 🏅')
	})

	it('shows the server refusal when the exam cannot start today', async () => {
		createExam.mockRejectedValue({
			status: 400,
			message: 'Tu as déjà passé cet examen aujourd’hui. Réessaie demain.',
		})

		const wrapper = mountQuiz({ examLessonId: 3 })
		await flushPromises()

		expect(wrapper.find('.quiz-view__error').text()).toBe('Tu as déjà passé cet examen aujourd’hui. Réessaie demain.')

		createExam.mockResolvedValue(examStart)
		await buttonByText(wrapper, 'Réessayer').trigger('click')
		await flushPromises()
		expect(createExam).toHaveBeenCalledTimes(2)
		expect(wrapper.find('.quiz-view__exam-title').exists()).toBe(true)
	})

	it('shows Examen annulé when the exam has no question left', async () => {
		createExam.mockResolvedValue({
			sessionId: 42,
			lessonId: 3,
			lessonTitle: 'Unit 2 — Food',
			question: null,
			exam: { passPercent: 80, required: 0, total: 0 },
		})

		const wrapper = mountQuiz({ examLessonId: 3 })
		await flushPromises()

		expect(wrapper.find('.quiz-view__empty').text()).toBe('Examen annulé')
		await buttonByText(wrapper, 'Retour à Mes leçons').trigger('click')
		expect(pushMock).toHaveBeenCalledWith({ name: 'learn-lessons' })
	})

	it('asks for confirmation before quitting an exam and returns to Mes leçons', async () => {
		createExam.mockResolvedValue(examStart)

		const wrapper = mountQuiz({ examLessonId: 3 })
		await flushPromises()

		await buttonByText(wrapper, 'Quitter').trigger('click')
		const dialog = wrapper.findComponent({ name: 'ConfirmDialog' })
		expect(dialog.props('name')).toBe('Quitter l’examen ?')
		expect(dialog.props('cancelLabel')).toBe('Continuer l’examen')
		await wrapper.find('.stub-confirm__confirm').trigger('click')

		expect(pushMock).toHaveBeenCalledWith({ name: 'learn-lessons' })
		expect(submitAnswer).not.toHaveBeenCalled()
	})

	it('cuts animations, confetti and sound under prefers-reduced-motion', async () => {
		motion.reduced = true
		createExam.mockResolvedValue(examStart)
		submitAnswer.mockResolvedValue({
			correct: true,
			expected: 'chair',
			next: null,
			summary: examSummaryPassed,
		})

		const wrapper = mountQuiz({ examLessonId: 3 })
		await flushPromises()

		// Exam dictation gives no audio hint on the question; the feedback's
		// Écouter button stays available, without automatic playback.
		expect(speech.speak).not.toHaveBeenCalled()

		await wrapper.find('.quiz-view__input').setValue('chair')
		await buttonByText(wrapper, 'Valider').trigger('click')
		await flushPromises()

		expect(wrapper.find('.quiz-view__feedback .listen-button').exists()).toBe(true)
		expect(speech.speak).not.toHaveBeenCalled()
		expect(wrapper.find('.quiz-view__feedback--pop').exists()).toBe(false)
		expect(sound.play).not.toHaveBeenCalled()

		await buttonByText(wrapper, 'Suivant').trigger('click')

		expect(wrapper.find('.quiz-view__confetti').exists()).toBe(false)
		expect(wrapper.find('.quiz-view__exam-panel--passed').exists()).toBe(true)
	})
})
