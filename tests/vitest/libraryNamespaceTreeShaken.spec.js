/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A namespace import of the library (`import * as ncVue from
 * '@conduction/nextcloud-vue'`) is only ever read member by member
 * (`ncVue.someHook`). Passing the namespace object itself as a value makes
 * webpack keep every library export in the chunks every page loads: in
 * src/main.js that was 6.3 MB of dossiq-shared-nc-vue.js (the manifest
 * validator, every component) and 1.5 MB of dossiq-main.js.
 */

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const SRC = resolve(fileURLToPath(new URL('.', import.meta.url)), '../../src')

/**
 * Every .js and .vue file under a directory.
 *
 * @param {string} dir The directory.
 * @return {Array<string>} The file paths.
 */
function sourceFiles(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			return sourceFiles(path)
		}
		return /\.(js|vue)$/.test(name) && !/\.spec\.js$/.test(name) ? [path] : []
	})
}

/**
 * The places a library namespace import is used other than through a member read.
 *
 * @param {string} source The file's source.
 * @return {Array<string>} The offending lines.
 */
export function wholeNamespaceUses(source) {
	const names = [
		...source.matchAll(
			/import\s+\*\s+as\s+(\w+)\s+from\s+['"]@conduction\/nextcloud-vue['"]/g,
		),
	].map((m) => m[1])
	return names.flatMap((name) =>
		source.split('\n').filter((line) => {
			const code = line.replace(/\/\/.*$/, '')
			if (/^\s*import\s/.test(code)) {
				return false
			}
			return new RegExp(`\\b${name}\\b(?!\\s*\\.|\\s*\\?\\.)`).test(code)
		}),
	)
}

describe('the library namespace import', () => {
	it('is read member by member everywhere in src', () => {
		const offenders = sourceFiles(SRC)
			.map((file) => [
				relative(SRC, file),
				wholeNamespaceUses(readFileSync(file, 'utf8')),
			])
			.filter(([, lines]) => lines.length > 0)
		expect(offenders).toEqual([])
	})

	it('flags a namespace passed as a value', () => {
		const source =
			"import * as ncVue from '@conduction/nextcloud-vue'\nfollow(router, ncVue)\nhook(ncVue.registerX)\n"
		expect(wholeNamespaceUses(source)).toEqual(['follow(router, ncVue)'])
	})

	it('accepts member reads, also optional ones', () => {
		const source =
			"import * as ncVue from '@conduction/nextcloud-vue'\nhook(ncVue.registerX)\nconst y = ncVue?.registerY\n"
		expect(wholeNamespaceUses(source)).toEqual([])
	})
})
