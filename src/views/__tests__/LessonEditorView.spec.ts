/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { LessonDetail, Word } from '@/types/api'

const getLesson = vi.fn<(id: number) => Promise<LessonDetail>>()
const updateLesson = vi.fn()
const addWord = vi.fn()
const updateWord = vi.fn()
const deleteWord = vi.fn<(id: number) => Promise<void>>()

vi.mock('@/api/client', () => ({
	getLesson: (id: number) => getLesson(id),
	updateLesson: (...args: unknown[]) => updateLesson(...args),
	addWord: (...args: unknown[]) => addWord(...args),
	updateWord: (...args: unknown[]) => updateWord(...args),
	deleteWord: (id: number) => deleteWord(id),
}))

vi.mock('@/components/ImportDialog.vue', () => ({
	default: {
		name: 'ImportDialog',
		props: ['open', 'lessonId'],
		emits: ['close', 'imported'],
		template: '<div class="stub-import-dialog" />',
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

import LessonEditorView from '@/views/LessonEditorView.vue'

const apple: Word = {
	id: 10,
	lessonId: 4,
	sourceText: 'apple',
	targetText: 'pomme',
	exampleSource: 'An apple.',
	exampleTarget: 'Une pomme.',
	sortOrder: 0,
	createdAt: null,
}

const ownedLesson: LessonDetail = {
	id: 4,
	ownerUserId: 'parent',
	title: 'Unit 1 — School subjects',
	description: 'Vocabulaire de base',
	sourceLang: 'en',
	targetLang: 'fr',
	sortOrder: 1,
	createdAt: null,
	updatedAt: null,
	role: 'owner',
	wordCount: 1,
	words: [apple],
}

const RouterLinkStub = {
	name: 'RouterLink',
	props: ['to'],
	template: '<a class="stub-router-link"><slot /></a>',
}

function mountEditor(id = '4') {
	return mount(LessonEditorView, {
		props: { id },
		global: { stubs: { RouterLink: RouterLinkStub } },
	})
}

function buttonsByText(wrapper: ReturnType<typeof mount>, text: string) {
	return wrapper.findAll('button').filter(b => b.text() === text)
}

describe('LessonEditorView', () => {
	beforeEach(() => {
		getLesson.mockReset()
		getLesson.mockResolvedValue(ownedLesson)
		updateLesson.mockReset()
		updateLesson.mockResolvedValue(ownedLesson)
		addWord.mockReset()
		addWord.mockResolvedValue(apple)
		updateWord.mockReset()
		updateWord.mockResolvedValue(apple)
		deleteWord.mockReset()
		deleteWord.mockResolvedValue(undefined)
	})

	it('loads the lesson and renders its metadata and words', async () => {
		const wrapper = mountEditor()
		await flushPromises()

		expect(getLesson).toHaveBeenCalledWith(4)
		expect((wrapper.find('.lesson-editor__title-input').element as HTMLInputElement).value)
			.toBe('Unit 1 — School subjects')
		expect(wrapper.findAll('.lesson-editor__word-row')).toHaveLength(1)
		expect((wrapper.find('.word-source').element as HTMLInputElement).value).toBe('apple')
		expect((wrapper.find('.word-target').element as HTMLInputElement).value).toBe('pomme')
		expect(wrapper.find('.lesson-editor__pair').text()).toContain('Anglais → Français')
		expect(wrapper.find('.lesson-editor__pair').text()).toContain('Allemand → Français')
	})

	it('adds a new row and saves updated and new words', async () => {
		const wrapper = mountEditor()
		await flushPromises()

		await wrapper.find('.word-target').setValue('pomme de terre')
		await buttonsByText(wrapper, 'Ajouter un mot')[0].trigger('click')
		const rows = wrapper.findAll('.lesson-editor__word-row')
		expect(rows).toHaveLength(2)

		const newRow = rows[1]
		await newRow.find('.word-source').setValue('cat')
		await newRow.find('.word-target').setValue('chat')
		await newRow.find('.word-example-source').setValue('A cat.')
		await buttonsByText(wrapper, 'Enregistrer')[0].trigger('click')
		await flushPromises()

		expect(updateLesson).toHaveBeenCalledWith(4, expect.objectContaining({
			title: 'Unit 1 — School subjects',
			description: 'Vocabulaire de base',
			sourceLang: 'en',
			targetLang: 'fr',
			sortOrder: 1,
		}))
		expect(updateWord).toHaveBeenCalledWith(10, expect.objectContaining({
			sourceText: 'apple',
			targetText: 'pomme de terre',
			exampleSource: 'An apple.',
			exampleTarget: 'Une pomme.',
			sortOrder: 0,
		}))
		expect(addWord).toHaveBeenCalledWith(4, expect.objectContaining({
			sourceText: 'cat',
			targetText: 'chat',
			exampleSource: 'A cat.',
			exampleTarget: null,
			sortOrder: 1,
		}))
		expect(wrapper.find('.lesson-editor__notice').text()).toBe('Leçon enregistrée')
	})

	it('deletes an existing word on save', async () => {
		const wrapper = mountEditor()
		await flushPromises()

		await buttonsByText(wrapper, 'Supprimer')[0].trigger('click')
		expect(wrapper.findAll('.lesson-editor__word-row')).toHaveLength(0)
		await buttonsByText(wrapper, 'Enregistrer')[0].trigger('click')
		await flushPromises()

		expect(deleteWord).toHaveBeenCalledWith(10)
		expect(addWord).not.toHaveBeenCalled()
		expect(updateWord).not.toHaveBeenCalled()
	})

	it('refuses to save a row missing its translation', async () => {
		const wrapper = mountEditor()
		await flushPromises()

		await wrapper.find('.word-target').setValue('   ')
		await buttonsByText(wrapper, 'Enregistrer')[0].trigger('click')
		await flushPromises()

		expect(wrapper.find('.lesson-editor__error').text()).toContain('Ligne 1')
		expect(updateLesson).not.toHaveBeenCalled()
	})

	it('shows a shared lesson read-only without edit controls', async () => {
		getLesson.mockResolvedValue({ ...ownedLesson, role: 'shared' })
		const wrapper = mountEditor()
		await flushPromises()

		expect(wrapper.find('.lesson-editor__readonly').exists()).toBe(true)
		expect((wrapper.find('.word-source').element as HTMLInputElement).disabled).toBe(true)
		expect(buttonsByText(wrapper, 'Enregistrer')).toHaveLength(0)
		expect(buttonsByText(wrapper, 'Ajouter un mot')).toHaveLength(0)
		expect(buttonsByText(wrapper, 'Importer')).toHaveLength(0)
		expect(buttonsByText(wrapper, 'Supprimer')).toHaveLength(0)
	})

	it('shows the server error when the lesson cannot be loaded', async () => {
		getLesson.mockRejectedValue({ status: 404, message: 'Leçon introuvable' })
		const wrapper = mountEditor()
		await flushPromises()

		expect(wrapper.find('.lesson-editor__error').text()).toBe('Leçon introuvable')
	})
})
