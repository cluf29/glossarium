/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { ImportResult } from '@/types/api'

const importWords = vi.fn<(lessonId: number, text: string) => Promise<ImportResult>>()

vi.mock('@/api/client', () => ({
	importWords: (lessonId: number, text: string) => importWords(lessonId, text),
}))

vi.mock('@nextcloud/vue/components/NcDialog', () => ({
	default: {
		name: 'NcDialog',
		props: ['open', 'name', 'size'],
		emits: ['update:open'],
		template: '<div class="stub-dialog"><slot /><slot name="actions" /></div>',
	},
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: {
		name: 'NcButton',
		props: ['variant', 'disabled'],
		emits: ['click'],
		template: '<button class="stub-button" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
}))

import ImportDialog from '@/components/ImportDialog.vue'

function buttonsByText(wrapper: ReturnType<typeof mount>, text: string) {
	return wrapper.findAll('button').filter(b => b.text() === text)
}

describe('ImportDialog', () => {
	beforeEach(() => {
		importWords.mockReset()
	})

	it('shows recognized lines and skipped lines with their reason before importing', async () => {
		const wrapper = mount(ImportDialog, { props: { open: true, lessonId: 4 } })
		await wrapper.find('.import-dialog__input').setValue([
			'EN\tFR',
			'apple = pomme',
			'| cat | chat |',
			'ligne sans separateur',
		].join('\n'))

		expect(wrapper.text()).toContain('2 lignes reconnues')
		expect(wrapper.text()).toContain('2 lignes ignorées')
		expect(wrapper.text()).toContain('en-tête')
		expect(wrapper.text()).toContain('séparateur manquant')
		expect(wrapper.find('.import-dialog__accepted').text()).toContain('apple')
		expect(wrapper.find('.import-dialog__accepted').text()).toContain('pomme')
		expect(buttonsByText(wrapper, 'Importer')[0].attributes('disabled')).toBeUndefined()
	})

	it('disables the import button when no line is recognized', async () => {
		const wrapper = mount(ImportDialog, { props: { open: true, lessonId: 4 } })
		await wrapper.find('.import-dialog__input').setValue('ligne sans separateur')

		expect(wrapper.text()).toContain('Aucune ligne reconnue')
		expect(buttonsByText(wrapper, 'Importer')[0].attributes('disabled')).toBeDefined()
	})

	it('imports the pasted text and displays the server report', async () => {
		importWords.mockResolvedValue({
			imported: 2,
			skipped: [{ line: 1, reason: 'en-tête' }],
		})
		const wrapper = mount(ImportDialog, { props: { open: true, lessonId: 4 } })
		const text = 'EN\tFR\napple\tpomme\ncat\tchat'
		await wrapper.find('.import-dialog__input').setValue(text)

		await buttonsByText(wrapper, 'Importer')[0].trigger('click')
		await flushPromises()

		expect(importWords).toHaveBeenCalledWith(4, text)
		expect(wrapper.find('.import-dialog__report').text()).toBe('2 mots importés')
		expect(wrapper.text()).toContain('en-tête')
		expect(wrapper.emitted('imported')).toEqual([[{ imported: 2, skipped: [{ line: 1, reason: 'en-tête' }] }]])
		expect(buttonsByText(wrapper, 'Fermer')).toHaveLength(1)
	})

	it('shows the server error message when the import fails', async () => {
		importWords.mockRejectedValue({ status: 403, message: 'Leçon en lecture seule' })
		const wrapper = mount(ImportDialog, { props: { open: true, lessonId: 4 } })
		await wrapper.find('.import-dialog__input').setValue('apple = pomme')

		await buttonsByText(wrapper, 'Importer')[0].trigger('click')
		await flushPromises()

		expect(wrapper.find('.import-dialog__error').text()).toBe('Leçon en lecture seule')
		expect(wrapper.emitted('imported')).toBeUndefined()
	})

	it('emits close when Annuler is clicked', async () => {
		const wrapper = mount(ImportDialog, { props: { open: true, lessonId: 4 } })
		await buttonsByText(wrapper, 'Annuler')[0].trigger('click')

		expect(wrapper.emitted('close')).toBeTruthy()
	})
})
