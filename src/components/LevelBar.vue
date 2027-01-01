<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<div class="level-bar">
		<div class="level-bar__head">
			<span class="level-bar__level">{{ t('glossarium', 'Niveau {level}', { level: gamification.level }) }}</span>
			<span class="level-bar__name">{{ gamification.levelName }}</span>
		</div>
		<div
			class="level-bar__track"
			role="progressbar"
			:aria-label="progressLabel"
			aria-valuemin="0"
			aria-valuemax="100"
			:aria-valuenow="percent"
		>
			<div class="level-bar__fill" :style="{ width: `${percent}%` }" />
		</div>
		<p class="level-bar__xp">{{ xpLabel }}</p>
	</div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import type { GamificationSnapshot } from '@/types/api'
import { levelPercent, xpProgressLabel } from '@/utils/gamification'

const props = defineProps<{
	gamification: GamificationSnapshot
}>()

const percent = computed(() => levelPercent(props.gamification))
const xpLabel = computed(() => xpProgressLabel(props.gamification))
const progressLabel = computed(() => t('glossarium', 'Progression du niveau : {xp} XP', {
	xp: props.gamification.xp,
}))
</script>

<style scoped>
.level-bar {
	display: flex;
	flex-direction: column;
	gap: 0.35rem;
	min-width: 0;
}

.level-bar__head {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 0.25rem 0.6rem;
}

.level-bar__level {
	font-size: 1rem;
	font-weight: 700;
}

.level-bar__name {
	font-size: 0.95rem;
	color: var(--color-text-maxcontrast);
}

.level-bar__track {
	height: 12px;
	border-radius: 999px;
	background: var(--color-border);
	overflow: hidden;
}

.level-bar__fill {
	height: 100%;
	border-radius: 999px;
	background: linear-gradient(
		90deg,
		var(--color-primary-element, #0082c9),
		color-mix(in srgb, var(--color-success, #2e7d32) 65%, var(--color-primary-element, #0082c9))
	);
	transition: width 0.4s ease;
}

.level-bar__xp {
	margin: 0;
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
}

@media (prefers-reduced-motion: reduce) {
	.level-bar__fill {
		transition: none;
	}
}
</style>
