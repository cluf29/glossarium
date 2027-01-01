<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<NcDialog
		:open="open"
		:name="t('glossarium', 'Partager le carnet')"
		@update:open="onUpdateOpen"
	>
		<div class="share-dialog">
			<p class="share-dialog__hint">
				{{ t('glossarium', 'Les personnes ajoutées voient toutes vos leçons, présentes et futures, en lecture seule.') }}
			</p>

			<p v-if="loading" class="share-dialog__hint">{{ t('glossarium', 'Chargement…') }}</p>
			<ul v-else-if="shares.length > 0" class="share-dialog__list">
				<li v-for="share in shares" :key="share.userId" class="share-dialog__item">
					<div class="share-dialog__who">
						<strong>{{ share.displayName || share.userId }}</strong>
						<span class="share-dialog__userId">{{ share.userId }}</span>
					</div>
					<NcButton
						variant="tertiary"
						:disabled="removingUserId === share.userId"
						@click="remove(share.userId)"
					>
						{{ t('glossarium', 'Retirer') }}
					</NcButton>
				</li>
			</ul>
			<p v-else class="share-dialog__empty">{{ t('glossarium', 'Aucun partage pour l’instant.') }}</p>

			<div class="share-dialog__add">
				<input
					v-model="newUserId"
					type="text"
					class="share-dialog__input"
					:placeholder="t('glossarium', 'Identifiant Nextcloud')"
					:aria-label="t('glossarium', 'Identifiant Nextcloud')"
					@keyup.enter="add"
				>
				<NcButton
					variant="primary"
					:disabled="adding || newUserId.trim() === ''"
					@click="add"
				>
					{{ t('glossarium', 'Ajouter') }}
				</NcButton>
			</div>

			<p v-if="errorMsg" class="share-dialog__error">{{ errorMsg }}</p>
		</div>

		<template #actions>
			<NcButton variant="secondary" @click="$emit('close')">
				{{ t('glossarium', 'Fermer') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcButton from '@nextcloud/vue/components/NcButton'
import { addShare, listShares, removeShare } from '@/api/client'
import { errorMessage } from '@/utils/errorMessage'
import type { ShareEntry } from '@/types/api'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()

const shares = ref<ShareEntry[]>([])
const newUserId = ref('')
const loading = ref(false)
const adding = ref(false)
const removingUserId = ref<string | null>(null)
const errorMsg = ref('')

watch(() => props.open, (open) => {
	if (open) {
		reset()
		void load()
	}
}, { immediate: true })

function reset(): void {
	shares.value = []
	newUserId.value = ''
	errorMsg.value = ''
	loading.value = false
	adding.value = false
	removingUserId.value = null
}

function onUpdateOpen(value: boolean) {
	if (!value) emit('close')
}

async function load(): Promise<void> {
	loading.value = true
	errorMsg.value = ''
	try {
		shares.value = await listShares()
	} catch (e) {
		errorMsg.value = errorMessage(e, t('glossarium', 'Erreur lors du chargement'))
	} finally {
		loading.value = false
	}
}

async function add(): Promise<void> {
	const userId = newUserId.value.trim()
	if (userId === '' || adding.value) return
	adding.value = true
	errorMsg.value = ''
	try {
		const share = await addShare(userId)
		const idx = shares.value.findIndex(s => s.userId === share.userId)
		if (idx >= 0) {
			shares.value[idx] = share
		} else {
			shares.value = [...shares.value, share]
		}
		newUserId.value = ''
	} catch (e) {
		errorMsg.value = errorMessage(e, t('glossarium', "Le partage n'a pas pu être ajouté"))
	} finally {
		adding.value = false
	}
}

async function remove(userId: string): Promise<void> {
	if (removingUserId.value !== null) return
	removingUserId.value = userId
	errorMsg.value = ''
	try {
		await removeShare(userId)
		shares.value = shares.value.filter(s => s.userId !== userId)
	} catch (e) {
		errorMsg.value = errorMessage(e, t('glossarium', "Le partage n'a pas pu être retiré"))
	} finally {
		removingUserId.value = null
	}
}
</script>

<style scoped>
.share-dialog__hint {
	margin: 0 0 1rem 0;
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
}

.share-dialog__list {
	list-style: none;
	padding: 0;
	margin: 0 0 1rem 0;
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
}

.share-dialog__item {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 0.75rem;
	padding: 0.5rem 0.75rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
}

.share-dialog__who {
	display: flex;
	flex-direction: column;
	min-width: 0;
}

.share-dialog__userId {
	font-size: 0.8rem;
	color: var(--color-text-maxcontrast);
	overflow: hidden;
	text-overflow: ellipsis;
}

.share-dialog__empty {
	margin: 0 0 1rem 0;
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.share-dialog__add {
	display: flex;
	gap: 0.5rem;
	align-items: center;
}

.share-dialog__input {
	flex: 1;
	min-width: 0;
	padding: 0.4rem 0.6rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 0.9rem;
}

.share-dialog__error {
	margin: 0.75rem 0 0 0;
	font-size: 0.85rem;
	color: var(--color-error-text);
}
</style>
