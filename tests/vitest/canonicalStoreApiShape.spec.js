/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Every OpenRegister object call in src/ goes through the canonical
 * nextcloud-vue object store API; no phantom method and no `filters: {}`
 * wrapper around a collection fetch.
 *
 * @spec openspec/specs/dossiq-canonical-store-api/spec.md
 */

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

const SRC = join(__dirname, '..', '..', 'src')
const CANONICAL = new Set([
	'fetchCollection',
	'fetchObject',
	'saveObject',
	'deleteObject',
	'uploadFiles',
	'resolveReferences',
	'registerObjectType',
	'fetchCollectionForOptions',
])
const PHANTOM = [
	'fetch',
	'get',
	'getObject',
	'getCollection',
	'create',
	'update',
	'delete',
	'upload',
]

/**
 * All .js and .vue sources under a directory.
 *
 * @param {string} dir The directory to walk.
 * @return {string[]} The file paths.
 */
function sources(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			return sources(path)
		}
		return /\.(js|vue)$/.test(name) ? [path] : []
	})
}

const calls = sources(SRC).flatMap((file) => {
	const text = readFileSync(file, 'utf8')
	const found = [
		...text.matchAll(/(?:objectStore|useObjectStore\(\))\.([A-Za-z]+)\(/g),
	]
	return found.map((match) => ({ file, method: match[1], at: match.index, text }))
})

describe('canonical object store API in src/', () => {
	it('finds the object store calls it checks', () => {
		const methods = new Set(calls.map((call) => call.method))
		expect(methods.has('fetchCollection')).toBe(true)
		expect(methods.has('fetchObject')).toBe(true)
		expect(methods.has('saveObject')).toBe(true)
		expect(methods.has('deleteObject')).toBe(true)
		expect(methods.has('uploadFiles')).toBe(true)
	})

	it('calls no phantom fetch, get, create, update, delete or upload method', () => {
		const phantom = calls
			.filter((call) => PHANTOM.includes(call.method))
			.map((call) => `${call.file}: objectStore.${call.method}()`)
		expect(phantom).toEqual([])
	})

	it('calls only canonical methods on the object store', () => {
		const other = calls
			.filter((call) => !CANONICAL.has(call.method))
			.map((call) => `${call.file}: objectStore.${call.method}()`)
		expect(other).toEqual([])
	})

	it('never wraps collection filters in a filters: {} object', () => {
		const wrapped = calls
			.filter((call) => call.method === 'fetchCollection')
			.filter((call) =>
				/^\s*filters\s*:/m.test(
					call.text.slice(call.at, call.at + 300).split(')')[0],
				),
			)
			.map((call) => call.file)
		expect(wrapped).toEqual([])
	})
})
