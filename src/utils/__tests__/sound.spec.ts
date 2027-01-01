/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const originalMatchMedia = window.matchMedia
type WindowWithAudio = Window & { AudioContext?: unknown, webkitAudioContext?: unknown }
const audioWindow = window as unknown as WindowWithAudio
const originalAudioContext = audioWindow.AudioContext
const originalWebkitAudioContext = audioWindow.webkitAudioContext

interface FakeOscillator {
	type: string
	frequency: { setValueAtTime: ReturnType<typeof vi.fn> }
	connect: ReturnType<typeof vi.fn>
	start: ReturnType<typeof vi.fn>
	stop: ReturnType<typeof vi.fn>
}

interface FakeGain {
	gain: {
		setValueAtTime: ReturnType<typeof vi.fn>
		exponentialRampToValueAtTime: ReturnType<typeof vi.fn>
	}
	connect: ReturnType<typeof vi.fn>
}

function setReducedMotion(reduced: boolean): void {
	window.matchMedia = vi.fn().mockImplementation((query: string) => ({
		matches: query === '(prefers-reduced-motion: reduce)' ? reduced : false,
		media: query,
		onchange: null,
		addListener: vi.fn(),
		removeListener: vi.fn(),
		addEventListener: vi.fn(),
		removeEventListener: vi.fn(),
		dispatchEvent: vi.fn(),
	})) as unknown as typeof window.matchMedia
}

function installAudioContext(constructorOverride?: new () => unknown): {
	oscillators: FakeOscillator[]
	gains: FakeGain[]
	resume: ReturnType<typeof vi.fn>
} {
	const oscillators: FakeOscillator[] = []
	const gains: FakeGain[] = []
	const resume = vi.fn()

	class FakeAudioContext {
		state = 'running'
		currentTime = 1
		destination = { channelCount: 2 }
		resume = resume

		createGain(): FakeGain {
			const gain: FakeGain = {
				gain: {
					setValueAtTime: vi.fn(),
					exponentialRampToValueAtTime: vi.fn(),
				},
				connect: vi.fn(),
			}
			gains.push(gain)
			return gain
		}

		createOscillator(): FakeOscillator {
			const oscillator: FakeOscillator = {
				type: 'sine',
				frequency: { setValueAtTime: vi.fn() },
				connect: vi.fn(),
				start: vi.fn(),
				stop: vi.fn(),
			}
			oscillators.push(oscillator)
			return oscillator
		}
	}

	const Ctor = constructorOverride ?? FakeAudioContext
	audioWindow.AudioContext = Ctor as unknown as typeof AudioContext
	audioWindow.webkitAudioContext = undefined
	return { oscillators, gains, resume }
}

async function loadSoundModule() {
	vi.resetModules()
	return await import('@/utils/sound')
}

describe('sound utilities', () => {
	beforeEach(() => {
		window.localStorage.clear()
		setReducedMotion(false)
	})

	afterEach(() => {
		window.localStorage.clear()
		window.matchMedia = originalMatchMedia
		audioWindow.AudioContext = originalAudioContext
		audioWindow.webkitAudioContext = originalWebkitAudioContext
		vi.restoreAllMocks()
	})

	it('is enabled by default and persists mute in localStorage under glossarium-sound', async () => {
		const sound = await loadSoundModule()

		expect(sound.SOUND_STORAGE_KEY).toBe('glossarium-sound')
		expect(sound.isSoundEnabled()).toBe(true)

		expect(sound.toggleSound()).toBe(false)
		expect(window.localStorage.getItem('glossarium-sound')).toBe('off')

		const reloaded = await loadSoundModule()
		expect(reloaded.isSoundEnabled()).toBe(false)

		expect(reloaded.toggleSound()).toBe(true)
		expect(window.localStorage.getItem('glossarium-sound')).toBe('on')
	})

	it('synthesizes a short ding with two oscillators and no audio file', async () => {
		const audio = installAudioContext()
		const sound = await loadSoundModule()

		expect(sound.playSuccessSound()).toBe(true)
		expect(audio.oscillators).toHaveLength(2)
		expect(audio.gains).toHaveLength(1)

		const [low, high] = audio.oscillators
		expect(low.type).toBe('square')
		expect(high.type).toBe('square')
		expect(low.frequency.setValueAtTime).toHaveBeenCalledWith(880, 1)
		expect(high.frequency.setValueAtTime).toHaveBeenCalledWith(1318.5, 1.06)
		expect(low.start).toHaveBeenCalledWith(1)
		expect(low.stop.mock.calls[0][0]).toBeCloseTo(1.1, 5)
		expect(high.start).toHaveBeenCalledWith(1.06)
		expect(high.stop.mock.calls[0][0]).toBeCloseTo(1.18, 5)

		const gain = audio.gains[0]
		expect(gain.connect).toHaveBeenCalledTimes(1)
		expect(gain.gain.exponentialRampToValueAtTime).toHaveBeenCalledWith(0.0001, 1.12)
	})

	it('stays silent when muted', async () => {
		const audio = installAudioContext()
		const sound = await loadSoundModule()

		sound.setSoundEnabled(false)
		expect(sound.isSoundEnabled()).toBe(false)
		expect(sound.playSuccessSound()).toBe(false)
		expect(audio.oscillators).toHaveLength(0)
	})

	it('cuts the sound under prefers-reduced-motion', async () => {
		const audio = installAudioContext()
		setReducedMotion(true)
		const sound = await loadSoundModule()

		expect(sound.isSoundEnabled()).toBe(false)
		expect(sound.playSuccessSound()).toBe(false)
		expect(sound.toggleSound()).toBe(false)
		expect(window.localStorage.getItem('glossarium-sound')).toBeNull()
		expect(audio.oscillators).toHaveLength(0)
	})

	it('never throws when the Web Audio API is unavailable or fails', async () => {
		audioWindow.AudioContext = undefined
		audioWindow.webkitAudioContext = undefined
		const sound = await loadSoundModule()

		expect(sound.playSuccessSound()).toBe(false)

		installAudioContext(class {
			constructor() {
				throw new Error('AudioContext blocked')
			}
		})
		const failing = await loadSoundModule()
		expect(failing.playSuccessSound()).toBe(false)
	})
})
