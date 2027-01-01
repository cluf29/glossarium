/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Nextcloud ESLint preset for Vue 3, with pure formatting rules disabled so the
 * linter stays focused on correctness (same stance as the vinarium template).
 */

import { recommended } from '@nextcloud/eslint-config'

const tsPlugin = recommended.find((c) => c.plugins?.['@typescript-eslint'])
	?.plugins['@typescript-eslint']
const vuePlugin = recommended.find((c) => c.plugins?.vue)?.plugins.vue

export default [
	...recommended,
	{
		name: 'glossarium/formatting-off',
		rules: {
			'vue/singleline-html-element-content-newline': 'off',
			'vue/multiline-html-element-content-newline': 'off',
			'vue/html-indent': 'off',
			'vue/max-attributes-per-line': 'off',
			'vue/html-self-closing': 'off',
			'vue/first-attribute-linebreak': 'off',
			'vue/html-closing-bracket-newline': 'off',
			'vue/attributes-order': 'off',
			'perfectionist/sort-imports': 'off',
			'perfectionist/sort-named-imports': 'off',
			'perfectionist/sort-exports': 'off',
			'perfectionist/sort-objects': 'off',
			'jsdoc/require-jsdoc': 'off',
			'jsdoc/require-param': 'off',
			'jsdoc/require-param-description': 'off',
			'jsdoc/require-param-type': 'off',
			'jsdoc/require-returns': 'off',
			'jsdoc/require-returns-description': 'off',
			'antfu/top-level-function': 'off',
			'import-extensions/extensions': 'off',
			'import-extensions/ban-inline-type-imports': 'off',
			'vue/prefer-separate-static-class': 'off',
			'vue/define-macros-order': 'off',
			'jsdoc/escape-inline-tags': 'off',
			'vue/html-closing-bracket-spacing': 'off',
			'vue/custom-event-name-casing': 'off',
		},
	},
	{
		name: 'glossarium/stylistic-off',
		rules: Object.fromEntries([
			'implicit-arrow-linebreak', 'exp-list-style', 'indent', 'quotes', 'semi',
			'comma-dangle', 'operator-linebreak', 'space-before-function-paren',
			'arrow-parens', 'brace-style', 'max-len', 'no-tabs', 'member-delimiter-style',
			'max-statements-per-line', 'function-paren-newline',
			'no-multiple-empty-lines', 'multiline-ternary',
		].map((r) => ['@stylistic/' + r, 'off'])),
	},
	{
		name: 'glossarium/typescript-rules',
		...(tsPlugin ? { plugins: { '@typescript-eslint': tsPlugin } } : {}),
		rules: {
			'@typescript-eslint/no-explicit-any': 'error',
			'@typescript-eslint/no-unused-vars': ['error', { argsIgnorePattern: '^_' }],
		},
	},
	{
		name: 'glossarium/custom-rules',
		rules: {
			'no-console': ['error', { allow: ['error'] }],
			eqeqeq: ['error', 'always', { null: 'ignore' }],
			curly: ['error', 'multi-line'],
		},
	},
	{
		name: 'glossarium/event-names',
		...(vuePlugin ? { plugins: { vue: vuePlugin } } : {}),
		rules: {
			'vue/v-on-event-hyphenation': ['error', 'always', { autofix: false }],
		},
	},
]
