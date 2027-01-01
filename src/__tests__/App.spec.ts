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
vi.mock('@nextcloud/vue/components/NcAppContent', () => ({
	default: {
		name: 'NcAppContent',
		template: '<div class="stub-app-content"><slot /></div>',
	},
}))

import App from '@/App.vue'

describe('App', () => {
	it('renders the Glossarium placeholder', () => {
		const wrapper = mount(App)
		expect(wrapper.find('h1').text()).toBe('Glossarium')
	})
})
