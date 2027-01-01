import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { readFileSync } from 'fs'
import { resolve } from 'path'

const dirname = import.meta.dirname

// `appName` and `appVersion` are global identifiers read by @nextcloud/vue.
// The name must be the app id; the version comes from appinfo/info.xml.
const appName = JSON.parse(readFileSync(resolve(dirname, 'package.json'), 'utf8')).name
const appVersion = readFileSync(resolve(dirname, 'appinfo/info.xml'), 'utf8')
	.match(/<version>([^<]+)<\/version>/)?.[1]
if (!appVersion) {
	throw new Error('vite.config.js: <version> not found in appinfo/info.xml')
}

export default defineConfig(({ mode }) => ({
	plugins: [vue()],
	define: {
		'process.env.NODE_ENV': JSON.stringify(mode === 'production' ? 'production' : 'development'),
		'process.env': {},
		'__VUE_OPTIONS_API__': true,
		'__VUE_PROD_DEVTOOLS__': false,
		'__VUE_PROD_HYDRATION_MISMATCH_DETAILS__': false,
		appName: JSON.stringify(appName),
		appVersion: JSON.stringify(appVersion),
	},
	resolve: {
		alias: {
			vue: resolve(dirname, 'node_modules/vue/dist/vue.esm-bundler.js'),
			'@': resolve(dirname, 'src'),
		},
		dedupe: ['vue'],
	},
	build: {
		outDir: 'dist',
		emptyOutDir: true,
		lib: {
			entry: resolve(dirname, 'src/main.ts'),
			name: 'glossarium',
			formats: ['iife'],
			fileName: () => 'js/glossarium-main.js',
		},
		rollupOptions: {
			output: {
				assetFileNames: (assetInfo) => {
					if (assetInfo.name && assetInfo.name.endsWith('.css')) {
						return 'css/glossarium-main.css'
					}
					return 'css/[name][extname]'
				},
				globals: {
					vue: 'Vue',
				},
			},
		},
	},
}))
