/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Display helpers for the gamification snapshot computed by the server. All
 * figures (XP, level, streak, badges) come from the API; these helpers only
 * turn them into French labels.
 */

import { translate as t } from '@nextcloud/l10n'
import type { GamificationSnapshot } from '@/types/api'

type LevelInput = Pick<GamificationSnapshot, 'xp' | 'levelMinXp' | 'nextLevelXp'>

export function levelPercent(gamification: LevelInput): number {
	if (gamification.nextLevelXp === null) {
		return 100
	}
	const span = gamification.nextLevelXp - gamification.levelMinXp
	if (span <= 0) {
		return 100
	}
	const ratio = (gamification.xp - gamification.levelMinXp) / span
	return Math.min(100, Math.max(0, Math.round(ratio * 100)))
}

export function xpProgressLabel(gamification: LevelInput): string {
	if (gamification.nextLevelXp === null) {
		return t('glossarium', '{xp} XP — niveau max !', { xp: gamification.xp })
	}
	return t('glossarium', '{xp} / {next} XP', {
		xp: gamification.xp,
		next: gamification.nextLevelXp,
	})
}

export function streakText(streak: number): string {
	if (streak <= 0) {
		return t('glossarium', 'Pas encore de série : fais ta session aujourd’hui !')
	}
	if (streak === 1) {
		return t('glossarium', '1 jour d’affilée')
	}
	return t('glossarium', '{count} jours d’affilée', { count: streak })
}
