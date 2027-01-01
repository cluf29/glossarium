<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<main class="home-view">
		<header class="home-view__header">
			<h1>{{ t('glossarium', 'Bonjour !') }}</h1>
			<p class="home-view__intro">{{ t('glossarium', 'Prêt pour ta session de vocabulaire ?') }}</p>
		</header>

		<p v-if="loading" class="home-view__loading">{{ t('glossarium', 'Chargement…') }}</p>

		<div v-else-if="errorMsg" class="home-view__error-box">
			<p class="home-view__error">{{ errorMsg }}</p>
			<button type="button" class="home-view__retry" @click="load">
				{{ t('glossarium', 'Réessayer') }}
			</button>
		</div>

		<template v-else-if="home">
			<template v-if="home.gamification">
				<MascotBubble :message="cocoMessage" class="home-view__mascot" />
				<GamificationHeader :gamification="home.gamification" class="home-view__gamification" />
			</template>

			<section class="home-view__card">
				<h2 class="home-view__card-title">{{ t('glossarium', 'Aujourd’hui') }}</h2>

				<template v-if="showWork">
					<div class="home-view__counts">
						<div class="home-view__count home-view__count--due">
							<span class="home-view__count-value">{{ home.dueToday }}</span>
							<span class="home-view__count-label">{{ dueLabel }}</span>
						</div>
						<div class="home-view__count home-view__count--new">
							<span class="home-view__count-value">{{ home.newAvailable }}</span>
							<span class="home-view__count-label">{{ newLabel }}</span>
						</div>
					</div>

					<div v-if="home.currentLesson" class="home-view__lesson">
						<div class="home-view__lesson-head">
							<span class="home-view__lesson-name">{{ home.currentLesson.title }}</span>
							<span class="home-view__lesson-count">
								{{ t('glossarium', '{seen} / {total} mots vus', {
									seen: home.currentLesson.seen,
									total: home.currentLesson.total,
								}) }}
							</span>
						</div>
						<div
							class="home-view__bar"
							role="progressbar"
							:aria-label="t('glossarium', 'Avancement de la leçon')"
							aria-valuemin="0"
							aria-valuemax="100"
							:aria-valuenow="lessonPercent"
						>
							<div class="home-view__bar-fill" :style="{ width: `${lessonPercent}%` }" />
						</div>
					</div>

					<router-link
						v-if="showStart"
						:to="{ name: 'quiz' }"
						class="home-view__start"
					>
						{{ startLabel }}
					</router-link>
				</template>

				<div
					v-if="gate"
					class="home-view__gate"
					:class="{ 'home-view__gate--waiting': !gate.canRetry }"
				>
					<p class="home-view__gate-message">{{ gateMessage }}</p>
					<p v-if="gateRetryHint" class="home-view__gate-hint">{{ gateRetryHint }}</p>
				</div>
				<p v-else-if="!showWork" class="home-view__up-to-date">
					{{ t('glossarium', 'Tout est à jour. À demain !') }}
				</p>
			</section>

			<section v-if="home.examReady" class="home-view__card home-view__exam-card">
				<h2 class="home-view__card-title">{{ t('glossarium', 'Examen prêt') }}</h2>
				<p class="home-view__exam-title">{{ home.examReady.title }}</p>
				<p class="home-view__exam-hint">
					{{ t('glossarium', 'Tu connais tous les mots de cette leçon : passe l’examen pour la valider !') }}
				</p>
				<router-link
					:to="{ name: 'exam', params: { lessonId: home.examReady.lessonId } }"
					class="home-view__start home-view__exam-action"
				>
					{{ home.examReady.open ? t('glossarium', 'Continuer l’examen') : t('glossarium', 'Passer l’examen') }}
				</router-link>
			</section>

			<nav class="home-view__links" :aria-label="t('glossarium', 'Mes listes')">
				<router-link :to="{ name: 'learn-lessons' }" class="home-view__link">
					{{ t('glossarium', 'Mes leçons') }}
				</router-link>
				<router-link :to="{ name: 'learn-words' }" class="home-view__link">
					{{ t('glossarium', 'Mes mots') }}
				</router-link>
			</nav>
		</template>
	</main>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import GamificationHeader from '@/components/GamificationHeader.vue'
import MascotBubble from '@/components/MascotBubble.vue'
import { getHome } from '@/api/client'
import { formatDate } from '@/utils/date'
import { errorMessage } from '@/utils/errorMessage'
import { mascotMessage, streakCheer } from '@/utils/encouragements'
import type { HomeSummary } from '@/types/api'

const home = ref<HomeSummary | null>(null)
const loading = ref(true)
const errorMsg = ref('')

const showWork = computed(() => {
	if (home.value === null) {
		return false
	}
	return home.value.openSession !== null || !home.value.upToDate
})

const gate = computed(() => home.value?.gate ?? null)

const showStart = computed(() => {
	const value = home.value
	if (value === null) {
		return false
	}
	if (value.openSession !== null) {
		return true
	}
	if (value.gate === null || value.gate === undefined) {
		return true
	}
	// Le verrou d'examen ne bloque jamais la révision : les mots dus restent faits.
	return value.dueToday > 0
})

const gateMessage = computed(() => {
	const current = gate.value
	if (current === null) {
		return ''
	}
	if (current.canRetry) {
		return t('glossarium', 'Réussis l’examen de “{title}” pour débloquer la leçon suivante', {
			title: current.title,
		})
	}
	return t('glossarium', 'Examen à retenter demain')
})

const gateRetryHint = computed(() => {
	const current = gate.value
	if (current === null || current.canRetry || current.retryFrom === null) {
		return ''
	}
	return t('glossarium', 'Disponible le {date}', { date: formatDate(current.retryFrom) })
})

const cocoMessage = computed(() => {
	const gamification = home.value?.gamification
	if (!gamification) {
		return mascotMessage('home', 0)
	}
	if (gamification.streak >= 2) {
		return streakCheer(gamification.streak)
	}
	if (showWork.value) {
		const seed = (home.value?.dueToday ?? 0) + (home.value?.newAvailable ?? 0)
		return mascotMessage('session', seed)
	}
	return mascotMessage('home', gamification.daysActive + gamification.sessionsFinished)
})

const startLabel = computed(() => {
	if (home.value?.openSession) {
		return t('glossarium', 'Continuer')
	}
	return t('glossarium', 'Commencer')
})

const dueLabel = computed(() => {
	const count = home.value?.dueToday ?? 0
	return count === 1
		? t('glossarium', 'mot à réviser')
		: t('glossarium', 'mots à réviser')
})

const newLabel = computed(() => {
	const count = home.value?.newAvailable ?? 0
	return count === 1
		? t('glossarium', 'nouveau mot')
		: t('glossarium', 'nouveaux mots')
})

const lessonPercent = computed(() => {
	const lesson = home.value?.currentLesson
	if (!lesson || lesson.total <= 0) {
		return 0
	}
	return Math.round((lesson.seen / lesson.total) * 100)
})

onMounted(() => {
	void load()
})

async function load(): Promise<void> {
	loading.value = true
	errorMsg.value = ''
	try {
		home.value = await getHome()
	} catch (e) {
		errorMsg.value = errorMessage(e, t('glossarium', 'Impossible de charger ta journée'))
	} finally {
		loading.value = false
	}
}
</script>

<style scoped>
.home-view {
	box-sizing: border-box;
	width: 100%;
	max-width: 760px;
	margin: 0 auto;
	padding: clamp(16px, 4vw, 32px);
}

.home-view__header h1 {
	margin: 0 0 0.25rem;
	font-size: clamp(1.6rem, 4vw, 2.1rem);
}

.home-view__intro {
	margin: 0 0 1.5rem;
	color: var(--color-text-maxcontrast);
	font-size: 1.05rem;
}

.home-view__loading,
.home-view__error {
	color: var(--color-text-maxcontrast);
}

.home-view__error-box {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 0.75rem;
}

.home-view__error {
	color: var(--color-error-text);
}

.home-view__retry {
	min-height: 44px;
	padding: 0.5rem 1.1rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 1rem;
	cursor: pointer;
}

.home-view__mascot {
	margin-bottom: 0.75rem;
}

.home-view__gamification {
	margin-bottom: 1rem;
}

.home-view__card {
	display: flex;
	flex-direction: column;
	gap: 1.25rem;
	padding: clamp(16px, 4vw, 28px);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 16px);
	background: var(--color-main-background);
	box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
}

.home-view__exam-card {
	margin-top: 1rem;
}

.home-view__exam-title {
	margin: 0;
	font-size: 1.15rem;
	font-weight: 700;
}

.home-view__exam-hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.95rem;
}

.home-view__exam-action {
	align-self: flex-start;
}

.home-view__card-title {
	margin: 0;
	font-size: clamp(1.3rem, 3vw, 1.6rem);
}

.home-view__counts {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
	gap: 0.75rem;
}

.home-view__count {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 0.25rem;
	padding: 1rem;
	border-radius: var(--border-radius-large, 12px);
	text-align: center;
}

.home-view__count--due {
	background: color-mix(in srgb, var(--color-primary-element, #0082c9) 12%, var(--color-main-background));
}

.home-view__count--new {
	background: color-mix(in srgb, var(--color-success, #2e7d32) 14%, var(--color-main-background));
}

.home-view__count-value {
	font-size: clamp(2rem, 7vw, 2.8rem);
	font-weight: 700;
	line-height: 1;
}

.home-view__count-label {
	font-size: 0.95rem;
	color: var(--color-text-maxcontrast);
}

.home-view__lesson {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
}

.home-view__lesson-head {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	justify-content: space-between;
	gap: 0.25rem 0.75rem;
}

.home-view__lesson-name {
	font-weight: 600;
	font-size: 1.05rem;
}

.home-view__lesson-count {
	font-size: 0.9rem;
	color: var(--color-text-maxcontrast);
}

.home-view__bar {
	height: 10px;
	border-radius: 999px;
	background: var(--color-border);
	overflow: hidden;
}

.home-view__bar-fill {
	height: 100%;
	border-radius: 999px;
	background: var(--color-primary-element, #0082c9);
	transition: width 0.2s ease;
}

.home-view__start {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 56px;
	padding: 0.85rem 1.5rem;
	border-radius: var(--border-radius-large, 14px);
	background: var(--color-primary-element, #0082c9);
	color: var(--color-primary-text, #ffffff);
	font-size: 1.25rem;
	font-weight: 700;
	text-decoration: none;
	text-align: center;
}

.home-view__start:hover,
.home-view__start:focus-visible {
	background: var(--color-primary-element-hover, #006fa8);
	color: var(--color-primary-text, #ffffff);
}

.home-view__gate {
	display: flex;
	flex-direction: column;
	gap: 0.25rem;
	padding: 0.85rem 1rem;
	border-radius: var(--border-radius-large, 12px);
	background: color-mix(in srgb, var(--color-primary-element, #0082c9) 10%, var(--color-main-background));
}

.home-view__gate--waiting {
	background: color-mix(in srgb, var(--color-warning, #f0ad4e) 16%, var(--color-main-background));
}

.home-view__gate-message {
	margin: 0;
	font-size: 1.05rem;
	font-weight: 600;
}

.home-view__gate-hint {
	margin: 0;
	font-size: 0.95rem;
	color: var(--color-text-maxcontrast);
}

.home-view__up-to-date {
	margin: 0;
	font-size: 1.2rem;
	font-weight: 600;
	text-align: center;
	padding: 1rem 0;
}

.home-view__links {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
	gap: 0.75rem;
	margin-top: 1.25rem;
}

.home-view__link {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 48px;
	padding: 0.65rem 1rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 1rem;
	font-weight: 600;
	text-decoration: none;
	text-align: center;
}

.home-view__link:hover,
.home-view__link:focus-visible {
	background: var(--color-background-hover);
}
</style>
