<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<span
		class="badge-chip"
		:class="badge.unlocked ? 'badge-chip--unlocked' : 'badge-chip--locked'"
		:title="badge.title"
		:aria-label="ariaLabel"
	>
		<span class="badge-chip__emoji" aria-hidden="true">{{ badge.emoji }}</span>
		<span class="badge-chip__title">{{ badge.title }}</span>
	</span>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import type { GamificationBadge } from '@/types/api'

const props = defineProps<{
	badge: GamificationBadge
}>()

const ariaLabel = computed(() => props.badge.unlocked
	? t('glossarium', 'Badge débloqué : {title}', { title: props.badge.title })
	: t('glossarium', 'Badge verrouillé : {title}', { title: props.badge.title }))
</script>

<style scoped>
.badge-chip {
	display: inline-flex;
	align-items: center;
	gap: 0.35rem;
	padding: 0.25rem 0.65rem;
	border: 1px solid var(--color-border);
	border-radius: 999px;
	font-size: 0.85rem;
	font-weight: 600;
	white-space: nowrap;
}

.badge-chip--unlocked {
	background: color-mix(in srgb, var(--color-success, #2e7d32) 14%, var(--color-main-background));
	border-color: color-mix(in srgb, var(--color-success, #2e7d32) 45%, var(--color-border));
	color: var(--color-main-text);
}

.badge-chip--locked {
	background: var(--color-background-hover);
	color: var(--color-text-maxcontrast);
	opacity: 0.75;
	filter: grayscale(1);
}

.badge-chip__emoji {
	font-size: 1rem;
	line-height: 1;
}
</style>
