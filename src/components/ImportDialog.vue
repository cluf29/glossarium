<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<NcDialog
		:open="open"
		:name="t('glossarium', 'Importer des mots')"
		size="large"
		@update:open="onUpdateOpen"
	>
		<div class="import-dialog">
			<template v-if="report === null">
				<p class="import-dialog__hint">
					{{ t('glossarium', 'Collez une liste : une ligne par mot, séparée par une tabulation, « = » ou un tableau Markdown (| EN | FR |).') }}
				</p>
				<textarea
					v-model="text"
					class="import-dialog__input"
					rows="10"
					:aria-label="t('glossarium', 'Texte à importer')"
					:placeholder="t('glossarium', 'ex. apple = pomme')"
				/>

				<p v-if="preview.error !== null" class="import-dialog__error import-dialog__error--limit">
					{{ preview.error }}
				</p>
				<template v-else>
					<p class="import-dialog__summary">
						<strong>{{ recognizedLabel }}</strong>
					</p>

					<ul v-if="preview.words.length > 0" class="import-dialog__accepted">
						<li
							v-for="word in preview.words"
							:key="word.line"
							class="import-dialog__accepted-item"
						>
							<span class="import-dialog__line">{{ word.line }}</span>
							<span class="import-dialog__source">{{ word.sourceText }}</span>
							→
							<span class="import-dialog__target">{{ word.targetText }}</span>
						</li>
					</ul>

					<template v-if="preview.skipped.length > 0">
						<p class="import-dialog__skipped-title">{{ skippedLabel }}</p>
						<ul class="import-dialog__skipped">
							<li
								v-for="skip in preview.skipped"
								:key="skip.line"
								class="import-dialog__skipped-item"
							>
								{{ t('glossarium', 'Ligne {line}', { line: skip.line }) }} — {{ skip.reason }}
							</li>
						</ul>
					</template>
				</template>

				<p v-if="errorMsg" class="import-dialog__error">{{ errorMsg }}</p>
			</template>

			<template v-else>
				<p class="import-dialog__report">{{ importedLabel }}</p>
				<template v-if="report.skipped.length > 0">
					<p class="import-dialog__skipped-title">{{ skippedLabel }}</p>
					<ul class="import-dialog__skipped">
						<li
							v-for="skip in report.skipped"
							:key="skip.line"
							class="import-dialog__skipped-item"
						>
							{{ t('glossarium', 'Ligne {line}', { line: skip.line }) }} — {{ skip.reason }}
						</li>
					</ul>
				</template>
			</template>
		</div>

		<template #actions>
			<template v-if="report === null">
				<NcButton variant="secondary" @click="$emit('close')">
					{{ t('glossarium', 'Annuler') }}
				</NcButton>
				<NcButton
					variant="primary"
					:disabled="importing || preview.error !== null || preview.words.length === 0"
					@click="doImport"
				>
					{{ t('glossarium', 'Importer') }}
				</NcButton>
			</template>
			<NcButton v-else variant="primary" @click="$emit('close')">
				{{ t('glossarium', 'Fermer') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcButton from '@nextcloud/vue/components/NcButton'
import { importWords } from '@/api/client'
import { parseImportText } from '@/utils/importParser'
import { errorMessage } from '@/utils/errorMessage'
import type { ImportResult } from '@/types/api'

const props = defineProps<{
	open: boolean
	lessonId: number
}>()

const emit = defineEmits<{
	close: []
	imported: [result: ImportResult]
}>()

const text = ref('')
const importing = ref(false)
const errorMsg = ref('')
const report = ref<ImportResult | null>(null)

const preview = computed(() => parseImportText(text.value))

const recognizedLabel = computed(() => {
	const n = preview.value.words.length
	if (n === 0) return t('glossarium', 'Aucune ligne reconnue')
	if (n === 1) return t('glossarium', '1 ligne reconnue')
	return t('glossarium', '{count} lignes reconnues', { count: n })
})

const skippedLabel = computed(() => {
	const items = report.value !== null ? report.value.skipped : preview.value.skipped
	const n = items.length
	if (n === 1) return t('glossarium', '1 ligne ignorée')
	return t('glossarium', '{count} lignes ignorées', { count: n })
})

const importedLabel = computed(() => {
	const n = report.value?.imported ?? 0
	if (n === 0) return t('glossarium', 'Aucun mot importé')
	if (n === 1) return t('glossarium', '1 mot importé')
	return t('glossarium', '{count} mots importés', { count: n })
})

watch(() => props.open, (open) => {
	if (open) reset()
}, { immediate: true })

function reset(): void {
	text.value = ''
	errorMsg.value = ''
	report.value = null
	importing.value = false
}

function onUpdateOpen(value: boolean) {
	if (!value) emit('close')
}

async function doImport(): Promise<void> {
	if (importing.value || preview.value.error !== null || preview.value.words.length === 0) return
	importing.value = true
	errorMsg.value = ''
	try {
		const result = await importWords(props.lessonId, text.value)
		report.value = result
		emit('imported', result)
	} catch (e) {
		errorMsg.value = errorMessage(e, t('glossarium', "Échec de l'import"))
	} finally {
		importing.value = false
	}
}
</script>

<style scoped>
.import-dialog {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
}

.import-dialog__hint {
	margin: 0;
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
}

.import-dialog__input {
	width: 100%;
	box-sizing: border-box;
	font-family: monospace;
	font-size: 0.9rem;
	padding: 0.5rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	resize: vertical;
}

.import-dialog__summary,
.import-dialog__report,
.import-dialog__skipped-title {
	margin: 0;
}

.import-dialog__accepted,
.import-dialog__skipped {
	list-style: none;
	margin: 0;
	padding: 0;
	max-height: 220px;
	overflow-y: auto;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
}

.import-dialog__accepted-item,
.import-dialog__skipped-item {
	padding: 0.35rem 0.6rem;
	font-size: 0.9rem;
	border-bottom: 1px solid var(--color-border);
}

.import-dialog__accepted-item:last-child,
.import-dialog__skipped-item:last-child {
	border-bottom: none;
}

.import-dialog__line {
	display: inline-block;
	min-width: 2rem;
	color: var(--color-text-maxcontrast);
}

.import-dialog__skipped-item {
	color: var(--color-text-maxcontrast);
}

.import-dialog__error {
	margin: 0;
	font-size: 0.9rem;
	color: var(--color-error-text);
}
</style>
