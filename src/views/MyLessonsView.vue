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

const currentLessonId = computed<number | null>(() => {
	const current = progress.value?.lessons.find(lesson => lesson.seen < lesson.total)
	return current?.lessonId ?? null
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
</style>
