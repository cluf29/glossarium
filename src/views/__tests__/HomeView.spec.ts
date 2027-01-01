/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { GamificationSnapshot, HomeSummary, SessionState } from '@/types/api'
import { streakCheer } from '@/utils/encouragements'

const getHome = vi.fn<() => Promise<HomeSummary>>()

vi.mock('@/api/client', () => ({
	getHome: () => getHome(),
}))

import HomeView from '@/views/HomeView.vue'

const RouterLinkStub = {
	name: 'RouterLink',
	props: ['to'],
	template: '<a class="stub-router-link"><slot /></a>',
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

function makeHome(overrides: Partial<HomeSummary> = {}): HomeSummary {
	return {
		dueToday: 3,
		newAvailable: 4,
		currentLesson: {
			id: 2,
			title: 'Unit 1 — School subjects',
			role: 'shared',
			seen: 4,
			total: 12,
		},
		totals: {
			lessons: 2,
			words: 30,
			seen: 10,
			dueToday: 3,
			mastered: 2,
			byBox: { 1: 4, 2: 3, 3: 1, 4: 0, 5: 2 },
		},
		openSession: null,
		upToDate: false,
		...overrides,
	}
}

const openSession: SessionState = {
	sessionId: 12,
	finished: false,
	question: null,
	index: 2,
	total: 6,
}

function mountHome() {
	return mount(HomeView, {
		global: { stubs: { RouterLink: RouterLinkStub } },
	})
}

describe('HomeView', () => {
	beforeEach(() => {
		getHome.mockReset()
	})

	it('shows today counters, current lesson progress and the start button', async () => {
		getHome.mockResolvedValue(makeHome())

		const wrapper = mountHome()
		await flushPromises()

		expect(getHome).toHaveBeenCalledTimes(1)
		expect(wrapper.find('.home-view__count--due').text()).toContain('3')
		expect(wrapper.find('.home-view__count--due').text()).toContain('mots à réviser')
		expect(wrapper.find('.home-view__count--new').text()).toContain('4')
		expect(wrapper.find('.home-view__count--new').text()).toContain('nouveaux mots')
		expect(wrapper.find('.home-view__lesson').text()).toContain('Unit 1 — School subjects')
		expect(wrapper.find('.home-view__lesson').text()).toContain('4 / 12')
		expect(wrapper.find('.home-view__start').text()).toBe('Commencer')
		expect(wrapper.text()).toContain('Mes leçons')
		expect(wrapper.text()).toContain('Mes mots')
	})

	it('shows Continuer when a session is open', async () => {
		getHome.mockResolvedValue(makeHome({ openSession }))

		const wrapper = mountHome()
		await flushPromises()

		expect(wrapper.find('.home-view__start').text()).toBe('Continuer')
	})

	it('shows the up-to-date message when nothing is left to do', async () => {
		getHome.mockResolvedValue(makeHome({
			dueToday: 0,
			newAvailable: 0,
			currentLesson: null,
			upToDate: true,
		}))

		const wrapper = mountHome()
		await flushPromises()

		expect(wrapper.find('.home-view__up-to-date').text()).toBe('Tout est à jour. À demain !')
		expect(wrapper.find('.home-view__start').exists()).toBe(false)
		expect(wrapper.text()).toContain('Mes leçons')
		expect(wrapper.text()).toContain('Mes mots')
	})

	it('shows the server error when the home cannot be loaded', async () => {
		getHome.mockRejectedValue({ status: 500, message: 'Erreur serveur' })

		const wrapper = mountHome()
		await flushPromises()

		expect(wrapper.find('.home-view__error').text()).toBe('Erreur serveur')
	})

	it('shows the mascot, level bar, streak and badges from the gamification snapshot', async () => {
		getHome.mockResolvedValue(makeHome({ gamification }))

		const wrapper = mountHome()
		await flushPromises()

		expect(wrapper.find('.mascot-bubble__parrot').text()).toBe('🦜')
		expect(wrapper.find('.mascot-bubble__text').text()).toBe(streakCheer(4))

		const header = wrapper.find('.gamification-header')
		expect(header.exists()).toBe(true)
		expect(header.text()).toContain('Niveau 3')
		expect(header.text()).toContain('Explorateur')
		expect(header.text()).toContain('430 / 450 XP')
		expect(header.text()).toContain('4 jours d’affilée')
		expect(header.find('.sound-toggle').exists()).toBe(true)

		const badges = wrapper.findAll('.badge-chip')
		expect(badges).toHaveLength(2)
		expect(wrapper.find('.badge-chip--unlocked').text()).toContain('Première session')
		expect(wrapper.find('.badge-chip--locked').text()).toContain('Une semaine d’affilée')

		const bar = wrapper.find('.level-bar__track')
		expect(bar.attributes('role')).toBe('progressbar')
		expect(bar.attributes('aria-valuenow')).toBe('90')
	})

	it('shows the Examen prêt card and links to the exam route', async () => {
		getHome.mockResolvedValue(makeHome({
			gamification,
			examReady: { lessonId: 3, title: 'Unit 2 — Food', open: false },
		}))

		const wrapper = mountHome()
		await flushPromises()

		const card = wrapper.find('.home-view__exam-card')
		expect(card.exists()).toBe(true)
		expect(card.text()).toContain('Examen prêt')
		expect(card.text()).toContain('Unit 2 — Food')
		const action = card.find('.home-view__exam-action')
		expect(action.text()).toBe('Passer l’examen')

		const links = wrapper.findAllComponents(RouterLinkStub)
		const examLink = links.find(link => link.text() === 'Passer l’examen')
		expect(examLink?.props('to')).toEqual({ name: 'exam', params: { lessonId: 3 } })
	})

	it('shows the exam gate message and keeps the Examen prêt card as the action when retry is possible', async () => {
		getHome.mockResolvedValue(makeHome({
			gamification,
			dueToday: 0,
			newAvailable: 0,
			currentLesson: null,
			upToDate: true,
			gate: {
				lessonId: 1,
				title: 'Unit 1 — School subjects',
				open: false,
				canRetry: true,
				retryFrom: null,
			},
			examReady: { lessonId: 1, title: 'Unit 1 — School subjects', open: false },
		}))

		const wrapper = mountHome()
		await flushPromises()

		expect(wrapper.find('.home-view__up-to-date').exists()).toBe(false)
		expect(wrapper.find('.home-view__gate-message').text()).toBe(
			'Réussis l’examen de “Unit 1 — School subjects” pour débloquer la leçon suivante',
		)
		expect(wrapper.find('.home-view__gate-hint').exists()).toBe(false)
		const linkTexts = wrapper.findAllComponents(RouterLinkStub).map(link => link.text())
		expect(linkTexts).not.toContain('Commencer')

		const card = wrapper.find('.home-view__exam-card')
		expect(card.exists()).toBe(true)
		expect(card.find('.home-view__exam-action').text()).toBe('Passer l’examen')
	})

	it('shows Examen à retenter demain with its date and no action when the gate cannot be retried today', async () => {
		getHome.mockResolvedValue(makeHome({
			gamification,
			dueToday: 0,
			newAvailable: 0,
			currentLesson: null,
			upToDate: true,
			gate: {
				lessonId: 1,
				title: 'Unit 1 — School subjects',
				open: false,
				canRetry: false,
				retryFrom: '2027-01-16',
			},
			examReady: null,
		}))

		const wrapper = mountHome()
		await flushPromises()

		expect(wrapper.find('.home-view__up-to-date').exists()).toBe(false)
		expect(wrapper.find('.home-view__gate').classes()).toContain('home-view__gate--waiting')
		expect(wrapper.find('.home-view__gate-message').text()).toBe('Examen à retenter demain')
		expect(wrapper.find('.home-view__gate-hint').text()).toBe('Disponible le 16.01.2027')
		expect(wrapper.find('.home-view__exam-card').exists()).toBe(false)
		const linkTexts = wrapper.findAllComponents(RouterLinkStub).map(link => link.text())
		expect(linkTexts).not.toContain('Commencer')
	})

	it('keeps the due revision counters visible when the exam gate is closed', async () => {
		getHome.mockResolvedValue(makeHome({
			dueToday: 3,
			newAvailable: 0,
			currentLesson: null,
			upToDate: false,
			gate: {
				lessonId: 1,
				title: 'Unit 1 — School subjects',
				open: false,
				canRetry: true,
				retryFrom: null,
			},
			examReady: { lessonId: 1, title: 'Unit 1 — School subjects', open: false },
		}))

		const wrapper = mountHome()
		await flushPromises()

		expect(wrapper.find('.home-view__count--due').text()).toContain('3')
		expect(wrapper.find('.home-view__count--due').text()).toContain('mots à réviser')
		expect(wrapper.find('.home-view__count--new').text()).toContain('0')
		expect(wrapper.find('.home-view__count--new').text()).toContain('nouveaux mots')
		expect(wrapper.find('.home-view__gate-message').text()).toContain('Réussis l’examen')
		expect(wrapper.find('.home-view__up-to-date').exists()).toBe(false)
		const linkTexts = wrapper.findAllComponents(RouterLinkStub).map(link => link.text())
		// La révision reste possible même quand le verrou d'examen est fermé.
		expect(linkTexts).toContain('Commencer')
	})

	it('hides the Commencer button when the exam gate is closed and nothing is due', async () => {
		getHome.mockResolvedValue(makeHome({
			dueToday: 0,
			newAvailable: 0,
			currentLesson: null,
			upToDate: true,
			gate: {
				lessonId: 1,
				title: 'Unit 1 — School subjects',
				open: false,
				canRetry: true,
				retryFrom: null,
			},
			examReady: { lessonId: 1, title: 'Unit 1 — School subjects', open: false },
		}))

		const wrapper = mountHome()
		await flushPromises()

		const linkTexts = wrapper.findAllComponents(RouterLinkStub).map(link => link.text())
		expect(linkTexts).not.toContain('Commencer')
		expect(wrapper.find('.home-view__gate-message').text()).toContain('Réussis l’examen')
	})

	it('keeps the Continuer button for an already open session when the exam gate is closed', async () => {
		getHome.mockResolvedValue(makeHome({
			openSession,
			newAvailable: 0,
			gate: {
				lessonId: 1,
				title: 'Unit 1 — School subjects',
				open: false,
				canRetry: true,
				retryFrom: null,
			},
		}))

		const wrapper = mountHome()
		await flushPromises()

		const linkTexts = wrapper.findAllComponents(RouterLinkStub).map(link => link.text())
		expect(linkTexts).toContain('Continuer')
		expect(linkTexts).not.toContain('Commencer')
		expect(wrapper.find('.home-view__gate-message').text()).toContain('Réussis l’examen')
	})

	it('shows Continuer l’examen when the ready exam is already open and hides the card otherwise', async () => {
		getHome.mockResolvedValue(makeHome({
			gamification,
			examReady: { lessonId: 3, title: 'Unit 2 — Food', open: true },
		}))

		const wrapper = mountHome()
		await flushPromises()

		expect(wrapper.find('.home-view__exam-action').text()).toBe('Continuer l’examen')

		getHome.mockResolvedValue(makeHome({
			gamification,
			examReady: null,
			dueToday: 0,
			newAvailable: 0,
			currentLesson: null,
			upToDate: true,
		}))

		const other = mountHome()
		await flushPromises()

		expect(other.find('.home-view__exam-card').exists()).toBe(false)
		expect(other.find('.home-view__up-to-date').text()).toBe('Tout est à jour. À demain !')
		expect(other.find('.gamification-header').exists()).toBe(true)
	})
})
