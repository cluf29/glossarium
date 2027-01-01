/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { LessonDetail, LessonSummary, Word } from '@/types/api'

const listLessons = vi.fn<() => Promise<LessonSummary[]>>()
const getLesson = vi.fn<(id: number) => Promise<LessonDetail>>()

vi.mock('@/api/client', () => ({
	listLessons: () => listLessons(),
	getLesson: (id: number) => getLesson(id),
}))

import MyWordsView from '@/views/MyWordsView.vue'

const RouterLinkStub = {
	name: 'RouterLink',
	props: ['to'],
	template: '<a class="stub-router-link"><slot /></a>',
}

function makeWord(overrides: Partial<Word> & Pick<Word, 'id' | 'sourceText' | 'targetText'>): Word {
	return {
		lessonId: 1,
		exampleSource: null,
		exampleTarget: null,
		sortOrder: 0,
		createdAt: null,
		box: 1,
		dueDate: '2999-01-01',
		lastReviewedAt: null,
		correctCount: 0,
		wrongCount: 0,
		seen: true,
		...overrides,
	}
}

function makeLesson(id: number, title: string, words: Word[]): LessonDetail {
	return {
		id,
		ownerUserId: 'parent',
		title,
		description: null,
		sourceLang: 'en',
		targetLang: 'fr',
		sortOrder: 0,
		createdAt: null,
		updatedAt: null,
		role: 'shared',
		wordCount: words.length,
		words,
	}
}

function mountView() {
	return mount(MyWordsView, {
		global: { stubs: { RouterLink: RouterLinkStub } },
	})
}

describe('MyWordsView', () => {
	beforeEach(() => {
		listLessons.mockReset()
		getLesson.mockReset()
	})

	it('groups seen words by lesson and shows a readable state and translation', async () => {
		const lesson1 = makeLesson(1, 'Unit 1 — School subjects', [
			makeWord({ id: 1, lessonId: 1, sourceText: 'apple', targetText: 'pomme', box: 1, dueDate: '2000-01-01' }),
			makeWord({ id: 2, lessonId: 1, sourceText: 'banana', targetText: 'banane', box: 2 }),
			makeWord({ id: 3, lessonId: 1, sourceText: 'cherry', targetText: 'cerise', seen: false, dueDate: null }),
			makeWord({ id: 4, lessonId: 1, sourceText: 'grape', targetText: 'raisin', box: 5 }),
		])
		const lesson2 = makeLesson(2, 'Unit 2 — Food', [
			makeWord({ id: 5, lessonId: 2, sourceText: 'bread', targetText: 'pain', seen: false, dueDate: null }),
		])
		listLessons.mockResolvedValue([lesson1, lesson2])
		getLesson.mockImplementation(async (id: number) => (id === 1 ? lesson1 : lesson2))

		const wrapper = mountView()
		await flushPromises()

		expect(getLesson).toHaveBeenCalledWith(1)
		expect(getLesson).toHaveBeenCalledWith(2)

		const sections = wrapper.findAll('.my-words__lesson')
		expect(sections).toHaveLength(1)
		expect(sections[0].text()).toContain('Unit 1 — School subjects')
		expect(sections[0].text()).toContain('3 / 4 mots vus')
		expect(wrapper.text()).not.toContain('Unit 2 — Food')
		expect(wrapper.text()).not.toContain('cerise')

		const words = wrapper.findAll('.my-words__word')
		expect(words).toHaveLength(3)

		expect(words[0].text()).toContain('apple')
		expect(words[0].text()).toContain('pomme')
		expect(words[0].find('.my-words__state').text()).toBe('À revoir')

		expect(words[1].find('.my-words__state').text()).toBe('En cours')

		expect(words[2].text()).toContain('grape')
		expect(words[2].text()).toContain('raisin')
		expect(words[2].find('.my-words__state').text()).toBe('Su')
	})

	it('shows an empty state when no word has been seen yet', async () => {
		const lesson = makeLesson(1, 'Unit 1', [
			makeWord({ id: 1, lessonId: 1, sourceText: 'apple', targetText: 'pomme', seen: false, dueDate: null }),
		])
		listLessons.mockResolvedValue([lesson])
		getLesson.mockResolvedValue(lesson)

		const wrapper = mountView()
		await flushPromises()

		expect(wrapper.find('.my-words__empty').exists()).toBe(true)
		expect(wrapper.findAll('.my-words__word')).toHaveLength(0)
	})
})
