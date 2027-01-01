<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<aside class="mascot-bubble" :class="`mascot-bubble--${mood}`">
		<span class="mascot-bubble__parrot" role="img" :aria-label="t('glossarium', 'Coco le perroquet')">🦜</span>
		<p class="mascot-bubble__text">{{ message }}</p>
	</aside>
</template>

<script setup lang="ts">
import { translate as t } from '@nextcloud/l10n'
import type { MascotMood } from '@/utils/encouragements'

withDefaults(defineProps<{
	message: string
	mood?: MascotMood
}>(), {
	mood: 'home',
})
</script>

<style scoped>
.mascot-bubble {
	display: flex;
	align-items: center;
	gap: 0.6rem;
	padding: 0.65rem 0.9rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 14px);
	background: color-mix(in srgb, var(--color-primary-element, #0082c9) 8%, var(--color-main-background));
}

.mascot-bubble__parrot {
	flex: 0 0 auto;
	font-size: 1.8rem;
	line-height: 1;
}

.mascot-bubble__text {
	margin: 0;
	font-size: 1rem;
	font-weight: 600;
	line-height: 1.3;
}
</style>
