/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

// Server message first, then the wrapped client error message.
export function errorMessage(e: unknown, fallback: string): string {
	if (typeof e !== 'object' || e === null) {
		return fallback
	}
	const serverText = (e as { response?: { data?: { error?: unknown } } }).response?.data?.error
	if (typeof serverText === 'string' && serverText !== '') {
		return serverText
	}
	const message = (e as { message?: unknown }).message
	return typeof message === 'string' && message !== '' ? message : fallback
}
