/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { createRouter, createWebHashHistory, type RouteRecordRaw } from 'vue-router'
import HomeView from '@/views/HomeView.vue'
import QuizView from '@/views/QuizView.vue'
import MyLessonsView from '@/views/MyLessonsView.vue'
import MyWordsView from '@/views/MyWordsView.vue'
import LessonsView from '@/views/LessonsView.vue'
import LessonEditorView from '@/views/LessonEditorView.vue'

const routes: RouteRecordRaw[] = [
	{ path: '/', redirect: { name: 'learn' } },
	{ path: '/learn', name: 'learn', component: HomeView },
	{ path: '/learn/quiz', name: 'quiz', component: QuizView },
	{
		path: '/learn/exam/:lessonId(\\d+)',
		name: 'exam',
		component: QuizView,
		props: route => ({ examLessonId: Number(route.params.lessonId) }),
	},
	{ path: '/learn/lessons', name: 'learn-lessons', component: MyLessonsView },
	{ path: '/learn/words', name: 'learn-words', component: MyWordsView },
	{ path: '/lessons', name: 'lessons', component: LessonsView },
	{ path: '/lessons/:id(\\d+)', name: 'lesson-editor', component: LessonEditorView, props: true },
]

export const router = createRouter({
	history: createWebHashHistory(),
	routes,
})
