<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<main class="my-lessons">
		<header class="my-lessons__header">
			<router-link :to="{ name: 'learn' }" class="my-lessons__back">
				<ArrowLeft :size="20" />
				{{ t('glossarium', 'Accueil') }}
			</router-link>
			<h1>{{ t('glossarium', 'Mes leçons') }}</h1>
		</header>

		<p v-if="loading" class="my-lessons__loading">{{ t('glossarium', 'Chargement…') }}</p>
		<p v-else-if="errorMsg" class="my-lessons__error">{{ errorMsg }}</p>

		<template v-else-if="progress">
			<p v-if="progress.lessons.length > 0" class="my-lessons__validated-count">
				{{ t('glossarium', '{validated} / {total} leçons validées', {
					validated: validatedCount,
					total: progress.lessons.length,
				}) }}
			</p>

			<p v-if="progress.lessons.length === 0" class="my-lessons__empty">
				{{ t('glossarium', 'Aucune leçon pour l’instant.') }}
			</p>

			<ul v-else class="my-lessons__list">
				<li
					v-for="lesson in progress.lessons"
					:key="lesson.lessonId"
					class="my-lessons__item"
					:class="{ 'my-lessons__item--current': lesson.lessonId === currentLessonId }"
				>
					<div class="my-lessons__item-head">
						<h2 class="my-lessons__title">{{ lesson.title }}</h2>
						<span v-if="lesson.lessonId === currentLessonId" class="my-lessons__current">
							{{ t('glossarium', 'En cours') }}
						</span>
					</div>

					<div
						class="my-lessons__bar"
						role="progressbar"
						:aria-label="t('glossarium', 'Avancement de la leçon')"
						aria-valuemin="0"
						aria-valuemax="100"
						:aria-valuenow="seenPercent(lesson)"
					>
						<div class="my-lessons__bar-fill" :style="{ width: `${seenPercent(lesson)}%` }" />
					</div>

					<div class="my-lessons__meta">
						<span class="my-lessons__seen">
							{{ t('glossarium', '{seen} / {total} mots vus', {
								seen: lesson.seen,
								total: lesson.total,
							}) }}
						</span>
						<span
							class="my-lessons__due"
							:class="{ 'my-lessons__due--active': lesson.dueToday > 0 }"
						>
							{{ dueText(lesson.dueToday) }}
						</span>
					</div>

					<div v-if="lesson.exam" class="my-lessons__exam" :class="`my-lessons__exam--${examState(lesson)}`">
						<template v-if="lesson.exam.validated">
							<span class="my-lessons__exam-validated">
								{{ t('glossarium', 'Validée 🏅') }}
							</span>
							<span v-if="lesson.exam.validatedAt" class="my-lessons__exam-date">
								{{ formatDate(lesson.exam.validatedAt) }}
							</span>
						</template>
						<span
							v-if="lesson.exam.attempts > 0 && lesson.exam.bestPercent !== null"
							class="my-lessons__exam-best"
						>
							{{ t('glossarium', 'Meilleur score : {percent} %', { percent: lesson.exam.bestPercent }) }}
						</span>

						<router-link
							v-if="examState(lesson) === 'open' || examState(lesson) === 'validated' || examState(lesson) === 'ready'"
							:to="{ name: 'exam', params: { lessonId: lesson.lessonId } }"
							class="my-lessons__exam-button"
							:class="{ 'my-lessons__exam-button--retake': examState(lesson) === 'validated' }"
						>
							{{ examActionLabel(examState(lesson)) }}
						</router-link>
						<button
							v-else-if="examState(lesson) === 'blocked'"
							type="button"
							class="my-lessons__exam-button my-lessons__exam-button--blocked"
							disabled
						>
							{{ t('glossarium', 'Réessayer demain') }}
						</button>
						<span v-else-if="examState(lesson) === 'locked'" class="my-lessons__exam-locked">
							{{ t('glossarium', 'Découvre tous les mots d’abord') }}
						</span>

						<span v-if="examState(lesson) === 'blocked' && lesson.exam.retryFrom" class="my-lessons__exam-hint">
							{{ t('glossarium', 'Disponible le {date}', { date: formatDate(lesson.exam.retryFrom) }) }}
						</span>
					</div>
				</li>
			</ul>
		</template>
	</main>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import ArrowLeft from 'vue-material-design-icons/ArrowLeft.vue'
import { getProgress } from '@/api/client'
import { errorMessage } from '@/utils/errorMessage'
import type { LessonProgress, ProgressSummary } from '@/types/api'

const progress = ref<ProgressSummary | null>(null)
const loading = ref(true)
const errorMsg = ref('')

type ExamState = 'locked' | 'open' | 'blocked' | 'validated' | 'ready'

const currentLessonId = computed<number | null>(() => {
	const current = progress.value?.lessons.find(lesson => lesson.seen < lesson.total)
	return current?.lessonId ?? null
})

const validatedCount = computed<number>(() => {
	const lessons = progress.value?.lessons ?? []
	return lessons.filter(lesson => lesson.exam?.validated === true).length
})

onMounted(() => {
	void load()
})

async function load(): Promise<void> {
	loading.value = true
	errorMsg.value = ''
	try {
		progress.value = await getProgress()
	} catch (e) {
		errorMsg.value = errorMessage(e, t('glossarium', 'Impossible de charger tes leçons'))
	} finally {
		loading.value = false
	}
}

function seenPercent(lesson: LessonProgress): number {
	if (lesson.total <= 0) {
		return 0
	}
	return Math.round((lesson.seen / lesson.total) * 100)
}

function dueText(dueToday: number): string {
	if (dueToday === 0) {
		return t('glossarium', 'Rien à revoir aujourd’hui')
	}
	if (dueToday === 1) {
		return t('glossarium', '1 mot à revoir aujourd’hui')
	}
	return t('glossarium', '{count} mots à revoir aujourd’hui', { count: dueToday })
}

function examState(lesson: LessonProgress): ExamState | null {
	const exam = lesson.exam
	if (!exam) {
		return null
	}
	if (!exam.unlocked) {
		return 'locked'
	}
	if (exam.open) {
		return 'open'
	}
	if (!exam.canRetry) {
		return 'blocked'
	}
	if (exam.validated) {
		return 'validated'
	}
	return 'ready'
}

function examActionLabel(state: ExamState | null): string {
	if (state === 'open') {
		return t('glossarium', 'Continuer l’examen')
	}
	if (state === 'validated') {
		return t('glossarium', 'Refaire l’examen')
	}
	return t('glossarium', 'Examen')
}

function formatDate(value: string | null): string {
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
</script>

<style scoped>
.my-lessons {
	box-sizing: border-box;
	width: 100%;
	max-width: 760px;
	margin: 0 auto;
	padding: clamp(16px, 4vw, 32px);
}

.my-lessons__header {
	margin-bottom: 1.5rem;
}

.my-lessons__back {
	display: inline-flex;
	align-items: center;
	gap: 0.35rem;
	margin-bottom: 0.75rem;
	font-size: 0.95rem;
	text-decoration: none;
}

.my-lessons__header h1 {
	margin: 0;
	font-size: clamp(1.5rem, 4vw, 2rem);
}

.my-lessons__loading,
.my-lessons__empty {
	color: var(--color-text-maxcontrast);
}

.my-lessons__error {
	color: var(--color-error-text);
}

.my-lessons__list {
	list-style: none;
	padding: 0;
	margin: 0;
	display: flex;
	flex-direction: column;
	gap: 0.85rem;
}

.my-lessons__item {
	display: flex;
	flex-direction: column;
	gap: 0.65rem;
	padding: 1rem 1.15rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 14px);
	background: var(--color-main-background);
}

.my-lessons__item--current {
	border: 2px solid var(--color-primary-element, #0082c9);
	background: color-mix(in srgb, var(--color-primary-element, #0082c9) 7%, var(--color-main-background));
}

.my-lessons__item-head {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 0.5rem;
}

.my-lessons__title {
	margin: 0;
	font-size: 1.15rem;
}

.my-lessons__current {
	padding: 0.2rem 0.7rem;
	border-radius: 999px;
	background: var(--color-primary-element, #0082c9);
	color: var(--color-primary-text, #ffffff);
	font-size: 0.85rem;
	font-weight: 700;
}

.my-lessons__bar {
	height: 10px;
	border-radius: 999px;
	background: var(--color-border);
	overflow: hidden;
}

.my-lessons__bar-fill {
	height: 100%;
	border-radius: 999px;
	background: var(--color-primary-element, #0082c9);
	transition: width 0.2s ease;
}

.my-lessons__meta {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	gap: 0.35rem 1rem;
	font-size: 0.95rem;
}

.my-lessons__seen {
	color: var(--color-text-maxcontrast);
}

.my-lessons__due {
	color: var(--color-text-maxcontrast);
}

.my-lessons__due--active {
	color: var(--color-primary-element, #0082c9);
	font-weight: 700;
}

.my-lessons__validated-count {
	margin: 0 0 1rem;
	font-size: 1rem;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.my-lessons__exam {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0.45rem 0.75rem;
	padding-top: 0.6rem;
	border-top: 1px solid var(--color-border);
	font-size: 0.95rem;
}

.my-lessons__exam-validated {
	padding: 0.2rem 0.7rem;
	border-radius: 999px;
	background: color-mix(in srgb, var(--color-success, #2e7d32) 18%, var(--color-main-background));
	color: var(--color-main-text);
	font-weight: 700;
	white-space: nowrap;
}

.my-lessons__exam-date,
.my-lessons__exam-best,
.my-lessons__exam-hint {
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
}

.my-lessons__exam-button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 40px;
	padding: 0.4rem 1rem;
	border-radius: var(--border-radius-large, 10px);
	background: var(--color-primary-element, #0082c9);
	color: var(--color-primary-text, #ffffff);
	font-size: 0.95rem;
	font-weight: 700;
	text-decoration: none;
	cursor: pointer;
}

.my-lessons__exam-button:hover,
.my-lessons__exam-button:focus-visible {
	background: var(--color-primary-element-hover, #006fa8);
	color: var(--color-primary-text, #ffffff);
}

.my-lessons__exam-button--retake {
	background: var(--color-main-background);
	border: 1px solid var(--color-primary-element, #0082c9);
	color: var(--color-primary-element, #0082c9);
}

.my-lessons__exam-button--retake:hover,
.my-lessons__exam-button--retake:focus-visible {
	background: var(--color-background-hover);
	color: var(--color-primary-element, #0082c9);
}

.my-lessons__exam-button--blocked,
.my-lessons__exam-button--blocked:hover {
	background: var(--color-background-hover);
	border: 1px solid var(--color-border);
	color: var(--color-text-maxcontrast);
	cursor: not-allowed;
}

.my-lessons__exam-locked {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}
</style>
