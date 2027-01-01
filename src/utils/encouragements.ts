/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * French encouragement phrases for the child UI. Everything is client-side
 * and deterministic: the seed (a word id, a counter) picks the phrase modulo
 * the list length, so tests and screens stay stable.
 */

import { translate as t } from '@nextcloud/l10n'

export type MascotMood =
	| 'home'
	| 'session'
	| 'correct'
	| 'wrong'
	| 'summaryPerfect'
	| 'summaryNormal'
	| 'examPassed'
	| 'examFailed'

export function pickMessage(messages: readonly string[], seed: number): string {
	if (messages.length === 0) {
		return ''
	}
	const safeSeed = Number.isFinite(seed) ? Math.abs(Math.trunc(seed)) : 0
	return messages[safeSeed % messages.length]
}

export function correctMessages(): readonly string[] {
	return [
		t('glossarium', 'Bravo !'),
		t('glossarium', 'Super !'),
		t('glossarium', 'Excellent !'),
		t('glossarium', 'Tu gères !'),
	]
}

export function correctMessage(seed: number): string {
	return pickMessage(correctMessages(), seed)
}

export function wrongMessage(): string {
	return t('glossarium', 'Presque !')
}

export function mascotMessages(mood: MascotMood): readonly string[] {
	switch (mood) {
	case 'home':
		return [
			t('glossarium', 'Salut ! Prêt à apprendre des mots avec moi ?'),
			t('glossarium', 'Bienvenue ! Chaque mot appris est une victoire.'),
			t('glossarium', 'Coco est là ! On s’entraîne un peu ?'),
		]
	case 'session':
		return [
			t('glossarium', 'C’est parti ! Lis bien chaque mot.'),
			t('glossarium', 'Allez, on commence ! Tu vas y arriver.'),
			t('glossarium', 'Une question à la fois, tu gères !'),
		]
	case 'correct':
		return correctMessages()
	case 'wrong':
		return [wrongMessage()]
	case 'summaryPerfect':
		return [
			t('glossarium', 'Sans faute, incroyable ! Coco applaudit des deux ailes.'),
			t('glossarium', 'Tour parfait ! Tu es un champion des mots.'),
		]
	case 'summaryNormal':
		return [
			t('glossarium', 'Bien joué ! Continue comme ça.'),
			t('glossarium', 'Beau travail ! Chaque essai compte.'),
			t('glossarium', 'Pas mal du tout ! Coco est fier de toi.'),
		]
	case 'examPassed':
		return [
			t('glossarium', 'Examen réussi ! Tu peux être fier de toi.'),
			t('glossarium', 'Validé ! Coco est impressionné.'),
		]
	case 'examFailed':
		return [
			t('glossarium', 'Pas grave, tu vas y arriver demain !'),
			t('glossarium', 'Un examen, ça se prépare : réessaie demain.'),
			t('glossarium', 'Coco croit en toi : on retente demain !'),
		]
	default:
		return []
	}
}

export function mascotMessage(mood: MascotMood, seed = 0): string {
	return pickMessage(mascotMessages(mood), seed)
}

export function streakCheer(streak: number): string {
	if (streak < 2) {
		return t('glossarium', 'Chaque jour compte : fais ta session pour lancer ta série !')
	}
	return t('glossarium', '{count} jours d’affilée ! Coco est fier de toi.', { count: streak })
}
