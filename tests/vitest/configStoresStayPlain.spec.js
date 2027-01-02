/*!
 * The settings and ZGW mapping stores wrap dossiq's own REST endpoints, not
 * OpenRegister objects, so they stay plain Pinia stores: they are built with
 * `defineStore`, never with the library's object store, and their reads go to
 * the dossiq endpoint and nowhere else.
 *
 * @spec openspec/specs/dossiq-canonical-store-api/spec.md
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))

const { useZgwMappingStore } = await import('../../src/store/modules/zgwMapping.js')

const MODULES = join(__dirname, '..', '..', 'src', 'store', 'modules')

/**
 * The source of one store module.
 *
 * @param {string} name The module file name.
 * @return {string} Its source text.
 */
function source(name) {
	return readFileSync(join(MODULES, name), 'utf8')
}

describe('stores that wrap a dossiq-specific REST endpoint', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		globalThis.OC = { requestToken: 'token-1' }
	})

	it.each([
		['settings.js', '/apps/dossiq/api/settings'],
		['zgwMapping.js', '/apps/dossiq/api/zgw-mappings'],
	])(
		'%s is a plain defineStore over %s, not an object store',
		(name, endpoint) => {
			const text = source(name)

			expect(text).toMatch(/import \{ defineStore \} from 'pinia'/)
			expect(text).toMatch(/export const use\w+Store = defineStore\(/)
			expect(text).toContain(`'${endpoint}'`)
			expect(text).not.toMatch(/createObjectStore|useObjectStore/)
		},
	)

	it('reads the ZGW mappings from the dossiq endpoint only', async () => {
		const asked = []
		globalThis.fetch = vi.fn(async (url, init) => {
			asked.push({ url, method: init.method })
			return { ok: true, json: async () => ({ mappings: { zaak: { a: 1 } } }) }
		})
		const store = useZgwMappingStore()

		const mappings = await store.fetchMappings()

		expect(asked).toEqual([
			{ url: '/index.php/apps/dossiq/api/zgw-mappings', method: 'GET' },
		])
		expect(mappings).toEqual({ zaak: { a: 1 } })
		expect(store.$id).toBe('zgwMapping')
		expect(Object.keys(store.$state).sort()).toEqual([
			'error',
			'loading',
			'mappings',
		])
	})
})
