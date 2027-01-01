/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import type { GamificationSnapshot } from '@/types/api'

import GamificationHeader from '@/components/GamificationHeader.vue'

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
		{ id: 'streak-3', title: '3 jours d’affilée', emoji: '🔥', unlocked: true },
		{ id: 'streak-30', title: 'Un mois d’affilée', emoji: '🏆', unlocked: false },
	],
}

describe('GamificationHeader', () => {
	beforeEach(() => {
		window.localStorage.clear()
	})

	it('shows the level, level name, XP bar, streak and badges', () => {
		const wrapper = mount(GamificationHeader, { props: { gamification } })

		expect(wrapper.find('.level-bar__level').text()).toBe('Niveau 3')
		expect(wrapper.find('.level-bar__name').text()).toBe('Explorateur')
		expect(wrapper.find('.level-bar__xp').text()).toBe('430 / 450 XP')

		const bar = wrapper.find('.level-bar__track')
		expect(bar.attributes('role')).toBe('progressbar')
		expect(bar.attributes('aria-valuemin')).toBe('0')
		expect(bar.attributes('aria-valuemax')).toBe('100')
		expect(bar.attributes('aria-valuenow')).toBe('90')
		expect(bar.attributes('aria-label')).toBe('Progression du niveau : 430 XP')

		expect(wrapper.find('.gamification-header__streak').text()).toContain('🔥')
		expect(wrapper.find('.gamification-header__streak').text()).toContain('4 jours d’affilée')

		const badges = wrapper.findAll('.badge-chip')
		expect(badges).toHaveLength(3)
		expect(wrapper.findAll('.badge-chip--unlocked')).toHaveLength(2)
		expect(wrapper.findAll('.badge-chip--locked')).toHaveLength(1)
		expect(wrapper.find('.badge-chip--locked').text()).toBe('🏆Un mois d’affilée')
		expect(wrapper.find('.badge-chip--locked').attributes('aria-label')).toBe('Badge verrouillé : Un mois d’affilée')
		expect(wrapper.find('.badge-chip--unlocked').attributes('aria-label')).toBe('Badge débloqué : Première session')
	})

	it('toggles the sound preference from the header', async () => {
		const wrapper = mount(GamificationHeader, { props: { gamification } })

		const toggle = wrapper.find('.sound-toggle')
		expect(toggle.text()).toBe('Son activé')
		expect(toggle.attributes('aria-pressed')).toBe('true')

		await toggle.trigger('click')
		expect(toggle.text()).toBe('Son coupé')
		expect(toggle.attributes('aria-pressed')).toBe('false')
		expect(window.localStorage.getItem('glossarium-sound')).toBe('off')

		await toggle.trigger('click')
		expect(toggle.text()).toBe('Son activé')
		expect(window.localStorage.getItem('glossarium-sound')).toBe('on')
	})
})
