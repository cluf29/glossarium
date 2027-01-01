/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { HomeSummary, SessionState } from '@/types/api'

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
})
