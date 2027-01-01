/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { LessonRole, LessonSummary } from '@/types/api'

const listLessons = vi.fn<() => Promise<LessonSummary[]>>()

vi.mock('@/api/client', () => ({
	listLessons: () => listLessons(),
}))

vi.mock('@nextcloud/vue/components/NcContent', () => ({
	default: {
		name: 'NcContent',
		template: '<div class="stub-content"><slot /></div>',
	},
}))
vi.mock('@nextcloud/vue/components/NcAppNavigation', () => ({
	default: {
		name: 'NcAppNavigation',
		template: '<nav class="stub-nav"><slot /></nav>',
	},
}))
vi.mock('@nextcloud/vue/components/NcAppNavigationItem', () => ({
	default: {
		name: 'NcAppNavigationItem',
		props: ['name', 'to'],
		template: '<div class="stub-nav-item">{{ name }}</div>',
	},
}))
vi.mock('@nextcloud/vue/components/NcAppContent', () => ({
	default: {
		name: 'NcAppContent',
		template: '<div class="stub-app-content"><slot /></div>',
	},
}))

import App from '@/App.vue'

function makeLesson(role: LessonRole): LessonSummary {
	return {
		id: 1,
		ownerUserId: 'parent',
		title: 'Unit 1',
		description: null,
		sourceLang: 'en',
		targetLang: 'fr',
		sortOrder: 0,
		createdAt: null,
		updatedAt: null,
		role,
		wordCount: 3,
	}
}

function mountApp() {
	return mount(App, {
		global: {
			stubs: {
				RouterView: { template: '<div class="stub-router-view" />' },
			},
		},
	})
}

describe('App', () => {
	beforeEach(() => {
		listLessons.mockReset()
		listLessons.mockResolvedValue([])
	})

	it('renders both tabs for a user who owns lessons', async () => {
		listLessons.mockResolvedValue([makeLesson('owner')])

		const wrapper = mountApp()
		await flushPromises()

		const items = wrapper.findAll('.stub-nav-item').map(item => item.text())
		expect(items).toEqual(['Apprendre', 'Leçons'])
	})

	it('hides the management tab for a shared-only learner account', async () => {
		listLessons.mockResolvedValue([makeLesson('shared')])

		const wrapper = mountApp()
		await flushPromises()

		const items = wrapper.findAll('.stub-nav-item').map(item => item.text())
		expect(items).toEqual(['Apprendre'])
	})

	it('hides the management tab when the user has no lesson or the API fails', async () => {
		listLessons.mockRejectedValue({ status: 500, message: 'Erreur' })

		const wrapper = mountApp()
		await flushPromises()

		const items = wrapper.findAll('.stub-nav-item').map(item => item.text())
		expect(items).toEqual(['Apprendre'])
	})
})
