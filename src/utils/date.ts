/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

/**
 * Formats a server date (YYYY-MM-DD or ISO timestamp) as dd.mm.yyyy for the
 * French UI. Returns an empty string for null and the raw value when it
 * cannot be parsed.
 */
export function formatDate(value: string | null): string {
	if (value === null || value === '') {
		return ''
	}
	const dateOnly = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value)
	if (dateOnly) {
		return `${dateOnly[3]}.${dateOnly[2]}.${dateOnly[1]}`
	}
	const parsed = new Date(value)
	if (Number.isNaN(parsed.getTime())) {
		return value
	}
	const day = String(parsed.getDate()).padStart(2, '0')
	const month = String(parsed.getMonth() + 1).padStart(2, '0')
	return `${day}.${month}.${parsed.getFullYear()}`
}
