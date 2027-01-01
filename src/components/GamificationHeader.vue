<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<section class="gamification-header" :aria-label="t('glossarium', 'Mon niveau et mes badges')">
		<div class="gamification-header__top">
			<LevelBar :gamification="gamification" class="gamification-header__level" />
			<SoundToggle />
		</div>
		<p class="gamification-header__streak">
			<span aria-hidden="true">🔥</span>
			<span>{{ streak }}</span>
		</p>
		<ul class="gamification-header__badges" :aria-label="t('glossarium', 'Mes badges')">
			<li v-for="badge in gamification.badges" :key="badge.id" class="gamification-header__badge">
				<BadgeChip :badge="badge" />
			</li>
		</ul>
	</section>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import BadgeChip from '@/components/BadgeChip.vue'
import LevelBar from '@/components/LevelBar.vue'
import SoundToggle from '@/components/SoundToggle.vue'
import { streakText } from '@/utils/gamification'
import type { GamificationSnapshot } from '@/types/api'

const props = defineProps<{
	gamification: GamificationSnapshot
}>()

const streak = computed(() => streakText(props.gamification.streak))
</script>

<style scoped>
.gamification-header {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
	padding: clamp(14px, 3vw, 20px);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 16px);
	background: var(--color-main-background);
	box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
}

.gamification-header__top {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-start;
	justify-content: space-between;
	gap: 0.75rem 1rem;
}

.gamification-header__level {
	flex: 1;
	min-width: min(220px, 100%);
}

.gamification-header__streak {
	display: inline-flex;
	align-items: center;
	gap: 0.4rem;
	align-self: flex-start;
	margin: 0;
	padding: 0.25rem 0.75rem;
	border-radius: 999px;
	background: color-mix(in srgb, var(--color-warning, #f0ad4e) 18%, var(--color-main-background));
	font-size: 0.95rem;
	font-weight: 700;
}

.gamification-header__badges {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-wrap: wrap;
	gap: 0.4rem;
}

.gamification-header__badge {
	display: inline-flex;
}
</style>
