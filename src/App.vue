<!--
	SPDX-FileCopyrightText: 2027 Glossarium contributors
	SPDX-License-Identifier: AGPL-3.0-only
-->
<template>
	<NcContent appName="glossarium">
		<NcAppNavigation aria-label="Glossarium">
			<NcAppNavigationItem
				:name="t('glossarium', 'Apprendre')"
				:to="{ name: 'learn' }"
			>
				<template #icon>
					<BookOpenVariant :size="20" />
				</template>
			</NcAppNavigationItem>
			<NcAppNavigationItem
				:name="t('glossarium', 'Leçons')"
				:to="{ name: 'lessons' }"
			>
				<template #icon>
					<FormatListBulleted :size="20" />
				</template>
			</NcAppNavigationItem>
		</NcAppNavigation>

		<NcAppContent>
			<router-view />
		</NcAppContent>
	</NcContent>
</template>

<script setup lang="ts">
import { translate as t } from '@nextcloud/l10n'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import BookOpenVariant from 'vue-material-design-icons/BookOpenVariant.vue'
import FormatListBulleted from 'vue-material-design-icons/FormatListBulleted.vue'
</script>
