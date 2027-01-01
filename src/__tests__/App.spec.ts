/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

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

describe('App', () => {
	it('renders the Apprendre and Leçons navigation tabs', () => {
		const wrapper = mount(App, {
			global: {
				stubs: {
					RouterView: { template: '<div class="stub-router-view" />' },
				},
			},
		})
		const items = wrapper.findAll('.stub-nav-item').map(item => item.text())
		expect(items).toEqual(['Apprendre', 'Leçons'])
	})
})
