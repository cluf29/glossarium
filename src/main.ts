/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import { router } from './router'

document.addEventListener('DOMContentLoaded', () => {
	createApp(App).use(createPinia()).use(router).mount('.app-glossarium')
})
