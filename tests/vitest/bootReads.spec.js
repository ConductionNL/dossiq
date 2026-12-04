/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The page carries the GETs its shell asks at boot; the first matching GET
 * of each is served from the page, any later one goes to the network.
 *
 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
import { answerBootRead, bootReadPath, installBootReads, readBootReads } from '../../src/services/bootReads.js'

const CARRIED = [
	{ path: '/api/manifest', data: { menu: [] } },
	{ path: '/api/settings', data: { register: 'dossiq' } },
	{ path: '/api/preferences/cn_saved_view_menu', data: { value: null } },
]

/**
 * A stand-in axios client that records its interceptors.
 *
 * @return {object} The client.
 */
function client() {
	const handlers = new Map()
	let next = 0
	return {
		handlers,
		interceptors: {
			request: {
				use: vi.fn((fn) => { handlers.set(++next, fn); return next }),
				eject: vi.fn((id) => handlers.delete(id)),
			},
		},
		/** Run a request config through the installed interceptors. */
		run(config) {
			return [...handlers.values()].reduce((c, fn) => fn(c), config)
		},
	}
}

describe('bootReadPath', () => {
	it('takes the path after /apps/dossiq, with or without index.php', () => {
		expect(bootReadPath('/index.php/apps/dossiq/api/manifest')).toBe('/api/manifest')
		expect(bootReadPath('http://localhost/apps/dossiq/api/settings')).toBe('/api/settings')
	})

	it('carries nothing for another app, a query or params', () => {
		expect(bootReadPath('/index.php/apps/openregister/api/settings')).toBeNull()
		expect(bootReadPath('/index.php/apps/dossiq/api/settings?x=1')).toBeNull()
		expect(bootReadPath('/index.php/apps/dossiq/api/settings', { x: 1 })).toBeNull()
	})
})

describe('readBootReads', () => {
	it('maps the carried list by path, skipping malformed entries', () => {
		const reads = readBootReads(() => [...CARRIED, { path: 5 }, { data: 1 }, null])
		expect([...reads.keys()]).toEqual(['/api/manifest', '/api/settings', '/api/preferences/cn_saved_view_menu'])
	})

	it('is empty without the state, or when reading it throws', () => {
		expect(readBootReads(() => []).size).toBe(0)
		expect(readBootReads(() => ({ not: 'a list' })).size).toBe(0)
		expect(readBootReads(() => { throw new Error('no state') }).size).toBe(0)
	})
})

describe('answerBootRead', () => {
	it('answers the first GET from the page and lets the second go out', async () => {
		const reads = readBootReads(() => CARRIED)
		const first = answerBootRead({ method: 'get', url: '/index.php/apps/dossiq/api/manifest' }, reads)
		await expect(first.adapter()).resolves.toMatchObject({ status: 200, data: { menu: [] } })
		const second = answerBootRead({ method: 'get', url: '/index.php/apps/dossiq/api/manifest' }, reads)
		expect(second.adapter).toBeUndefined()
	})

	it('never answers a write', () => {
		const reads = readBootReads(() => CARRIED)
		const put = answerBootRead({ method: 'put', url: '/index.php/apps/dossiq/api/settings' }, reads)
		expect(put.adapter).toBeUndefined()
		expect(reads.has('/api/settings')).toBe(true)
	})
})

describe('installBootReads', () => {
	it('installs nothing when the page carries nothing', () => {
		const c = client()
		expect(installBootReads({ client: c, read: () => [] })).toBe(false)
		expect(c.interceptors.request.use).not.toHaveBeenCalled()
	})

	it('serves each carried GET once, then removes itself', async () => {
		const c = client()
		expect(installBootReads({ client: c, read: () => CARRIED })).toBe(true)
		const served = CARRIED.map(({ path }) => c.run({ method: 'get', url: '/index.php/apps/dossiq' + path }))
		await Promise.all(served.map((config) => expect(config.adapter()).resolves.toMatchObject({ status: 200 })))
		expect(c.interceptors.request.eject).toHaveBeenCalledTimes(1)
		expect(c.handlers.size).toBe(0)
	})
})

describe('main.js', () => {
	it('installs the boot reads before the app mounts', () => {
		const source = readFileSync(resolve(__dirname, '..', '..', 'src', 'main.js'), 'utf8')
		const install = source.indexOf('installBootReads()')
		expect(install).toBeGreaterThan(-1)
		expect(source.indexOf("app.mount('#content')")).toBeGreaterThan(install)
	})
})
