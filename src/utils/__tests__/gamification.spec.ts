/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { describe, expect, it } from 'vitest'
import { levelPercent, streakText, xpProgressLabel } from '@/utils/gamification'

describe('gamification display helpers', () => {
	it('computes the level bar percentage between level thresholds', () => {
		expect(levelPercent({ xp: 250, levelMinXp: 250, nextLevelXp: 450 })).toBe(0)
		expect(levelPercent({ xp: 430, levelMinXp: 250, nextLevelXp: 450 })).toBe(90)
		expect(levelPercent({ xp: 450, levelMinXp: 250, nextLevelXp: 450 })).toBe(100)
		expect(levelPercent({ xp: 200, levelMinXp: 250, nextLevelXp: 450 })).toBe(0)
		expect(levelPercent({ xp: 9999, levelMinXp: 5000, nextLevelXp: null })).toBe(100)
	})

	it('formats the XP progression towards the next level', () => {
		expect(xpProgressLabel({ xp: 430, levelMinXp: 250, nextLevelXp: 450 })).toBe('430 / 450 XP')
		expect(xpProgressLabel({ xp: 5200, levelMinXp: 5000, nextLevelXp: null }))
			.toBe('5200 XP — niveau max !')
	})

	it('formats the streak in French', () => {
		expect(streakText(0)).toBe('Pas encore de série : fais ta session aujourd’hui !')
		expect(streakText(1)).toBe('1 jour d’affilée')
		expect(streakText(4)).toBe('4 jours d’affilée')
	})
})
