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
				v-if="canManage"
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
import { onMounted, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import BookOpenVariant from 'vue-material-design-icons/BookOpenVariant.vue'
import FormatListBulleted from 'vue-material-design-icons/FormatListBulleted.vue'
import { listLessons } from '@/api/client'

// Management screens are only shown to a user who owns at least one lesson.
// A shared learner account only sees "Apprendre".
const canManage = ref(false)

onMounted(async () => {
	try {
		const lessons = await listLessons()
		canManage.value = lessons.some(lesson => lesson.role === 'owner')
	} catch {
		canManage.value = false
	}
})
</script>
