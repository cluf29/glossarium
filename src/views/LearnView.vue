<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<main class="learn-view">
		<h1>{{ t('glossarium', 'Apprendre') }}</h1>
		<p class="learn-view__placeholder">
			{{ t('glossarium', "L'espace d'apprentissage (leçons et quiz) arrive à la prochaine étape.") }}
		</p>
	</main>
</template>

<script setup lang="ts">
import { translate as t } from '@nextcloud/l10n'
</script>

<style scoped>
.learn-view {
	padding: 24px;
	max-width: 720px;
}

.learn-view__placeholder {
	color: var(--color-text-maxcontrast);
}
</style>
