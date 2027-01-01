<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<NcContent appName="glossarium">
		<NcAppContent>
			<main class="glossarium-placeholder">
				<h1>Glossarium</h1>
			</main>
		</NcAppContent>
	</NcContent>
</template>

<script setup lang="ts">
import NcContent from '@nextcloud/vue/components/NcContent'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
</script>

<style scoped>
.glossarium-placeholder {
	padding: 24px;
}
</style>
