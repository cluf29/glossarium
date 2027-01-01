<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<main class="lesson-editor">
		<header class="lesson-editor__header">
			<router-link :to="{ name: 'lessons' }" class="lesson-editor__back">
				<ArrowLeft :size="20" />
				{{ t('glossarium', 'Retour aux leçons') }}
			</router-link>
			<h1 v-if="lesson">{{ lesson.title }}</h1>
		</header>

		<p v-if="loading" class="lesson-editor__loading">{{ t('glossarium', 'Chargement…') }}</p>
		<p v-else-if="loadError" class="lesson-editor__error">{{ loadError }}</p>

		<template v-else-if="lesson">
			<p v-if="readOnly" class="lesson-editor__readonly">
				{{ t('glossarium', 'Cette leçon vous est partagée : lecture seule.') }}
			</p>
			<p v-if="errorMsg" class="lesson-editor__error">{{ errorMsg }}</p>
			<p v-if="notice" class="lesson-editor__notice">{{ notice }}</p>

			<section class="lesson-editor__meta">
				<label class="lesson-editor__field">
					<span>{{ t('glossarium', 'Titre') }}</span>
					<input
						v-model="title"
						type="text"
						class="lesson-editor__title-input"
						:disabled="readOnly"
					>
				</label>
				<label class="lesson-editor__field">
					<span>{{ t('glossarium', 'Description (facultatif)') }}</span>
					<textarea
						v-model="description"
						rows="3"
						class="lesson-editor__description"
						:disabled="readOnly"
					/>
				</label>
				<div class="lesson-editor__row">
					<label class="lesson-editor__field">
						<span>{{ t('glossarium', 'Paire de langues') }}</span>
						<select v-model="pairKey" class="lesson-editor__pair" :disabled="readOnly">
							<option v-for="pair in pairOptions" :key="pair.value" :value="pair.value">
								{{ pair.label }}
							</option>
						</select>
					</label>
					<label class="lesson-editor__field lesson-editor__field--order">
						<span>{{ t('glossarium', 'Ordre dans le parcours') }}</span>
						<input
							v-model.number="sortOrder"
							type="number"
							class="lesson-editor__order"
							:disabled="readOnly"
						>
					</label>
				</div>
			</section>

			<section class="lesson-editor__words">
				<header class="lesson-editor__words-header">
					<h2>{{ wordsTitle }}</h2>
					<div v-if="!readOnly" class="lesson-editor__words-actions">
						<NcButton variant="secondary" @click="importOpen = true">
							<template #icon>
								<Upload :size="20" />
							</template>
							{{ t('glossarium', 'Importer') }}
						</NcButton>
						<NcButton variant="tertiary" @click="addRow">
							<template #icon>
								<Plus :size="20" />
							</template>
							{{ t('glossarium', 'Ajouter un mot') }}
						</NcButton>
					</div>
				</header>

				<p v-if="rows.length === 0" class="lesson-editor__empty">
					{{ t('glossarium', 'Aucun mot pour l’instant.') }}
				</p>
				<div v-else class="lesson-editor__table-wrapper">
					<table class="lesson-editor__table">
						<thead>
							<tr>
								<th>{{ currentPair.sourceName }}</th>
								<th>{{ currentPair.targetName }}</th>
								<th>{{ sourceExampleHeader }}</th>
								<th>{{ targetExampleHeader }}</th>
								<th v-if="!readOnly" />
							</tr>
						</thead>
						<tbody>
							<tr
								v-for="(row, index) in rows"
								:key="row.key"
								class="lesson-editor__word-row"
							>
								<td>
									<input
										v-model="row.sourceText"
										type="text"
										class="word-source"
										:disabled="readOnly"
										:aria-label="t('glossarium', 'Mot {row}', { row: index + 1 })"
									>
								</td>
								<td>
									<input
										v-model="row.targetText"
										type="text"
										class="word-target"
										:disabled="readOnly"
										:aria-label="t('glossarium', 'Traduction {row}', { row: index + 1 })"
									>
								</td>
								<td>
									<input
										v-model="row.exampleSource"
										type="text"
										class="word-example-source"
										:disabled="readOnly"
										:aria-label="t('glossarium', 'Exemple {row}', { row: index + 1 })"
									>
								</td>
								<td>
									<input
										v-model="row.exampleTarget"
										type="text"
										class="word-example-target"
										:disabled="readOnly"
										:aria-label="t('glossarium', 'Exemple de traduction {row}', { row: index + 1 })"
									>
								</td>
								<td v-if="!readOnly">
									<NcButton
										variant="tertiary"
										:aria-label="t('glossarium', 'Supprimer le mot {row}', { row: index + 1 })"
										@click="removeRow(index)"
									>
										{{ t('glossarium', 'Supprimer') }}
									</NcButton>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<div v-if="!readOnly" class="lesson-editor__save">
					<NcButton variant="primary" :disabled="saving" @click="save">
						{{ saving ? t('glossarium', 'Enregistrement…') : t('glossarium', 'Enregistrer') }}
					</NcButton>
				</div>
			</section>

			<ImportDialog
				v-if="!readOnly"
				:open="importOpen"
				:lessonId="lesson.id"
				@close="importOpen = false"
				@imported="onImported"
			/>
		</template>
	</main>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import ArrowLeft from 'vue-material-design-icons/ArrowLeft.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import ImportDialog from '@/components/ImportDialog.vue'
import { addWord, deleteWord, getLesson, updateLesson, updateWord } from '@/api/client'
import { errorMessage } from '@/utils/errorMessage'
import { LANG_PAIRS, makeLangPair, pairKeyFor, type LangPairOption } from '@/utils/languages'
import type { ImportResult, LessonDetail, WordInput } from '@/types/api'

interface EditorRow {
	key: number
	id: number | null
	sourceText: string
	targetText: string
	exampleSource: string
	exampleTarget: string
}

const props = defineProps<{ id: string | number }>()

const lesson = ref<LessonDetail | null>(null)
const loading = ref(true)
const loadError = ref('')
const errorMsg = ref('')
const notice = ref('')
const saving = ref(false)

const title = ref('')
const description = ref('')
const pairKey = ref(LANG_PAIRS[0].value)
const sortOrder = ref(0)
const rows = ref<EditorRow[]>([])
const deletedWordIds = ref<number[]>([])
const importOpen = ref(false)

let rowKeyCounter = 0

const readOnly = computed(() => lesson.value?.role !== 'owner')

const pairOptions = computed<LangPairOption[]>(() => {
	const options = [...LANG_PAIRS]
	if (pairKey.value !== '' && !options.some(p => p.value === pairKey.value)) {
		const [source = '', target = ''] = pairKey.value.split('-')
		options.push(makeLangPair(source, target))
	}
	return options
})

const currentPair = computed<LangPairOption>(() => {
	return pairOptions.value.find(p => p.value === pairKey.value) ?? LANG_PAIRS[0]
})

const sourceExampleHeader = computed(() => `${t('glossarium', 'Exemple')} ${currentPair.value.sourceName.toLowerCase()}`)
const targetExampleHeader = computed(() => `${t('glossarium', 'Exemple')} ${currentPair.value.targetName.toLowerCase()}`)

const wordsTitle = computed(() => {
	const n = rows.value.length
	if (n === 1) return t('glossarium', '1 mot')
	return t('glossarium', '{count} mots', { count: n })
})

watch(() => props.id, () => {
	void load()
}, { immediate: true })

async function load(): Promise<void> {
	const id = Number(props.id)
	if (!Number.isInteger(id) || id <= 0) {
		loading.value = false
		loadError.value = t('glossarium', 'Leçon introuvable')
		return
	}
	loading.value = true
	loadError.value = ''
	errorMsg.value = ''
	notice.value = ''
	try {
		const data = await getLesson(id)
		lesson.value = data
		fillForm(data)
	} catch (e) {
		lesson.value = null
		loadError.value = errorMessage(e, t('glossarium', 'Erreur lors du chargement de la leçon'))
	} finally {
		loading.value = false
	}
}

function fillForm(data: LessonDetail): void {
	title.value = data.title ?? ''
	description.value = data.description ?? ''
	pairKey.value = pairKeyFor(data.sourceLang, data.targetLang)
	sortOrder.value = data.sortOrder
	deletedWordIds.value = []
	rows.value = (data.words ?? []).map(word => ({
		key: ++rowKeyCounter,
		id: word.id,
		sourceText: word.sourceText ?? '',
		targetText: word.targetText ?? '',
		exampleSource: word.exampleSource ?? '',
		exampleTarget: word.exampleTarget ?? '',
	}))
}

function addRow(): void {
	rows.value.push({
		key: ++rowKeyCounter,
		id: null,
		sourceText: '',
		targetText: '',
		exampleSource: '',
		exampleTarget: '',
	})
}

function removeRow(index: number): void {
	const row = rows.value[index]
	if (row === undefined) return
	if (row.id !== null) deletedWordIds.value.push(row.id)
	rows.value.splice(index, 1)
}

function resolvePair(): LangPairOption {
	return pairOptions.value.find(p => p.value === pairKey.value) ?? LANG_PAIRS[0]
}

interface ValidRow {
	row: EditorRow
	source: string
	target: string
	exampleSource: string | null
	exampleTarget: string | null
}

function collectValidRows(): ValidRow[] | null {
	const valid: ValidRow[] = []
	for (let i = 0; i < rows.value.length; i++) {
		const row = rows.value[i]
		const source = row.sourceText.trim()
		const target = row.targetText.trim()
		if (row.id === null && source === '' && target === '') continue
		if (source === '' || target === '') {
			errorMsg.value = t('glossarium', 'Ligne {row} : le mot et sa traduction sont requis', { row: i + 1 })
			return null
		}
		valid.push({
			row,
			source,
			target,
			exampleSource: row.exampleSource.trim() || null,
			exampleTarget: row.exampleTarget.trim() || null,
		})
	}
	return valid
}

async function save(): Promise<void> {
	if (readOnly.value || saving.value || lesson.value === null) return
	errorMsg.value = ''
	notice.value = ''
	const trimmedTitle = title.value.trim()
	if (trimmedTitle === '') {
		errorMsg.value = t('glossarium', 'Le titre est requis')
		return
	}
	const validRows = collectValidRows()
	if (validRows === null) return

	saving.value = true
	try {
		const pair = resolvePair()
		await updateLesson(lesson.value.id, {
			title: trimmedTitle,
			description: description.value.trim() || null,
			sourceLang: pair.sourceLang,
			targetLang: pair.targetLang,
			sortOrder: Number.isFinite(sortOrder.value) ? sortOrder.value : 0,
		})
		for (const wordId of deletedWordIds.value) {
			await deleteWord(wordId)
		}
		for (let i = 0; i < validRows.length; i++) {
			const entry = validRows[i]
			const payload: WordInput = {
				sourceText: entry.source,
				targetText: entry.target,
				exampleSource: entry.exampleSource,
				exampleTarget: entry.exampleTarget,
				sortOrder: i,
			}
			if (entry.row.id === null) {
				await addWord(lesson.value.id, payload)
			} else {
				await updateWord(entry.row.id, payload)
			}
		}
		await resync()
		notice.value = t('glossarium', 'Leçon enregistrée')
	} catch (e) {
		errorMsg.value = errorMessage(e, t('glossarium', "Échec de l'enregistrement"))
		await resync()
	} finally {
		saving.value = false
	}
}

async function resync(): Promise<void> {
	const id = Number(props.id)
	try {
		const fresh = await getLesson(id)
		lesson.value = fresh
		fillForm(fresh)
	} catch {
		// keep the current form when reloading fails
	}
}

async function onImported(result: ImportResult): Promise<void> {
	errorMsg.value = ''
	notice.value = result.imported === 1
		? t('glossarium', '1 mot importé')
		: t('glossarium', '{count} mots importés', { count: result.imported })
	await resync()
}
</script>

<style scoped>
.lesson-editor {
	padding: 24px;
	max-width: 1080px;
}

.lesson-editor__header {
	margin-bottom: 1.25rem;
}

.lesson-editor__back {
	display: inline-flex;
	align-items: center;
	gap: 0.35rem;
	font-size: 0.9rem;
	margin-bottom: 0.5rem;
}

.lesson-editor__header h1 {
	margin: 0;
}

.lesson-editor__meta {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
	margin-bottom: 2rem;
}

.lesson-editor__row {
	display: flex;
	flex-wrap: wrap;
	gap: 1rem;
}

.lesson-editor__field {
	display: flex;
	flex-direction: column;
	gap: 0.25rem;
	font-size: 0.9rem;
	flex: 1;
	min-width: 160px;
}

.lesson-editor__field--order {
	max-width: 180px;
}

.lesson-editor__field input,
.lesson-editor__field textarea,
.lesson-editor__field select {
	width: 100%;
	box-sizing: border-box;
	padding: 0.4rem 0.6rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 0.9rem;
}

.lesson-editor__words-header {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 0.75rem;
	margin-bottom: 0.75rem;
}

.lesson-editor__words-header h2 {
	margin: 0;
}

.lesson-editor__words-actions {
	display: flex;
	gap: 0.5rem;
}

.lesson-editor__table-wrapper {
	overflow-x: auto;
}

.lesson-editor__table {
	width: 100%;
	border-collapse: collapse;
}

.lesson-editor__table th,
.lesson-editor__table td {
	padding: 0.35rem;
	text-align: left;
	vertical-align: middle;
}

.lesson-editor__table th {
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
	font-weight: 600;
}

.lesson-editor__table input {
	width: 100%;
	box-sizing: border-box;
	padding: 0.35rem 0.5rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 0.9rem;
}

.lesson-editor__save {
	margin-top: 1rem;
	display: flex;
	justify-content: flex-end;
}

.lesson-editor__empty {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.lesson-editor__readonly {
	padding: 0.5rem 0.75rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-background-dark);
}

.lesson-editor__notice {
	color: var(--color-success-text);
}

.lesson-editor__error {
	color: var(--color-error-text);
}
</style>
