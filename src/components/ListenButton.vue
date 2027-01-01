<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<button
		v-if="supported"
		type="button"
		class="listen-button"
		:aria-label="ariaLabel"
		:title="ariaLabel"
		@click.stop.prevent="listen"
	>
		<VolumeHigh :size="20" />
		<span class="listen-button__label">{{ label }}</span>
	</button>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import VolumeHigh from 'vue-material-design-icons/VolumeHigh.vue'
import { isSpeechSupported, speak } from '@/utils/speech'

const props = withDefaults(defineProps<{
	text: string
	label?: string
	// Dictation: the spoken word must never leak into the DOM (aria-label,
	// title), so the accessible name stays generic.
	conceal?: boolean
}>(), {
	label: undefined,
	conceal: false,
})

const supported = isSpeechSupported()
const label = computed(() => props.label ?? t('glossarium', 'Écouter'))
const ariaLabel = computed(() => props.conceal
	? t('glossarium', 'Écouter le mot')
	: t('glossarium', 'Écouter « {word} »', { word: props.text }))

function listen(): void {
	speak(props.text)
}
</script>

<style scoped>
.listen-button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 0.4rem;
	min-height: 40px;
	padding: 0.35rem 0.85rem;
	border: 1px solid var(--color-border);
	border-radius: 999px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 0.9rem;
	font-weight: 600;
	cursor: pointer;
	white-space: nowrap;
}

.listen-button:hover,
.listen-button:focus-visible {
	background: var(--color-background-hover);
}

.listen-button__label {
	line-height: 1;
}
</style>
