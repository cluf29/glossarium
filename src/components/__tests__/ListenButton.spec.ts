/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

class MockSpeechSynthesisUtterance {
	text: string
	lang = ''
	rate = 1

	constructor(text?: string) {
		this.text = text ?? ''
	}
}

const speakMock = vi.fn()
const cancelMock = vi.fn()

function installSpeech(): void {
	Object.defineProperty(globalThis, 'SpeechSynthesisUtterance', {
		value: MockSpeechSynthesisUtterance,
		configurable: true,
		writable: true,
	})
	Object.defineProperty(window, 'speechSynthesis', {
		value: { speak: speakMock, cancel: cancelMock },
		configurable: true,
		writable: true,
	})
}

function removeSpeech(): void {
	Object.defineProperty(window, 'speechSynthesis', {
		value: undefined,
		configurable: true,
		writable: true,
	})
	Object.defineProperty(globalThis, 'SpeechSynthesisUtterance', {
		value: undefined,
		configurable: true,
		writable: true,
	})
}

import ListenButton from '@/components/ListenButton.vue'

describe('ListenButton', () => {
	beforeEach(() => {
		speakMock.mockReset()
		cancelMock.mockReset()
		installSpeech()
	})

	afterEach(() => {
		removeSpeech()
	})

	it('speaks the English word with en-GB through speechSynthesis', async () => {
		const wrapper = mount(ListenButton, { props: { text: 'apple' } })

		const button = wrapper.find('.listen-button')
		expect(button.exists()).toBe(true)
		expect(button.text()).toContain('Écouter')

		await button.trigger('click')

		expect(cancelMock).toHaveBeenCalledTimes(1)
		expect(speakMock).toHaveBeenCalledTimes(1)
		const utterance = speakMock.mock.calls[0][0] as { text: string; lang: string }
		expect(utterance.text).toBe('apple')
		expect(utterance.lang).toBe('en-GB')
	})

	it('is hidden when the browser does not support speech synthesis', () => {
		removeSpeech()

		const wrapper = mount(ListenButton, { props: { text: 'apple' } })

		expect(wrapper.find('.listen-button').exists()).toBe(false)
		expect(speakMock).not.toHaveBeenCalled()
	})

	it('keeps the spoken word out of the DOM when concealed (dictation)', async () => {
		const wrapper = mount(ListenButton, { props: { text: 'chair', conceal: true } })

		const button = wrapper.find('.listen-button')
		expect(button.exists()).toBe(true)
		expect(button.attributes('aria-label')).toBe('Écouter le mot')
		expect(button.attributes('title')).toBe('Écouter le mot')
		expect(wrapper.html()).not.toContain('chair')

		await button.trigger('click')

		expect(speakMock).toHaveBeenCalledTimes(1)
		const utterance = speakMock.mock.calls[0][0] as { text: string; lang: string }
		expect(utterance.text).toBe('chair')
		expect(utterance.lang).toBe('en-GB')
	})
})
