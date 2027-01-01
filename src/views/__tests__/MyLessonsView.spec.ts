/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { LessonExamStatus, LessonProgress, ProgressSummary } from '@/types/api'

const getProgress = vi.fn<() => Promise<ProgressSummary>>()

vi.mock('@/api/client', () => ({
	getProgress: () => getProgress(),
}))

import MyLessonsView from '@/views/MyLessonsView.vue'

const RouterLinkStub = {
	name: 'RouterLink',
	props: ['to'],
	template: '<a class="stub-router-link"><slot /></a>',
}

function mountView() {
	return mount(MyLessonsView, {
		global: { stubs: { RouterLink: RouterLinkStub } },
	})
}

function examStatus(overrides: Partial<LessonExamStatus> = {}): LessonExamStatus {
	return {
		unlocked: false,
		locked: false,
		open: false,
		validated: false,
		validatedAt: null,
		attempts: 0,
		lastPercent: null,
		lastAttemptAt: null,
		bestPercent: null,
		canRetry: false,
		retryFrom: null,
		required: 0,
		passPercent: 80,
		...overrides,
	}
}

function makeLesson(
	lessonId: number,
	title: string,
	seen: number,
	exam: LessonExamStatus,
): LessonProgress {
	return {
		lessonId,
		title,
		role: 'shared',
		total: 10,
		seen,
		dueToday: 0,
		mastered: 0,
		byBox: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 },
		exam,
	}
}

function makeProgress(lessons: LessonProgress[]): ProgressSummary {
	return {
		lessons,
		totals: {
			total: lessons.reduce((sum, lesson) => sum + lesson.total, 0),
			seen: lessons.reduce((sum, lesson) => sum + lesson.seen, 0),
			dueToday: 0,
			mastered: 0,
			byBox: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 },
		},
	}
}

describe('MyLessonsView', () => {
	beforeEach(() => {
		getProgress.mockReset()
	})

	it('lists lessons in order, highlights the current one and shows progress', async () => {
		getProgress.mockResolvedValue({
			lessons: [
				{
					lessonId: 1,
					title: 'Unit 1 — School subjects',
					role: 'shared',
					total: 12,
					seen: 4,
					dueToday: 3,
					mastered: 1,
					byBox: { 1: 3, 2: 1, 3: 0, 4: 0, 5: 0 },
				},
				{
					lessonId: 2,
					title: 'Unit 2 — Food',
					role: 'shared',
					total: 10,
					seen: 0,
					dueToday: 0,
					mastered: 0,
					byBox: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 },
				},
				{
					lessonId: 3,
					title: 'Unit 0 — Basics',
					role: 'shared',
					total: 5,
					seen: 5,
					dueToday: 0,
					mastered: 5,
					byBox: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 5 },
				},
			],
			totals: {
				total: 27,
				seen: 9,
				dueToday: 3,
				mastered: 6,
				byBox: { 1: 3, 2: 1, 3: 0, 4: 0, 5: 5 },
			},
		})

		const wrapper = mountView()
		await flushPromises()

		expect(getProgress).toHaveBeenCalledTimes(1)
		const items = wrapper.findAll('.my-lessons__item')
		expect(items).toHaveLength(3)
		expect(items[0].text()).toContain('Unit 1 — School subjects')
		expect(items[0].text()).toContain('4 / 12 mots vus')
		expect(items[0].text()).toContain('3 mots à revoir aujourd’hui')
		expect(items[0].classes()).toContain('my-lessons__item--current')
		expect(items[0].find('.my-lessons__current').text()).toBe('En cours')
		expect(items[1].classes()).not.toContain('my-lessons__item--current')
		expect(items[1].text()).toContain('Rien à revoir aujourd’hui')
		expect(items[1].find('.my-lessons__current').exists()).toBe(false)
		expect(items[0].find('.my-lessons__exam').exists()).toBe(false)
		expect(wrapper.find('.my-lessons__validated-count').text()).toBe('0 / 3 leçons validées')
	})

	it('shows the exam state per lesson and counts validated lessons', async () => {
		getProgress.mockResolvedValue(makeProgress([
			makeLesson(1, 'Unit 1 — Ready', 10, examStatus({
				unlocked: true,
				canRetry: true,
				required: 8,
			})),
			makeLesson(2, 'Unit 2 — Locked', 4, examStatus({ unlocked: false, required: 8 })),
			makeLesson(3, 'Unit 3 — Validated', 10, examStatus({
				unlocked: true,
				validated: true,
				validatedAt: '2027-01-08T12:00:00+00:00',
				canRetry: true,
				attempts: 2,
				bestPercent: 100,
				lastPercent: 90,
				required: 8,
			})),
			makeLesson(4, 'Unit 4 — Failed today', 10, examStatus({
				unlocked: true,
				canRetry: false,
				retryFrom: '2027-01-02',
				attempts: 1,
				bestPercent: 60,
				lastPercent: 60,
				required: 8,
			})),
			makeLesson(5, 'Unit 5 — Open exam', 10, examStatus({
				unlocked: true,
				open: true,
				canRetry: true,
				required: 8,
			})),
		]))

		const wrapper = mountView()
		await flushPromises()

		expect(wrapper.find('.my-lessons__validated-count').text()).toBe('1 / 5 leçons validées')
		const items = wrapper.findAll('.my-lessons__item')

		// 1: unlocked and available -> Examen link
		expect(items[0].find('.my-lessons__exam').text()).toContain('Examen')
		const readyLinks = wrapper.findAllComponents(RouterLinkStub)
			.filter(link => link.text() === 'Examen')
		expect(readyLinks).toHaveLength(1)
		expect(readyLinks[0].props('to')).toEqual({ name: 'exam', params: { lessonId: 1 } })

		// 2: locked -> hint only, no action
		expect(items[1].find('.my-lessons__exam').text()).toContain('Découvre tous les mots d’abord')
		expect(items[1].find('.my-lessons__exam-button').exists()).toBe(false)

		// 3: validated -> badge, date, best score and retake link
		const validated = items[2].find('.my-lessons__exam')
		expect(validated.find('.my-lessons__exam-validated').text()).toBe('Validée 🏅')
		expect(validated.text()).toContain('08.01.2027')
		expect(validated.text()).toContain('Meilleur score : 100 %')
		expect(validated.text()).toContain('Refaire l’examen')
		const retakeLinks = wrapper.findAllComponents(RouterLinkStub)
			.filter(link => link.text() === 'Refaire l’examen')
		expect(retakeLinks).toHaveLength(1)
		expect(retakeLinks[0].props('to')).toEqual({ name: 'exam', params: { lessonId: 3 } })

		// 4: failed today -> disabled button and retry date
		const blocked = items[3].find('.my-lessons__exam')
		const retryButton = blocked.find('.my-lessons__exam-button--blocked')
		expect(retryButton.text()).toBe('Réessayer demain')
		expect(retryButton.attributes('disabled')).toBeDefined()
		expect(blocked.text()).toContain('Disponible le 02.01.2027')
		expect(blocked.find('a').exists()).toBe(false)

		// 5: open exam -> continue link
		const open = items[4].find('.my-lessons__exam')
		expect(open.text()).toContain('Continuer l’examen')
		const openLinks = wrapper.findAllComponents(RouterLinkStub)
			.filter(link => link.text() === 'Continuer l’examen')
		expect(openLinks).toHaveLength(1)
		expect(openLinks[0].props('to')).toEqual({ name: 'exam', params: { lessonId: 5 } })
	})

	it('shows the previous-exam lock distinctly and keeps the locked exam not clickable', async () => {
		getProgress.mockResolvedValue(makeProgress([
			makeLesson(1, 'Unit 1 — Gate', 10, examStatus({
				unlocked: true,
				canRetry: true,
				required: 8,
			})),
			makeLesson(2, 'Unit 2 — Locked by path', 10, examStatus({
				unlocked: true,
				locked: true,
				canRetry: false,
				required: 8,
			})),
			makeLesson(3, 'Unit 3 — Words first', 4, examStatus({
				unlocked: false,
				required: 8,
			})),
		]))

		const wrapper = mountView()
		await flushPromises()

		const items = wrapper.findAll('.my-lessons__item')

		const gateLocked = items[1].find('.my-lessons__exam')
		expect(gateLocked.text()).toContain('Réussis d’abord l’examen de la leçon précédente')
		expect(gateLocked.text()).not.toContain('Découvre tous les mots d’abord')
		expect(gateLocked.find('a').exists()).toBe(false)
		expect(gateLocked.find('button').exists()).toBe(false)
		expect(gateLocked.find('.my-lessons__exam-button').exists()).toBe(false)

		const wordsFirst = items[2].find('.my-lessons__exam')
		expect(wordsFirst.text()).toContain('Découvre tous les mots d’abord')
		expect(wordsFirst.find('a').exists()).toBe(false)
	})

	it('does not highlight a lesson locked by the exam gate as the current one', async () => {
		getProgress.mockResolvedValue(makeProgress([
			makeLesson(1, 'Unit 1 — Gate', 10, examStatus({
				unlocked: true,
				canRetry: true,
				required: 8,
			})),
			makeLesson(2, 'Unit 2 — Locked by path', 0, examStatus({
				unlocked: false,
				locked: true,
				required: 8,
			})),
		]))

		const wrapper = mountView()
		await flushPromises()

		const items = wrapper.findAll('.my-lessons__item')
		expect(items[0].classes()).not.toContain('my-lessons__item--current')
		expect(items[1].classes()).not.toContain('my-lessons__item--current')
		expect(items[1].find('.my-lessons__current').exists()).toBe(false)
	})

	it('shows the server error when progress cannot be loaded', async () => {
		getProgress.mockRejectedValue({ status: 500, message: 'Erreur serveur' })

		const wrapper = mountView()
		await flushPromises()

		expect(wrapper.find('.my-lessons__error').text()).toBe('Erreur serveur')
	})
})
