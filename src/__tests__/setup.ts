/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Minimal OC.L10N stub so @nextcloud/l10n translates and interpolates
 * `{var}` placeholders in tests (in Nextcloud, OC is provided globally).
 */

function replaceVars(text: string, vars?: Record<string, unknown>): string {
	if (!vars) return text
	return text.replace(/\{([a-zA-Z0-9_]+)\}/g, (match, key: string) => {
		const value = vars[key]
		return value === undefined || value === null ? match : String(value)
	})
}

const oc = {
	L10N: {
		translate: (_app: string, text: string, vars?: Record<string, unknown>) => replaceVars(text, vars),
		translatePlural: (
			_app: string,
			textSingular: string,
			textPlural: string,
			count: number,
			vars?: Record<string, unknown>,
		) => replaceVars(count === 1 ? textSingular : textPlural, vars).replace(/%n/g, String(count)),
	},
}

;(globalThis as unknown as { OC?: unknown }).OC = oc
