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
				<NcButton variant="secondary" @click="goBack">
					{{ backLabel }}
				</NcButton>
			</div>
		</section>

		<section v-else-if="phase === 'empty'" class="quiz-view__panel quiz-view__panel--center">
			<p class="quiz-view__empty">
				{{ isExam ? t('glossarium', 'Examen annulé') : t('glossarium', 'Tout est à jour. À demain !') }}
			</p>
			<NcButton variant="primary" @click="goBack">
				{{ backLabel }}
			</NcButton>
		</section>

		<template v-else-if="(phase === 'question' || phase === 'feedback') && question">
			<header v-if="isExam" class="quiz-view__exam-header">
				<h1 class="quiz-view__exam-title">{{ examTitle }}</h1>
				<p v-if="exam" class="quiz-view__exam-goal">{{ examGoal }}</p>
			</header>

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
						:aria-label="isExam
							? t('glossarium', 'Progression de l’examen')
							: t('glossarium', 'Progression du quiz')"
						aria-valuemin="1"
						:aria-valuemax="question.total"
						:aria-valuenow="question.index"
					>
						<div class="quiz-view__progress-fill" :style="{ width: `${progressPercent}%` }" />
					</div>
				</div>

				<SoundToggle />
			</header>

			<section class="quiz-view__question">
				<p v-if="isRetryQuestion" class="quiz-view__retry">
					{{ t('glossarium', 'Tu réessaies ce mot') }}
				</p>

				<p class="quiz-view__instruction">{{ instruction }}</p>

				<div class="quiz-view__prompt-row">
					<h1 class="quiz-view__prompt">{{ question.prompt }}</h1>
					<template v-if="!isExam">
						<ListenButton v-if="question.direction === 'en_fr'" :text="question.prompt" />
						<ListenButton
							v-else-if="question.exercise === 'dictation' && question.spokenText"
							:text="question.spokenText"
							conceal
						/>
					</template>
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

				<div v-else-if="phase === 'question' && isTypingQuestion" class="quiz-view__typing">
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
					:class="[
						feedback.correct ? 'quiz-view__feedback--correct' : 'quiz-view__feedback--wrong',
						{ 'quiz-view__feedback--pop': !reducedMotion },
					]"
				>
					<p class="quiz-view__feedback-title">{{ feedbackTitle }}</p>

					<p v-if="!feedback.correct" class="quiz-view__feedback-answer">
						{{ t('glossarium', 'La bonne réponse était :') }}
						<strong>{{ feedback.expected }}</strong>
					</p>

					<div v-if="feedbackExampleSource || feedbackExampleTarget" class="quiz-view__example">
						<p v-if="feedbackExampleSource" class="quiz-view__example-source">{{ feedbackExampleSource }}</p>
						<p v-if="feedbackExampleTarget" class="quiz-view__example-target">{{ feedbackExampleTarget }}</p>
					</div>

					<p v-if="!feedback.correct && !isExam" class="quiz-view__feedback-note">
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
			<div v-if="showConfetti" class="quiz-view__confetti" aria-hidden="true">
				<span
					v-for="piece in confettiPieces"
					:key="piece"
					class="quiz-view__confetti-piece"
					:style="confettiStyle(piece)"
				/>
			</div>

			<h1 class="quiz-view__summary-title">{{ summaryTitle }}</h1>

			<p v-if="examCancelled" class="quiz-view__exam-cancelled">
				{{ t('glossarium', 'La leçon n’est plus disponible.') }}
			</p>

			<div v-if="!examCancelled" class="quiz-view__score">
				<span class="quiz-view__score-value">{{ summary.firstTryCorrect }} / {{ summary.total }}</span>
				<span class="quiz-view__score-label">{{ scoreLabel }}</span>
			</div>

			<div
				v-if="summaryExam && !examCancelled"
				class="quiz-view__exam-panel"
				:class="summaryExam.passed ? 'quiz-view__exam-panel--passed' : 'quiz-view__exam-panel--failed'"
			>
				<p v-if="!summaryExam.passed" class="quiz-view__exam-required">{{ examRequiredText }}</p>
				<p
					v-if="summaryExam.passed && !summaryExam.alreadyValidated"
					class="quiz-view__exam-badge"
				>
					{{ t('glossarium', 'Leçon validée 🏅') }}
				</p>
				<p v-else-if="summaryExam.passed" class="quiz-view__exam-again">
					{{ t('glossarium', 'Encore réussi !') }}
				</p>
				<p v-if="!summaryExam.passed" class="quiz-view__exam-retry">
					{{ t('glossarium', 'La leçon est remise à zéro : refais ses mots dans ta session, puis repasse l’examen.') }}
				</p>
			</div>

			<div v-if="!examCancelled && showRewards" class="quiz-view__rewards">
				<p v-if="summary.xpGained != null" class="quiz-view__xp">
					+{{ summary.xpGained }} XP
				</p>
				<LevelBar v-if="summary.gamification" :gamification="summary.gamification" />
				<p v-if="summary.gamification" class="quiz-view__streak">
					<span aria-hidden="true">🔥</span> {{ streakLabel }}
				</p>
				<MascotBubble :message="cocoMessage" :mood="cocoMood" />
			</div>

			<div v-if="!examCancelled && summary.wrongWords.length > 0" class="quiz-view__missed">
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
			<p v-else-if="!examCancelled" class="quiz-view__perfect">
				{{ t('glossarium', 'Tous les mots du premier coup, super !') }}
			</p>

			<div class="quiz-view__summary-actions">
				<template v-if="isExam">
					<NcButton variant="primary" class="quiz-view__home" @click="goLessons">
						{{ t('glossarium', 'Retour à Mes leçons') }}
					</NcButton>
					<NcButton variant="secondary" class="quiz-view__home" @click="goHome">
						{{ t('glossarium', 'Accueil') }}
					</NcButton>
				</template>
				<NcButton v-else variant="primary" class="quiz-view__home" @click="goHome">
					{{ t('glossarium', "Retour à l'accueil") }}
				</NcButton>
			</div>
		</section>

		<ConfirmDialog
			:open="quitOpen"
			:name="isExam ? t('glossarium', 'Quitter l’examen ?') : t('glossarium', 'Quitter le quiz ?')"
			:message="isExam
				? t('glossarium', 'Ta tentative est gardée : tu pourras reprendre l’examen plus tard.')
				: t('glossarium', 'Ta session est gardée : tu pourras continuer plus tard.')"
			:confirmLabel="t('glossarium', 'Quitter')"
			:cancelLabel="isExam ? t('glossarium', 'Continuer l’examen') : t('glossarium', 'Continuer le quiz')"
			@close="quitOpen = false"
			@confirm="confirmQuit"
		/>
	</main>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { translate as t } from '@nextcloud/l10n'
import { storeToRefs } from 'pinia'
import NcButton from '@nextcloud/vue/components/NcButton'
import Close from 'vue-material-design-icons/Close.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import LevelBar from '@/components/LevelBar.vue'
import ListenButton from '@/components/ListenButton.vue'
import MascotBubble from '@/components/MascotBubble.vue'
import SoundToggle from '@/components/SoundToggle.vue'
import { useQuizStore } from '@/stores/quizStore'
import { correctMessage, mascotMessage, wrongMessage, type MascotMood } from '@/utils/encouragements'
import { streakText } from '@/utils/gamification'
import { prefersReducedMotion } from '@/utils/motion'
import { playSuccessSound } from '@/utils/sound'
import { speak } from '@/utils/speech'

const props = defineProps<{
	examLessonId?: number | string | null
}>()

const router = useRouter()
const store = useQuizStore()
const {
	phase,
	question,
	feedback,
	summary,
	error,
	submitting,
	isRetryQuestion,
	currentWord,
	lessonTitle,
	exam,
} = storeToRefs(store)

const typingAnswer = ref('')
const quitOpen = ref(false)
const reducedMotion = prefersReducedMotion()
const confettiPieces = Array.from({ length: 12 }, (_, index) => index + 1)
const CONFETTI_COLORS = ['#e91e63', '#ff9800', '#ffeb3b', '#4caf50', '#2196f3', '#9c27b0']

const examLessonId = computed<number | null>(() => {
	const raw = props.examLessonId
	if (raw === undefined || raw === null || raw === '') {
		return null
	}
	const value = Number(raw)
	return Number.isFinite(value) && value > 0 ? value : null
})

const isExam = computed(() => examLessonId.value !== null)

const summaryExam = computed(() => summary.value?.exam ?? null)

const examCancelled = computed(() => (
	summaryExam.value !== null && (summary.value?.total ?? 0) <= 0
))

const showRewards = computed(() => (
	summary.value !== null
	&& (summary.value.gamification !== undefined || summary.value.xpGained != null)
))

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

const feedbackTitle = computed(() => {
	const value = feedback.value
	if (value === null) {
		return ''
	}
	if (value.correct) {
		return correctMessage(question.value?.wordId ?? 0)
	}
	return wrongMessage()
})

const isTypingQuestion = computed(() => (
	question.value !== null
	&& (question.value.exercise === 'typing' || question.value.exercise === 'dictation')
))

const instruction = computed(() => {
	const current = question.value
	if (current === null) {
		return ''
	}
	if (current.exercise === 'qcm') {
		return t('glossarium', 'Choisis la bonne traduction.')
	}
	if (current.exercise === 'dictation') {
		return isExam.value
			? t('glossarium', 'Écris le mot en anglais.')
			: t('glossarium', 'Écoute et écris le mot en anglais.')
	}
	return t('glossarium', 'Écris le mot en anglais.')
})

const examTitle = computed(() => {
	const title = lessonTitle.value
	if (title) {
		return t('glossarium', 'Examen — {title}', { title })
	}
	return t('glossarium', 'Examen')
})

const examGoal = computed(() => {
	const info = exam.value
	if (!info) {
		return ''
	}
	return t('glossarium', 'Objectif : {required} / {total} bonnes réponses pour valider la leçon.', {
		required: info.required,
		total: info.total,
	})
})

const backLabel = computed(() => (
	isExam.value
		? t('glossarium', 'Retour à Mes leçons')
		: t('glossarium', "Retour à l'accueil")
))

const summaryTitle = computed(() => {
	if (summaryExam.value === null) {
		return t('glossarium', 'Session terminée !')
	}
	if ((summary.value?.total ?? 0) <= 0) {
		return t('glossarium', 'Examen annulé')
	}
	return summaryExam.value.passed
		? t('glossarium', 'Examen réussi !')
		: t('glossarium', 'Examen terminé')
})

const scoreLabel = computed(() => {
	const preview = summaryExam.value
	if (preview !== null) {
		return t('glossarium', '{percent} % de bonnes réponses', { percent: preview.percent })
	}
	const total = summary.value?.total ?? 0
	return total === 1
		? t('glossarium', 'mot réussi du premier coup')
		: t('glossarium', 'mots réussis du premier coup')
})

const examRequiredText = computed(() => {
	const preview = summaryExam.value
	const value = summary.value
	if (preview === null || !value) {
		return ''
	}
	return t('glossarium', 'Il te faut {required}/{total}, tu as {correct}/{total}.', {
		required: preview.required,
		total: value.total,
		correct: value.firstTryCorrect,
	})
})

const streakLabel = computed(() => {
	const gamification = summary.value?.gamification
	return gamification ? streakText(gamification.streak) : ''
})

const cocoMood = computed<MascotMood>(() => {
	if (summaryExam.value !== null) {
		return summaryExam.value.passed ? 'examPassed' : 'examFailed'
	}
	const value = summary.value
	if (value && value.total > 0 && value.wrongWords.length === 0) {
		return 'summaryPerfect'
	}
	return 'summaryNormal'
})

const cocoMessage = computed(() => {
	const value = summary.value
	if (!value) {
		return ''
	}
	if (value.exam) {
		return mascotMessage(cocoMood.value, value.exam.lessonId ?? 0)
	}
	return mascotMessage(cocoMood.value, value.firstTryCorrect + value.total)
})

const showConfetti = computed(() => {
	if (reducedMotion) {
		return false
	}
	const value = summary.value
	if (!value) {
		return false
	}
	if (value.exam) {
		return value.total > 0 && value.exam.passed === true
	}
	return value.total > 0 && value.wrongWords.length === 0
})

onMounted(() => {
	void startQuiz()
})

watch(feedback, (value) => {
	if (value !== null && value.correct && !reducedMotion) {
		playSuccessSound()
	}
})

// Daily dictation: the English word is read once when the question appears,
// then the child can replay it with the Écouter button as often as needed.
// In an exam the audio is withheld until the answer is validated: it is the
// hint shown with the correction, not given away with the question.
watch(
	() => question.value,
	(current) => {
		if (isExam.value || current === null || current.exercise !== 'dictation') {
			return
		}
		const spoken = current.spokenText ?? ''
		if (spoken !== '') {
			speak(spoken)
		}
	},
	{ immediate: true },
)

async function startQuiz(): Promise<void> {
	typingAnswer.value = ''
	quitOpen.value = false
	if (examLessonId.value !== null) {
		await store.startExam(examLessonId.value)
	} else {
		await store.start()
	}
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
	if (isExam.value) {
		void router.push({ name: 'learn-lessons' })
		return
	}
	void router.push({ name: 'learn' })
}

function goLessons(): void {
	void router.push({ name: 'learn-lessons' })
}

function goHome(): void {
	void router.push({ name: 'learn' })
}

function goBack(): void {
	if (isExam.value) {
		goLessons()
		return
	}
	goHome()
}

function confettiStyle(piece: number): Record<string, string> {
	const left = (piece * 8) % 100
	const delay = ((piece * 37) % 40) / 100
	const duration = 1.2 + ((piece * 13) % 5) / 10
	const color = CONFETTI_COLORS[piece % CONFETTI_COLORS.length]
	return {
		'--confetti-left': `${left}%`,
		'--confetti-delay': `${delay}s`,
		'--confetti-duration': `${duration}s`,
		'--confetti-color': color,
	}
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

.quiz-view__exam-header {
	margin-bottom: 0.75rem;
}

.quiz-view__exam-title {
	margin: 0;
	font-size: clamp(1.35rem, 4vw, 1.8rem);
}

.quiz-view__exam-goal {
	margin: 0.25rem 0 0;
	font-size: 0.95rem;
	color: var(--color-text-maxcontrast);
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

.quiz-view__feedback--pop {
	animation: quiz-feedback-pop 0.28s ease-out;
}

@keyframes quiz-feedback-pop {
	0% {
		transform: scale(0.92);
	}

	60% {
		transform: scale(1.03);
	}

	100% {
		transform: scale(1);
	}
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
	position: relative;
	overflow: hidden;
	display: flex;
	flex-direction: column;
	gap: 1.25rem;
	padding: clamp(16px, 4vw, 28px);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 16px);
	background: var(--color-main-background);
}

.quiz-view__confetti {
	position: absolute;
	inset: 0;
	overflow: hidden;
	pointer-events: none;
}

.quiz-view__confetti-piece {
	position: absolute;
	top: -16px;
	left: var(--confetti-left, 50%);
	width: 9px;
	height: 14px;
	border-radius: 2px;
	background: var(--confetti-color, var(--color-primary-element, #0082c9));
	animation: quiz-confetti-fall var(--confetti-duration, 1.4s) ease-in var(--confetti-delay, 0s) forwards;
}

@keyframes quiz-confetti-fall {
	0% {
		transform: translateY(-20px) rotate(0deg);
		opacity: 1;
	}

	100% {
		transform: translateY(420px) rotate(540deg);
		opacity: 0;
	}
}

.quiz-view__summary-title {
	margin: 0;
	font-size: clamp(1.5rem, 4vw, 2rem);
}

.quiz-view__exam-cancelled {
	margin: 0;
	color: var(--color-text-maxcontrast);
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

.quiz-view__exam-panel {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
	padding: 1rem 1.25rem;
	border-radius: var(--border-radius-large, 14px);
}

.quiz-view__exam-panel--passed {
	border: 1px solid var(--color-success, #2e7d32);
	background: color-mix(in srgb, var(--color-success, #2e7d32) 16%, var(--color-main-background));
}

.quiz-view__exam-panel--failed {
	border: 1px solid var(--color-error, #c62828);
	background: color-mix(in srgb, var(--color-error, #c62828) 12%, var(--color-main-background));
}

.quiz-view__exam-panel p {
	margin: 0;
}

.quiz-view__exam-badge {
	font-size: 1.35rem;
	font-weight: 700;
}

.quiz-view__exam-again {
	font-size: 1.2rem;
	font-weight: 700;
}

.quiz-view__exam-required {
	font-size: 1.05rem;
	font-weight: 600;
}

.quiz-view__exam-retry {
	font-size: 1rem;
}

.quiz-view__rewards {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
	padding: 1rem 1.25rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 14px);
}

.quiz-view__xp {
	margin: 0;
	font-size: 1.4rem;
	font-weight: 700;
	color: var(--color-success, #2e7d32);
}

.quiz-view__streak {
	margin: 0;
	font-size: 1rem;
	font-weight: 600;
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

.quiz-view__summary-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 0.75rem;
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

@media (prefers-reduced-motion: reduce) {
	.quiz-view__progress-fill {
		transition: none;
	}

	.quiz-view__feedback--pop {
		animation: none;
	}

	.quiz-view__confetti {
		display: none;
	}

	.quiz-view__confetti-piece {
		animation: none;
	}
}
</style>
