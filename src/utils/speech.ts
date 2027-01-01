/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Client-side English pronunciation through the browser speech synthesis API.
 * No storage, no network call, never part of the score.
 */

export const SPEECH_LANG = 'en-GB'

export function isSpeechSupported(): boolean {
	if (typeof window === 'undefined') {
		return false
	}
	return typeof window.speechSynthesis !== 'undefined'
		&& typeof window.speechSynthesis?.speak === 'function'
		&& typeof SpeechSynthesisUtterance !== 'undefined'
}

export function speak(text: string, lang: string = SPEECH_LANG): boolean {
	const trimmed = text.trim()
	if (trimmed === '' || !isSpeechSupported()) {
		return false
	}
	const synth = window.speechSynthesis
	synth.cancel()
	const utterance = new SpeechSynthesisUtterance(trimmed)
	utterance.lang = lang
	utterance.rate = 0.9
	synth.speak(utterance)
	return true
}
