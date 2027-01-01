/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'

import MascotBubble from '@/components/MascotBubble.vue'

describe('MascotBubble', () => {
	it('renders Coco the parrot and the message', () => {
		const wrapper = mount(MascotBubble, { props: { message: 'Salut ! Prêt à apprendre des mots avec moi ?' } })

		const parrot = wrapper.find('.mascot-bubble__parrot')
		expect(parrot.text()).toBe('🦜')
		expect(parrot.attributes('role')).toBe('img')
		expect(parrot.attributes('aria-label')).toBe('Coco le perroquet')
		expect(wrapper.find('.mascot-bubble__text').text()).toBe('Salut ! Prêt à apprendre des mots avec moi ?')
		expect(wrapper.classes()).toContain('mascot-bubble--home')
	})

	it('carries the mood as a modifier class', () => {
		const wrapper = mount(MascotBubble, {
			props: { message: 'Examen réussi ! Tu peux être fier de toi.', mood: 'examPassed' },
		})

		expect(wrapper.classes()).toContain('mascot-bubble--examPassed')
	})
})
