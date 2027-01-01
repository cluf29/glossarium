<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<main class="quiz-view">
		<p v-if="phase === 'idle' || phase === 'loading'" class="quiz-view__loading">
			{{ t('glossarium', 'Chargement…') }}
		</p>

		<section v-else-if="phase === 'error'" class="quiz-view__panel">
			<p class="quiz-view__error">{{ error }}</p>
			<div class="quiz-view__actions">
				<NcButton variant="primary" @click="startQuiz">
					{{ t('glossarium', 'Réessayer') }}
				</NcButton>
				<NcButton variant="secondary" @click="goHome">
					{{ t('glossarium', "Retour à l'accueil") }}
				</NcButton>
			</div>
		</section>

		<section v-else-if="phase === 'empty'" class="quiz-view__panel quiz-view__panel--center">
			<p class="quiz-view__empty">{{ t('glossarium', 'Tout est à jour. À demain !') }}</p>
			<NcButton variant="primary" @click="goHome">
				{{ t('glossarium', "Retour à l'accueil") }}
			</NcButton>
		</section>

		<template v-else-if="(phase === 'question' || phase === 'feedback') && question">
			<header class="quiz-view__top">
				<NcButton variant="tertiary" @click="quitOpen = true">
					<template #icon>
						<Close :size="20" />
					</template>
					{{ t('glossarium', 'Quitter') }}
				</NcButton>

				<div class="quiz-view__progress">
					<span class="quiz-view__progress-label">{{ question.index }} / {{ question.total }}</span>
					<div
						class="quiz-view__progress-track"
						role="progressbar"
						:aria-label="t('glossarium', 'Progression du quiz')"
						aria-valuemin="1"
						:aria-valuemax="question.total"
						:aria-valuenow="question.index"
					>
						<div class="quiz-view__progress-fill" :style="{ width: `${progressPercent}%` }" />
					</div>
				</div>
			</header>

			<section class="quiz-view__question">
				<p v-if="isRetryQuestion" class="quiz-view__retry">
					{{ t('glossarium', 'Tu réessaies ce mot') }}
				</p>

				<p class="quiz-view__instruction">
					{{ question.exercise === 'qcm'
						? t('glossarium', 'Choisis la bonne traduction.')
						: t('glossarium', 'Écris le mot en anglais.') }}
				</p>

				<div class="quiz-view__prompt-row">
					<h1 class="quiz-view__prompt">{{ question.prompt }}</h1>
					<ListenButton v-if="question.direction === 'en_fr'" :text="question.prompt" />
				</div>

				<p v-if="error" class="quiz-view__error">{{ error }}</p>

				<div v-if="phase === 'question' && question.exercise === 'qcm'" class="quiz-view__options">
					<button
						v-for="option in question.options ?? []"
						:key="option.wordId"
						type="button"
						class="quiz-view__option"
						:disabled="submitting"
						@click="chooseOption(option.wordId)"
					>
						{{ option.text }}
					</button>
				</div>

				<div v-else-if="phase === 'question' && question.exercise === 'typing'" class="quiz-view__typing">
					<input
						v-model="typingAnswer"
						type="text"
						class="quiz-view__input"
						:placeholder="t('glossarium', 'Ta réponse en anglais')"
						:aria-label="t('glossarium', 'Réponse en anglais')"
						autocomplete="off"
						autocapitalize="off"
						spellcheck="false"
						:disabled="submitting"
						@keyup.enter="submitTyping"
					>
					<NcButton
						variant="primary"
						:disabled="submitting || typingAnswer.trim() === ''"
						@click="submitTyping"
					>
						{{ t('glossarium', 'Valider') }}
					</NcButton>
				</div>

				<div
					v-if="phase === 'feedback' && feedback"
					class="quiz-view__feedback"
					:class="feedback.correct ? 'quiz-view__feedback--correct' : 'quiz-view__feedback--wrong'"
				>
					<p class="quiz-view__feedback-title">
						{{ feedback.correct ? t('glossarium', 'Bravo !') : t('glossarium', 'Presque !') }}
					</p>

					<p v-if="!feedback.correct" class="quiz-view__feedback-answer">
						{{ t('glossarium', 'La bonne réponse était :') }}
						<strong>{{ feedback.expected }}</strong>
					</p>

					<div v-if="feedbackExampleSource || feedbackExampleTarget" class="quiz-view__example">
						<p v-if="feedbackExampleSource" class="quiz-view__example-source">{{ feedbackExampleSource }}</p>
						<p v-if="feedbackExampleTarget" class="quiz-view__example-target">{{ feedbackExampleTarget }}</p>
					</div>

					<p v-if="!feedback.correct" class="quiz-view__feedback-note">
						{{ t('glossarium', 'Pas grave : on reverra ce mot à la fin.') }}
					</p>

					<div class="quiz-view__feedback-actions">
						<ListenButton v-if="feedbackEnglishWord !== ''" :text="feedbackEnglishWord" />
						<NcButton variant="primary" :disabled="submitting" @click="goNext">
							{{ t('glossarium', 'Suivant') }}
						</NcButton>
					</div>
				</div>
			</section>
		</template>

		<section v-else-if="phase === 'summary' && summary" class="quiz-view__summary">
			<h1 class="quiz-view__summary-title">{{ t('glossarium', 'Session terminée !') }}</h1>

			<div class="quiz-view__score">
				<span class="quiz-view__score-value">{{ summary.firstTryCorrect }} / {{ summary.total }}</span>
				<span class="quiz-view__score-label">{{ scoreLabel }}</span>
			</div>

			<div v-if="summary.wrongWords.length > 0" class="quiz-view__missed">
				<h2 class="quiz-view__missed-title">{{ t('glossarium', 'Les mots à revoir') }}</h2>
				<ul class="quiz-view__missed-list">
					<li
						v-for="word in summary.wrongWords"
						:key="word.wordId"
						class="quiz-view__missed-item"
					>
						<span class="quiz-view__missed-source">{{ word.sourceText }}</span>
						<ListenButton :text="word.sourceText" />
						<span class="quiz-view__missed-target">→ {{ word.targetText }}</span>
					</li>
				</ul>
			</div>
			<p v-else class="quiz-view__perfect">
				{{ t('glossarium', 'Tous les mots du premier coup, super !') }}
			</p>

			<NcButton variant="primary" class="quiz-view__home" @click="goHome">
				{{ t('glossarium', "Retour à l'accueil") }}
			</NcButton>
		</section>

		<ConfirmDialog
			:open="quitOpen"
			:name="t('glossarium', 'Quitter le quiz ?')"
			:message="t('glossarium', 'Ta session est gardée : tu pourras continuer plus tard.')"
			:confirmLabel="t('glossarium', 'Quitter')"
			:cancelLabel="t('glossarium', 'Continuer le quiz')"
			@close="quitOpen = false"
			@confirm="confirmQuit"
		/>
	</main>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { translate as t } from '@nextcloud/l10n'
import { storeToRefs } from 'pinia'
import NcButton from '@nextcloud/vue/components/NcButton'
import Close from 'vue-material-design-icons/Close.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import ListenButton from '@/components/ListenButton.vue'
import { useQuizStore } from '@/stores/quizStore'

const router = useRouter()
const store = useQuizStore()
const { phase, question, feedback, summary, error, submitting, isRetryQuestion, currentWord } = storeToRefs(store)

const typingAnswer = ref('')
const quitOpen = ref(false)

const progressPercent = computed(() => {
	const current = question.value
	if (!current || current.total <= 0) {
		return 0
	}
	return Math.min(100, Math.round((current.index / current.total) * 100))
})

const feedbackExampleSource = computed(() => currentWord.value?.exampleSource ?? '')
const feedbackExampleTarget = computed(() => currentWord.value?.exampleTarget ?? '')

const feedbackEnglishWord = computed(() => {
	if (currentWord.value !== null) {
		return currentWord.value.sourceText
	}
	const current = question.value
	if (current === null) {
		return ''
	}
	if (current.direction === 'en_fr') {
		return current.prompt
	}
	return feedback.value?.expected ?? ''
})

const scoreLabel = computed(() => {
	const total = summary.value?.total ?? 0
	return total === 1
		? t('glossarium', 'mot réussi du premier coup')
		: t('glossarium', 'mots réussis du premier coup')
})

onMounted(() => {
	void startQuiz()
})

async function startQuiz(): Promise<void> {
	typingAnswer.value = ''
	quitOpen.value = false
	await store.start()
}

function chooseOption(wordId: number): void {
	void store.answer(wordId)
}

function submitTyping(): void {
	const value = typingAnswer.value.trim()
	if (value === '' || submitting.value) {
		return
	}
	void store.answer(value)
}

function goNext(): void {
	typingAnswer.value = ''
	store.next()
}

function confirmQuit(): void {
	quitOpen.value = false
	void router.push({ name: 'learn' })
}

function goHome(): void {
	void router.push({ name: 'learn' })
}
</script>

<style scoped>
.quiz-view {
	box-sizing: border-box;
	width: 100%;
	max-width: 760px;
	margin: 0 auto;
	padding: clamp(16px, 4vw, 32px);
}

.quiz-view__loading {
	color: var(--color-text-maxcontrast);
}

.quiz-view__panel {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 1rem;
	padding: clamp(16px, 4vw, 28px);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 16px);
	background: var(--color-main-background);
}

.quiz-view__panel--center {
	align-items: center;
	text-align: center;
}

.quiz-view__empty {
	margin: 0;
	font-size: 1.25rem;
	font-weight: 600;
}

.quiz-view__error {
	color: var(--color-error-text);
}

.quiz-view__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 0.75rem;
}

.quiz-view__top {
	display: flex;
	align-items: center;
	gap: 1rem;
	margin-bottom: 1.5rem;
}

.quiz-view__progress {
	flex: 1;
	display: flex;
	flex-direction: column;
	gap: 0.35rem;
	min-width: 0;
}

.quiz-view__progress-label {
	font-size: 0.9rem;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	text-align: right;
}

.quiz-view__progress-track {
	height: 10px;
	border-radius: 999px;
	background: var(--color-border);
	overflow: hidden;
}

.quiz-view__progress-fill {
	height: 100%;
	border-radius: 999px;
	background: var(--color-primary-element, #0082c9);
	transition: width 0.2s ease;
}

.quiz-view__question {
	display: flex;
	flex-direction: column;
	gap: 1rem;
}

.quiz-view__retry {
	align-self: flex-start;
	margin: 0;
	padding: 0.25rem 0.75rem;
	border-radius: 999px;
	background: color-mix(in srgb, var(--color-warning, #f0ad4e) 22%, var(--color-main-background));
	font-size: 0.9rem;
	font-weight: 600;
}

.quiz-view__instruction {
	margin: 0;
	font-size: 1.05rem;
	color: var(--color-text-maxcontrast);
}

.quiz-view__prompt-row {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0.75rem 1rem;
}

.quiz-view__prompt {
	margin: 0;
	font-size: clamp(1.9rem, 6vw, 2.8rem);
	line-height: 1.15;
	word-break: break-word;
}

.quiz-view__options {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
	gap: 0.75rem;
}

.quiz-view__option {
	min-height: 72px;
	padding: 0.9rem 1rem;
	border: 2px solid var(--color-border);
	border-radius: var(--border-radius-large, 14px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 1.15rem;
	font-weight: 600;
	cursor: pointer;
	word-break: break-word;
}

.quiz-view__option:hover,
.quiz-view__option:focus-visible {
	border-color: var(--color-primary-element, #0082c9);
	background: var(--color-background-hover);
}

.quiz-view__option:disabled {
	opacity: 0.6;
	cursor: wait;
}

.quiz-view__typing {
	display: flex;
	flex-wrap: wrap;
	gap: 0.75rem;
}

.quiz-view__input {
	flex: 1;
	min-width: min(220px, 100%);
	min-height: 52px;
	padding: 0.6rem 0.9rem;
	border: 2px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 1.15rem;
	box-sizing: border-box;
}

.quiz-view__input:focus-visible {
	border-color: var(--color-primary-element, #0082c9);
	outline: none;
}

.quiz-view__feedback {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
	padding: 1rem 1.25rem;
	border-radius: var(--border-radius-large, 14px);
	color: #ffffff;
}

.quiz-view__feedback--correct {
	background: var(--color-success, #2e7d32);
}

.quiz-view__feedback--wrong {
	background: var(--color-error, #c62828);
}

.quiz-view__feedback-title {
	margin: 0;
	font-size: 1.4rem;
	font-weight: 700;
}

.quiz-view__feedback-answer {
	margin: 0;
	font-size: 1.05rem;
}

.quiz-view__feedback-note {
	margin: 0;
	font-size: 0.95rem;
	opacity: 0.95;
}

.quiz-view__example {
	display: flex;
	flex-direction: column;
	gap: 0.2rem;
	padding: 0.65rem 0.85rem;
	border-radius: var(--border-radius, 8px);
	background: rgba(255, 255, 255, 0.16);
}

.quiz-view__example-source {
	margin: 0;
	font-size: 1.05rem;
	font-style: italic;
}

.quiz-view__example-target {
	margin: 0;
	font-size: 0.95rem;
	opacity: 0.95;
}

.quiz-view__feedback-actions {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: flex-end;
	gap: 0.75rem;
	margin-top: 0.25rem;
}

.quiz-view__summary {
	display: flex;
	flex-direction: column;
	gap: 1.25rem;
	padding: clamp(16px, 4vw, 28px);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 16px);
	background: var(--color-main-background);
}

.quiz-view__summary-title {
	margin: 0;
	font-size: clamp(1.5rem, 4vw, 2rem);
}

.quiz-view__score {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 0.25rem;
	padding: 1rem;
	border-radius: var(--border-radius-large, 12px);
	background: color-mix(in srgb, var(--color-primary-element, #0082c9) 10%, var(--color-main-background));
	text-align: center;
}

.quiz-view__score-value {
	font-size: clamp(2.2rem, 8vw, 3rem);
	font-weight: 700;
	line-height: 1;
}

.quiz-view__score-label {
	font-size: 1rem;
	color: var(--color-text-maxcontrast);
}

.quiz-view__missed-title {
	margin: 0 0 0.5rem;
	font-size: 1.15rem;
}

.quiz-view__missed-list {
	list-style: none;
	padding: 0;
	margin: 0;
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
}

.quiz-view__missed-item {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0.5rem 0.75rem;
	padding: 0.65rem 0.85rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius, 10px);
}

.quiz-view__missed-source {
	font-weight: 700;
	font-size: 1.05rem;
}

.quiz-view__missed-target {
	color: var(--color-text-maxcontrast);
}

.quiz-view__perfect {
	margin: 0;
	font-size: 1.05rem;
	font-weight: 600;
}

.quiz-view__home {
	align-self: flex-start;
	min-height: 48px;
}

@media (max-width: 480px) {
	.quiz-view__top {
		flex-wrap: wrap;
	}

	.quiz-view__progress {
		flex-basis: 100%;
		order: 2;
	}

	.quiz-view__progress-label {
		text-align: left;
	}

	.quiz-view__feedback-actions {
		justify-content: flex-start;
	}

	.quiz-view__home {
		align-self: stretch;
	}
}
</style>
