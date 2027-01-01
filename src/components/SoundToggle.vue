<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<button
		type="button"
		class="sound-toggle"
		:class="{ 'sound-toggle--muted': !enabled }"
		:aria-pressed="enabled"
		:aria-label="enabled ? t('glossarium', 'Couper le son') : t('glossarium', 'Activer le son')"
		:title="enabled ? t('glossarium', 'Couper le son') : t('glossarium', 'Activer le son')"
		@click.stop="toggle"
	>
		<VolumeHigh v-if="enabled" :size="18" />
		<VolumeOff v-else :size="18" />
		<span class="sound-toggle__label">
			{{ enabled ? t('glossarium', 'Son activé') : t('glossarium', 'Son coupé') }}
		</span>
	</button>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import VolumeHigh from 'vue-material-design-icons/VolumeHigh.vue'
import VolumeOff from 'vue-material-design-icons/VolumeOff.vue'
import { isSoundEnabled, toggleSound } from '@/utils/sound'

const enabled = ref(isSoundEnabled())

function toggle(): void {
	enabled.value = toggleSound()
}
</script>

<style scoped>
.sound-toggle {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 0.35rem;
	min-height: 36px;
	padding: 0.25rem 0.7rem;
	border: 1px solid var(--color-border);
	border-radius: 999px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 0.85rem;
	font-weight: 600;
	cursor: pointer;
	white-space: nowrap;
}

.sound-toggle:hover,
.sound-toggle:focus-visible {
	background: var(--color-background-hover);
}

.sound-toggle--muted {
	color: var(--color-text-maxcontrast);
}
</style>
