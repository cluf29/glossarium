/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Single source of truth for the prefers-reduced-motion preference: CSS
 * animations, confetti and the synthesized success sound all back off when
 * the user asked for less motion.
 */

export const REDUCED_MOTION_QUERY = '(prefers-reduced-motion: reduce)'

export function prefersReducedMotion(): boolean {
	if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
		return false
	}
	try {
		return window.matchMedia(REDUCED_MOTION_QUERY).matches
	} catch {
		return false
	}
}
