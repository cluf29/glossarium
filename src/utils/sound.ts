/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Short success "ding" synthesized with the Web Audio API: two oscillators,
 * about 120 ms, no audio file and no network request. The mute preference
 * lives in localStorage (`glossarium-sound`, sound enabled by default) and
 * everything stays silent under prefers-reduced-motion.
 */

import { prefersReducedMotion } from '@/utils/motion'

export const SOUND_STORAGE_KEY = 'glossarium-sound'

type AudioContextConstructor = new () => AudioContext

let audioContext: AudioContext | null = null

function readPreference(): string | null {
	if (typeof window === 'undefined') {
		return null
	}
	try {
		return window.localStorage.getItem(SOUND_STORAGE_KEY)
	} catch {
		return null
	}
}

export function isSoundEnabled(): boolean {
	if (prefersReducedMotion()) {
		return false
	}
	return readPreference() !== 'off'
}

export function setSoundEnabled(enabled: boolean): void {
	if (typeof window === 'undefined') {
		return
	}
	try {
		window.localStorage.setItem(SOUND_STORAGE_KEY, enabled ? 'on' : 'off')
	} catch {
		// Storage unavailable: the in-memory default applies for this page.
	}
}

export function toggleSound(): boolean {
	if (prefersReducedMotion()) {
		return false
	}
	const next = !isSoundEnabled()
	setSoundEnabled(next)
	return next
}

function audioContextConstructor(): AudioContextConstructor | null {
	if (typeof window === 'undefined') {
		return null
	}
	const candidate = window as unknown as {
		AudioContext?: AudioContextConstructor
		webkitAudioContext?: AudioContextConstructor
	}
	const ctor = candidate.AudioContext ?? candidate.webkitAudioContext
	return typeof ctor === 'function' ? ctor : null
}

function getAudioContext(): AudioContext | null {
	const Ctor = audioContextConstructor()
	if (Ctor === null) {
		return null
	}
	if (audioContext === null || audioContext.state === 'closed') {
		try {
			audioContext = new Ctor()
		} catch {
			return null
		}
	}
	return audioContext
}

export function playSuccessSound(): boolean {
	if (!isSoundEnabled()) {
		return false
	}
	const context = getAudioContext()
	if (context === null) {
		return false
	}
	try {
		if (context.state === 'suspended' && typeof context.resume === 'function') {
			void context.resume()
		}
		const start = context.currentTime
		const gain = context.createGain()
		gain.gain.setValueAtTime(0.0001, start)
		gain.gain.exponentialRampToValueAtTime(0.08, start + 0.01)
		gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.12)
		gain.connect(context.destination)
		const notes = [
			{ frequency: 880, offset: 0, duration: 0.1 },
			{ frequency: 1318.5, offset: 0.06, duration: 0.12 },
		]
		for (const note of notes) {
			const oscillator = context.createOscillator()
			oscillator.type = 'square'
			oscillator.frequency.setValueAtTime(note.frequency, start + note.offset)
			oscillator.connect(gain)
			oscillator.start(start + note.offset)
			oscillator.stop(start + note.offset + note.duration)
		}
		return true
	} catch {
		return false
	}
}
