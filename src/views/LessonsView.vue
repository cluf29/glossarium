<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<main class="lessons-view">
		<header class="lessons-view__header">
			<h1>{{ t('glossarium', 'Mes leçons') }}</h1>
			<div class="lessons-view__actions">
				<NcButton variant="secondary" @click="shareOpen = true">
					<template #icon>
						<ShareVariant :size="20" />
					</template>
					{{ t('glossarium', 'Partager le carnet') }}
				</NcButton>
				<NcButton variant="primary" @click="openCreate">
					<template #icon>
						<Plus :size="20" />
					</template>
					{{ t('glossarium', 'Nouvelle leçon') }}
				</NcButton>
			</div>
		</header>

		<p v-if="errorMsg" class="lessons-view__error">{{ errorMsg }}</p>
		<p v-if="loading" class="lessons-view__loading">{{ t('glossarium', 'Chargement…') }}</p>

		<template v-else>
			<section class="lessons-view__section">
				<h2>{{ t('glossarium', 'Mes leçons') }}</h2>
				<p v-if="ownedLessons.length === 0" class="lessons-view__empty">
					{{ t('glossarium', "Aucune leçon pour l'instant. Créez votre première leçon.") }}
				</p>
				<ul v-else class="lessons-view__list">
					<li v-for="lesson in ownedLessons" :key="lesson.id" class="lessons-view__item">
						<div class="lessons-view__item-main">
							<router-link
								:to="editorRoute(lesson.id)"
								class="lessons-view__title"
							>
								{{ lesson.title }}
							</router-link>
							<span class="lessons-view__meta">{{ lessonMeta(lesson) }}</span>
							<span v-if="lesson.description" class="lessons-view__description">{{ lesson.description }}</span>
						</div>
						<div class="lessons-view__item-actions">
							<router-link :to="editorRoute(lesson.id)" class="lessons-view__open">
								{{ t('glossarium', 'Ouvrir') }}
							</router-link>
							<NcButton variant="tertiary" @click="askDelete(lesson)">
								{{ t('glossarium', 'Supprimer') }}
							</NcButton>
						</div>
					</li>
				</ul>
			</section>

			<section v-if="sharedLessons.length > 0" class="lessons-view__section">
				<h2>{{ t('glossarium', 'Leçons partagées avec moi') }}</h2>
				<ul class="lessons-view__list">
					<li v-for="lesson in sharedLessons" :key="lesson.id" class="lessons-view__item">
						<div class="lessons-view__item-main">
							<router-link
								:to="editorRoute(lesson.id)"
								class="lessons-view__title"
							>
								{{ lesson.title }}
							</router-link>
							<span class="lessons-view__meta">{{ lessonMeta(lesson) }} · {{ t('glossarium', 'lecture seule') }}</span>
							<span v-if="lesson.description" class="lessons-view__description">{{ lesson.description }}</span>
						</div>
						<div class="lessons-view__item-actions">
							<router-link :to="editorRoute(lesson.id)" class="lessons-view__open">
								{{ t('glossarium', 'Ouvrir') }}
							</router-link>
						</div>
					</li>
				</ul>
			</section>
		</template>

		<NcDialog
			:open="createOpen"
			:name="t('glossarium', 'Nouvelle leçon')"
			@update:open="onCreateOpenChange"
		>
			<form class="lesson-create" @submit.prevent="submitCreate">
				<label class="lesson-create__field">
					<span>{{ t('glossarium', 'Titre') }}</span>
					<input
						v-model="newTitle"
						type="text"
						class="lesson-create__title"
						:placeholder="t('glossarium', 'ex. Unit 1 — School subjects')"
						:disabled="creating"
					>
				</label>
				<label class="lesson-create__field">
					<span>{{ t('glossarium', 'Description (facultatif)') }}</span>
					<textarea
						v-model="newDescription"
						rows="3"
						class="lesson-create__description"
						:disabled="creating"
					/>
				</label>
				<div class="lesson-create__row">
					<label class="lesson-create__field">
						<span>{{ t('glossarium', 'Paire de langues') }}</span>
						<select v-model="newPair" class="lesson-create__pair" :disabled="creating">
							<option v-for="pair in LANG_PAIRS" :key="pair.value" :value="pair.value">
								{{ pair.label }}
							</option>
						</select>
					</label>
					<label class="lesson-create__field">
						<span>{{ t('glossarium', 'Ordre dans le parcours') }}</span>
						<input
							v-model.number="newSortOrder"
							type="number"
							class="lesson-create__order"
							:disabled="creating"
						>
					</label>
				</div>
				<p v-if="createError" class="lesson-create__error">{{ createError }}</p>
			</form>
			<template #actions>
				<NcButton variant="secondary" :disabled="creating" @click="closeCreate">
					{{ t('glossarium', 'Annuler') }}
				</NcButton>
				<NcButton
					variant="primary"
					:disabled="creating || newTitle.trim() === ''"
					@click="submitCreate"
				>
					{{ t('glossarium', 'Créer') }}
				</NcButton>
			</template>
		</NcDialog>

		<ShareDialog :open="shareOpen" @close="shareOpen = false" />

		<ConfirmDialog
			:open="deleteTarget !== null"
			:name="t('glossarium', 'Supprimer la leçon')"
			:message="deleteMessage"
			:confirmLabel="t('glossarium', 'Supprimer')"
			destructive
			@close="deleteTarget = null"
			@confirm="confirmDelete"
		/>
	</main>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import Plus from 'vue-material-design-icons/Plus.vue'
import ShareVariant from 'vue-material-design-icons/ShareVariant.vue'
import ShareDialog from '@/components/ShareDialog.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { createLesson, deleteLesson, listLessons } from '@/api/client'
import { errorMessage } from '@/utils/errorMessage'
import { LANG_PAIRS, languagePairLabel } from '@/utils/languages'
import type { LessonSummary } from '@/types/api'

const router = useRouter()

const lessons = ref<LessonSummary[]>([])
const loading = ref(true)
const errorMsg = ref('')

const ownedLessons = computed(() => lessons.value.filter(l => l.role === 'owner'))
const sharedLessons = computed(() => lessons.value.filter(l => l.role === 'shared'))

const shareOpen = ref(false)
const deleteTarget = ref<LessonSummary | null>(null)
const deleteMessage = computed(() => {
	if (deleteTarget.value === null) return ''
	return t(
		'glossarium',
		'Supprimer la leçon « {title} » ? Ses mots et la progression associée seront supprimés.',
		{ title: deleteTarget.value.title },
	)
})

const createOpen = ref(false)
const newTitle = ref('')
const newDescription = ref('')
const newPair = ref(LANG_PAIRS[0].value)
const newSortOrder = ref(0)
const createError = ref('')
const creating = ref(false)

onMounted(() => {
	void load()
})

async function load(): Promise<void> {
	loading.value = true
	errorMsg.value = ''
	try {
		lessons.value = await listLessons()
	} catch (e) {
		errorMsg.value = errorMessage(e, t('glossarium', 'Erreur lors du chargement des leçons'))
	} finally {
		loading.value = false
	}
}

function editorRoute(id: number) {
	return { name: 'lesson-editor', params: { id } }
}

function lessonMeta(lesson: LessonSummary): string {
	const lang = languagePairLabel(lesson.sourceLang, lesson.targetLang)
	const count = lesson.wordCount === 1
		? t('glossarium', '1 mot')
		: t('glossarium', '{count} mots', { count: lesson.wordCount })
	const order = t('glossarium', 'ordre {order}', { order: lesson.sortOrder })
	return `${lang} · ${count} · ${order}`
}

function openCreate(): void {
	newTitle.value = ''
	newDescription.value = ''
	newPair.value = LANG_PAIRS[0].value
	newSortOrder.value = 0
	createError.value = ''
	createOpen.value = true
}

function closeCreate(): void {
	createOpen.value = false
	createError.value = ''
}

function onCreateOpenChange(value: boolean): void {
	if (!value) closeCreate()
}

async function submitCreate(): Promise<void> {
	const title = newTitle.value.trim()
	if (title === '' || creating.value) return
	const pair = LANG_PAIRS.find(p => p.value === newPair.value) ?? LANG_PAIRS[0]
	const order = Number.isFinite(newSortOrder.value) ? newSortOrder.value : 0
	creating.value = true
	createError.value = ''
	try {
		const lesson = await createLesson({
			title,
			description: newDescription.value.trim() || null,
			sourceLang: pair.sourceLang,
			targetLang: pair.targetLang,
			sortOrder: order,
		})
		createOpen.value = false
		await router.push(editorRoute(lesson.id))
	} catch (e) {
		createError.value = errorMessage(e, t('glossarium', 'Création impossible'))
	} finally {
		creating.value = false
	}
}

function askDelete(lesson: LessonSummary): void {
	deleteTarget.value = lesson
}

async function confirmDelete(): Promise<void> {
	const target = deleteTarget.value
	if (target === null) return
	deleteTarget.value = null
	errorMsg.value = ''
	try {
		await deleteLesson(target.id)
		lessons.value = lessons.value.filter(l => l.id !== target.id)
	} catch (e) {
		errorMsg.value = errorMessage(e, t('glossarium', 'Suppression impossible'))
	}
}
</script>

<style scoped>
.lessons-view {
	padding: 24px;
	max-width: 960px;
}

.lessons-view__header {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 1rem;
	margin-bottom: 1.5rem;
}

.lessons-view__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 0.5rem;
}

.lessons-view__section {
	margin-bottom: 2rem;
}

.lessons-view__list {
	list-style: none;
	padding: 0;
	margin: 0;
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
}

.lessons-view__item {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 1rem;
	padding: 0.75rem 1rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
}

.lessons-view__item-main {
	display: flex;
	flex-direction: column;
	gap: 0.2rem;
	min-width: 0;
}

.lessons-view__title {
	font-weight: 600;
	font-size: 1.05rem;
}

.lessons-view__meta,
.lessons-view__description {
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
}

.lessons-view__item-actions {
	display: flex;
	align-items: center;
	gap: 0.5rem;
	flex-shrink: 0;
}

.lessons-view__open {
	font-size: 0.9rem;
}

.lessons-view__empty {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.lessons-view__error,
.lesson-create__error {
	color: var(--color-error-text);
}

.lesson-create {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
}

.lesson-create__row {
	display: flex;
	flex-wrap: wrap;
	gap: 1rem;
}

.lesson-create__field {
	display: flex;
	flex-direction: column;
	gap: 0.25rem;
	font-size: 0.9rem;
	flex: 1;
	min-width: 160px;
}

.lesson-create__field input,
.lesson-create__field textarea,
.lesson-create__field select {
	width: 100%;
	box-sizing: border-box;
	padding: 0.4rem 0.6rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 0.9rem;
}
</style>
