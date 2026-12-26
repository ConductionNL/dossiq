/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page's Integrations and Map layers tabs carry how many there are
 * (board DqSettingsGeneral), read from OpenRegister's list totals; a list
 * that cannot be read leaves its tab without a number.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const get = vi.fn()

vi.mock('@nextcloud/auth', () => ({ getRequestToken: () => 'token-1' }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))

/**
 * A fetch answer.
 *
 * @param {number} status The status.
 * @param {object|Error} body The JSON body, or an error its read throws.
 * @return {object} The response.
 */
function answer(status, body) {
	const read = vi.fn(async () => {
		if (body instanceof Error) {
			throw body
		}
		return body
	})
	return { ok: status >= 200 && status < 300, status, json: read, read }
}

const { fetchAdminTabCounts } = await import('../../src/services/adminTabCounts.js')
const { houseStyleFields } = await import('../../src/views/settings/adminFields.js')

describe('the admin tab counts', () => {
	beforeEach(() => {
		get.mockReset()
		globalThis.fetch = (...args) => get(...args)
	})

	it("counts dossiq's connections and the map layers from the list totals", async () => {
		get.mockImplementation(async (url) =>
			answer(200, { total: url.includes('app_connection') ? 9 : 4 }),
		)

		expect(await fetchAdminTabCounts()).toEqual({
			integrations: 9,
			'map-layers': 4,
		})
		const urls = get.mock.calls.map(([url]) => url)
		expect(urls).toEqual([
			'/index.php/apps/openregister/api/objects/integriq/app_connection?app=dossiq&_limit=1',
			'/index.php/apps/openregister/api/objects/dossiq/wmsLayer?_limit=1',
		])
		expect(get.mock.calls[0][1].headers.requesttoken).toBe('token-1')
	})

	it('sends both reads at once, without waiting for an answer', () => {
		get.mockImplementation(() => new Promise(() => {}))

		fetchAdminTabCounts()

		expect(get).toHaveBeenCalledTimes(2)
	})

	it("leaves a tab without a number when its list cannot be read, and reads the refusal's body", async () => {
		const refused = answer(404, { message: 'Register not found' })
		get.mockImplementation(async (url) =>
			url.includes('app_connection') ? refused : answer(200, {}),
		)

		expect(await fetchAdminTabCounts()).toEqual({})
		expect(refused.read).toHaveBeenCalled()
	})

	it('takes no total from a refusal that carries one, nor a negative or broken total', async () => {
		get.mockImplementation(async (url) => (url.includes('app_connection')
			? answer(500, { total: 3 })
			: answer(200, { total: -1 })))
		expect(await fetchAdminTabCounts()).toEqual({})

		get.mockImplementation(async (url) => answer(200, { total: url.includes('app_connection') ? 2.5 : 0 }))
		expect(await fetchAdminTabCounts()).toEqual({ 'map-layers': 0 })
	})

	it('leaves a tab without a number when the request fails or the body is no JSON', async () => {
		get.mockImplementation(async (url) => {
			if (url.includes('wmsLayer')) {
				throw new Error('offline')
			}
			return answer(200, new Error('not json'))
		})

		expect(await fetchAdminTabCounts()).toEqual({})
	})
})

describe('the house style logo field', () => {
	it('reads Other logo on its upload button, as the board draws it', () => {
		const logo = houseStyleFields((app, text) => text).find(
			(field) => field.key === 'logo',
		)

		expect(logo.uploadLabel).toBe('Other logo')
	})
})
