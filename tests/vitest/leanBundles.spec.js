// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The production webpack config goes through nextcloud-vue's withLeanBundles:
 * css-loader writes no source maps into the JS (they put 483 KB of CSS
 * mappings into dossiq-shared-nc-vue.js) and no cache group takes async
 * chunks, so the library's lazy chunks stay lazy. The Mail-page entry stays
 * out of the shared chunks: Mail's page loads only that entry.
 */
import { createRequire } from 'node:module'
import { describe, expect, it } from 'vitest'

const require = createRequire(import.meta.url)

describe('webpack.config.js lean bundles', () => {
	const config = require('../../webpack.config.js')

	const cssLoaders = (rules) =>
		rules
			.flatMap((rule) => (Array.isArray(rule.use) ? rule.use : []))
			.filter(
				(entry) =>
					(typeof entry === 'string' ? entry : entry.loader)
					=== 'css-loader',
			)

	it('turns css-loader source maps off', () => {
		const loaders = cssLoaders(config.module.rules)
		expect(loaders.length).toBeGreaterThan(0)
		for (const loader of loaders) {
			expect(loader.options.sourceMap).toBe(false)
		}
	})

	it('keeps every shared cache group to initial chunks', () => {
		const split = config.optimization.splitChunks
		expect(split.chunks).toBe('initial')
		const chunk = (name, initial = true) => ({
			name,
			canBeInitial: () => initial,
		})
		for (const group of Object.values(split.cacheGroups).filter(Boolean)) {
			if (typeof group.chunks === 'function') {
				expect(group.chunks(chunk('main'))).toBe(true)
				expect(group.chunks(chunk('main', false))).toBe(false)
			} else {
				expect(group.chunks).toBe('initial')
			}
		}
	})

	it("keeps the Mail-page entry out of the shared chunks, which Mail's page never loads", () => {
		const groups = config.optimization.splitChunks.cacheGroups
		const mailEntry = { name: 'mailCreateDialog', canBeInitial: () => true }
		for (const name of ['ncVue', 'vendor']) {
			expect(groups[name].chunks(mailEntry)).toBe(false)
		}
	})

	it('puts only the library modules both entries use into the shared chunk', () => {
		const group = Object.values(
			config.optimization.splitChunks.cacheGroups,
		).find((candidate) => candidate && candidate.name === 'dossiq-shared-nc-vue')
		expect(group).toBeTruthy()
		expect(group.minChunks).toBe(2)
	})

	describe('shared chunks guard', () => {
		const guard = config.plugins.find(
			(plugin) =>
				plugin
				&& plugin.constructor
				&& plugin.constructor.name === 'SharedChunksEmitted',
		)

		const run = (emitted) => {
			let after
			guard.apply({
				hooks: {
					afterEmit: {
						tap: (name, fn) => {
							after = fn
						},
					},
				},
			})
			const compilation = {
				errors: [],
				getAsset: (file) =>
					emitted.includes(file) ? { name: file } : undefined,
			}
			after(compilation)
			return compilation.errors
		}

		it('is installed', () => {
			expect(guard).toBeTruthy()
		})

		// The stylesheets templates/index.php and templates/settings/admin.php link.
		const styles = [
			'../css/dossiq-main.css',
			'../css/dossiq-adminSettings.css',
			'../css/dossiq-shared-nc-vue.css',
		]

		it('passes when both shared chunks and the linked stylesheets are emitted', () => {
			expect(
				run([
					'dossiq-shared-vendor.js',
					'dossiq-shared-nc-vue.js',
					...styles,
				]),
			).toEqual([])
		})

		it('fails the build when a shared chunk the templates load is missing', () => {
			const errors = run(['dossiq-shared-vendor.js', ...styles])
			expect(errors).toHaveLength(1)
			expect(errors[0].message).toContain('dossiq-shared-nc-vue.js')
		})

		it('fails the build when a stylesheet the templates link is missing', () => {
			const errors = run([
				'dossiq-shared-vendor.js',
				'dossiq-shared-nc-vue.js',
				...styles.slice(1),
			])
			expect(errors).toHaveLength(1)
			expect(errors[0].message).toContain('dossiq-main.css')
		})
	})
})
