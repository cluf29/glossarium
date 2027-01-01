<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<main class="my-words">
		<header class="my-words__header">
			<router-link :to="{ name: 'learn' }" class="my-words__back">
				<ArrowLeft :size="20" />
				{{ t('glossarium', 'Accueil') }}
			</router-link>
			<h1>{{ t('glossarium', 'Mes mots') }}</h1>
		</header>

		<p v-if="loading" class="my-words__loading">{{ t('glossarium', 'Chargement…') }}</p>
		<p v-else-if="errorMsg" class="my-words__error">{{ errorMsg }}</p>

		<template v-else>
			<div v-if="groups.length === 0" class="my-words__empty">
				<p>{{ t('glossarium', 'Tu n’as pas encore vu de mots. Commence un quiz pour en découvrir !') }}</p>
				<router-link :to="{ name: 'quiz' }" class="my-words__start">
					{{ t('glossarium', 'Commencer') }}
				</router-link>
			</div>

			<section
				v-for="group in groups"
				:key="group.lesson.id"
				class="my-words__lesson"
			>
				<div class="my-words__lesson-head">
					<h2 class="my-words__lesson-title">{{ group.lesson.title }}</h2>
					<span class="my-words__lesson-count">
						{{ t('glossarium', '{seen} / {total} mots vus', {
							seen: group.words.length,
							total: group.lesson.words.length,
						}) }}
					</span>
				</div>

				<ul class="my-words__list">
					<li
						v-for="word in group.words"
						:key="word.id"
						class="my-words__word"
					>
						<div class="my-words__word-head">
							<div class="my-words__pair">
								<span class="my-words__source">{{ word.sourceText }}</span>
								<span class="my-words__target">{{ word.targetText }}</span>
							</div>
							<div class="my-words__word-actions">
								<ListenButton :text="word.sourceText" />
								<span
									class="my-words__state"
									:class="`my-words__state--${wordState(word)}`"
								>
									{{ stateLabel(word) }}
								</span>
							</div>
						</div>
						<div v-if="word.exampleSource || word.exampleTarget" class="my-words__example">
							<p v-if="word.exampleSource" class="my-words__example-source">{{ word.exampleSource }}</p>
							<p v-if="word.exampleTarget" class="my-words__example-target">{{ word.exampleTarget }}</p>
						</div>
					</li>
				</ul>
			</section>
		</template>
	</main>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import ArrowLeft from 'vue-material-design-icons/ArrowLeft.vue'
import ListenButton from '@/components/ListenButton.vue'
import { getLesson, listLessons } from '@/api/client'
import { errorMessage } from '@/utils/errorMessage'
import type { LessonDetail, Word } from '@/types/api'

type WordState = 'due' | 'learning' | 'mastered'

interface LessonGroup {
	lesson: LessonDetail
	words: Word[]
}

const lessons = ref<LessonDetail[]>([])
const loading = ref(true)
const errorMsg = ref('')

const groups = computed<LessonGroup[]>(() => lessons.value
	.map(lesson => ({
		lesson,
		words: lesson.words.filter(word => word.seen === true),
	}))
	.filter(group => group.words.length > 0))

onMounted(() => {
	void load()
})

async function load(): Promise<void> {
	loading.value = true
	errorMsg.value = ''
	try {
		const summaries = await listLessons()
		lessons.value = await Promise.all(summaries.map(lesson => getLesson(lesson.id)))
	} catch (e) {
		errorMsg.value = errorMessage(e, t('glossarium', 'Impossible de charger tes mots'))
	} finally {
		loading.value = false
	}
}

function localToday(): string {
	const now = new Date()
	const year = now.getFullYear()
	const month = String(now.getMonth() + 1).padStart(2, '0')
	const day = String(now.getDate()).padStart(2, '0')
	return `${year}-${month}-${day}`
}

function wordState(word: Word): WordState {
	if (typeof word.dueDate === 'string' && word.dueDate !== '' && word.dueDate <= localToday()) {
		return 'due'
	}
	if ((word.box ?? 0) >= 5) {
		return 'mastered'
	}
	return 'learning'
}

function stateLabel(word: Word): string {
	const state = wordState(word)
	if (state === 'due') {
		return t('glossarium', 'À revoir')
	}
	if (state === 'mastered') {
		return t('glossarium', 'Su')
	}
	return t('glossarium', 'En cours')
}
</script>

<style scoped>
.my-words {
	box-sizing: border-box;
	width: 100%;
	max-width: 760px;
	margin: 0 auto;
	padding: clamp(16px, 4vw, 32px);
}

.my-words__header {
	margin-bottom: 1.5rem;
}

.my-words__back {
	display: inline-flex;
	align-items: center;
	gap: 0.35rem;
	margin-bottom: 0.75rem;
	font-size: 0.95rem;
	text-decoration: none;
}

.my-words__header h1 {
	margin: 0;
	font-size: clamp(1.5rem, 4vw, 2rem);
}

.my-words__loading {
	color: var(--color-text-maxcontrast);
}

.my-words__error {
	color: var(--color-error-text);
}

.my-words__empty {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 0.75rem;
	color: var(--color-text-maxcontrast);
}

.my-words__start {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 48px;
	padding: 0.65rem 1.3rem;
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-primary-element, #0082c9);
	color: var(--color-primary-text, #ffffff);
	font-weight: 700;
	text-decoration: none;
}

.my-words__lesson {
	margin-bottom: 1.75rem;
}

.my-words__lesson-head {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	justify-content: space-between;
	gap: 0.35rem 1rem;
	margin-bottom: 0.6rem;
}

.my-words__lesson-title {
	margin: 0;
	font-size: 1.15rem;
}

.my-words__lesson-count {
	font-size: 0.9rem;
	color: var(--color-text-maxcontrast);
}

.my-words__list {
	list-style: none;
	padding: 0;
	margin: 0;
	display: flex;
	flex-direction: column;
	gap: 0.6rem;
}

.my-words__word {
	display: flex;
	flex-direction: column;
	gap: 0.45rem;
	padding: 0.75rem 1rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-main-background);
}

.my-words__word-head {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 0.5rem 1rem;
}

.my-words__pair {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 0.35rem 0.75rem;
	min-width: 0;
}

.my-words__source {
	font-size: 1.1rem;
	font-weight: 700;
	word-break: break-word;
}

.my-words__target {
	font-size: 1rem;
	color: var(--color-text-maxcontrast);
	word-break: break-word;
}

.my-words__word-actions {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0.5rem;
}

.my-words__state {
	padding: 0.2rem 0.7rem;
	border-radius: 999px;
	font-size: 0.85rem;
	font-weight: 700;
	white-space: nowrap;
	color: #ffffff;
}

.my-words__state--due {
	background: var(--color-error, #c62828);
}

.my-words__state--learning {
	background: var(--color-primary-element, #0082c9);
}

.my-words__state--mastered {
	background: var(--color-success, #2e7d32);
}

.my-words__example {
	display: flex;
	flex-direction: column;
	gap: 0.15rem;
	padding-left: 0.6rem;
	border-left: 2px solid var(--color-border);
}

.my-words__example p {
	margin: 0;
	font-size: 0.9rem;
	color: var(--color-text-maxcontrast);
}

.my-words__example-source {
	font-style: italic;
}
</style>
