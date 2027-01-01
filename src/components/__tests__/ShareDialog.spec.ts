/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { ShareEntry } from '@/types/api'

const listShares = vi.fn<() => Promise<ShareEntry[]>>()
const addShare = vi.fn<(userId: string) => Promise<ShareEntry>>()
const removeShare = vi.fn<(userId: string) => Promise<void>>()

vi.mock('@/api/client', () => ({
	listShares: () => listShares(),
	addShare: (userId: string) => addShare(userId),
	removeShare: (userId: string) => removeShare(userId),
}))

vi.mock('@nextcloud/vue/components/NcDialog', () => ({
	default: {
		name: 'NcDialog',
		props: ['open', 'name'],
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

import ShareDialog from '@/components/ShareDialog.vue'

function buttonsByText(wrapper: ReturnType<typeof mount>, text: string) {
	return wrapper.findAll('button').filter(b => b.text() === text)
}

describe('ShareDialog', () => {
	beforeEach(() => {
		listShares.mockReset()
		addShare.mockReset()
		removeShare.mockReset()
		removeShare.mockResolvedValue(undefined)
	})

	it('loads and displays existing shares when opened', async () => {
		listShares.mockResolvedValue([{ userId: 'eleve', displayName: 'Élève test', createdAt: null }])

		const wrapper = mount(ShareDialog, { props: { open: true } })
		await flushPromises()

		expect(listShares).toHaveBeenCalledTimes(1)
		expect(wrapper.text()).toContain('Élève test')
		expect(wrapper.text()).toContain('eleve')
	})

	it('shows an empty state without shares', async () => {
		listShares.mockResolvedValue([])

		const wrapper = mount(ShareDialog, { props: { open: true } })
		await flushPromises()

		expect(wrapper.find('.share-dialog__empty').exists()).toBe(true)
	})

	it('adds a share with a trimmed user id', async () => {
		listShares.mockResolvedValue([])
		addShare.mockResolvedValue({ userId: 'eleve', displayName: 'Élève test', createdAt: null })

		const wrapper = mount(ShareDialog, { props: { open: true } })
		await flushPromises()

		await wrapper.find('.share-dialog__input').setValue('  eleve  ')
		await buttonsByText(wrapper, 'Ajouter')[0].trigger('click')
		await flushPromises()

		expect(addShare).toHaveBeenCalledWith('eleve')
		expect(wrapper.findAll('.share-dialog__item')).toHaveLength(1)
		expect(wrapper.text()).toContain('Élève test')
		expect((wrapper.find('.share-dialog__input').element as HTMLInputElement).value).toBe('')
	})

	it('shows the server message when adding fails', async () => {
		listShares.mockResolvedValue([])
		addShare.mockRejectedValue({ status: 400, message: 'Impossible de partager le carnet avec cet utilisateur' })

		const wrapper = mount(ShareDialog, { props: { open: true } })
		await flushPromises()

		await wrapper.find('.share-dialog__input').setValue('inconnu')
		await buttonsByText(wrapper, 'Ajouter')[0].trigger('click')
		await flushPromises()

		expect(wrapper.find('.share-dialog__error').text()).toBe('Impossible de partager le carnet avec cet utilisateur')
	})

	it('removes a share', async () => {
		listShares.mockResolvedValue([{ userId: 'eleve', displayName: 'Élève test', createdAt: null }])

		const wrapper = mount(ShareDialog, { props: { open: true } })
		await flushPromises()

		await buttonsByText(wrapper, 'Retirer')[0].trigger('click')
		await flushPromises()

		expect(removeShare).toHaveBeenCalledWith('eleve')
		expect(wrapper.findAll('.share-dialog__item')).toHaveLength(0)
		expect(wrapper.find('.share-dialog__empty').exists()).toBe(true)
	})

	it('emits close from the close button', async () => {
		listShares.mockResolvedValue([])

		const wrapper = mount(ShareDialog, { props: { open: true } })
		await flushPromises()

		await buttonsByText(wrapper, 'Fermer')[0].trigger('click')

		expect(wrapper.emitted('close')).toBeTruthy()
	})
})
