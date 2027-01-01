/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { describe, expect, it } from 'vitest'
import {
	correctMessage,
	correctMessages,
	mascotMessage,
	mascotMessages,
	pickMessage,
	streakCheer,
	wrongMessage,
	type MascotMood,
} from '@/utils/encouragements'

describe('encouragements', () => {
	it('rotates the four correct messages deterministically on the seed', () => {
		expect(correctMessages()).toEqual(['Bravo !', 'Super !', 'Excellent !', 'Tu gères !'])
		expect(correctMessage(0)).toBe('Bravo !')
		expect(correctMessage(1)).toBe('Super !')
		expect(correctMessage(2)).toBe('Excellent !')
		expect(correctMessage(3)).toBe('Tu gères !')
		expect(correctMessage(10)).toBe('Excellent !')
		expect(correctMessage(11)).toBe(correctMessage(3))
	})

	it('handles negative and non-finite seeds without crashing', () => {
		expect(correctMessage(-1)).toBe('Super !')
		expect(correctMessage(Number.NaN)).toBe('Bravo !')
		expect(pickMessage([], 3)).toBe('')
	})

	it('never uses a negative word on a miss', () => {
		expect(wrongMessage()).toBe('Presque !')
	})

	it('gives a deterministic, non-empty mascot phrase for every mood', () => {
		const moods: MascotMood[] = [
			'home',
			'session',
			'correct',
			'wrong',
			'summaryPerfect',
			'summaryNormal',
			'examPassed',
			'examFailed',
		]
		for (const mood of moods) {
			const messages = mascotMessages(mood)
			expect(messages.length).toBeGreaterThan(0)
			expect(mascotMessage(mood, 0)).toBe(messages[0])
			expect(mascotMessage(mood, messages.length)).toBe(messages[0])
			expect(mascotMessage(mood, 1)).toBe(messages[1 % messages.length])
		}
		expect(mascotMessage('examPassed', 0)).toContain('Examen réussi')
		expect(mascotMessage('examFailed', 0)).toContain('demain')
	})

	it('cheers the current streak with the day count', () => {
		expect(streakCheer(0)).toContain('Chaque jour compte')
		expect(streakCheer(1)).toContain('Chaque jour compte')
		expect(streakCheer(4)).toBe('4 jours d’affilée ! Coco est fier de toi.')
	})
})
