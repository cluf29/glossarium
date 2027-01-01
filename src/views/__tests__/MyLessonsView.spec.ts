/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { ProgressSummary } from '@/types/api'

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
	})

	it('shows the server error when progress cannot be loaded', async () => {
		getProgress.mockRejectedValue({ status: 500, message: 'Erreur serveur' })

		const wrapper = mountView()
		await flushPromises()

		expect(wrapper.find('.my-lessons__error').text()).toBe('Erreur serveur')
	})
})
