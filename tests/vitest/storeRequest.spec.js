// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The store's request helpers: a JSON request carries the Nextcloud headers
 * and a body only when given one, a failed answer throws with its reason, and
 * a guarded call keeps the store's loading and error state.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
	guarded,
	jsonAnswer,
	jsonRequest,
} from '../../src/store/modules/storeRequest.js'

vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => `/index.php${u}` }))

describe('jsonRequest', () => {
	beforeEach(() => {
		globalThis.OC = { requestToken: 'tok-1' }
		globalThis.fetch = vi.fn().mockResolvedValue('response')
	})
	afterEach(() => {
		delete globalThis.OC
	})

	it('sends JSON with the request token, and the body when there is one', async () => {
		expect(
			await jsonRequest('/apps/dossiq/api/x', {
				method: 'POST',
				body: { a: 1 },
			}),
		).toBe('response')
		expect(globalThis.fetch).toHaveBeenCalledWith(
			'/index.php/apps/dossiq/api/x',
			{
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					requesttoken: 'tok-1',
					'OCS-APIREQUEST': 'true',
				},
				body: '{"a":1}',
			},
		)
	})

	it('sends no body when none is given', async () => {
		await jsonRequest('/apps/dossiq/api/x', { method: 'GET' })

		expect(globalThis.fetch.mock.calls[0][1]).not.toHaveProperty('body')
	})
})

describe('jsonAnswer', () => {
	it('reads a good answer as JSON', async () => {
		expect(
			await jsonAnswer({ ok: true, json: async () => ({ id: 1 }) }, 'Load'),
		).toEqual({ id: 1 })
	})

	it('throws a failed answer with what failed and why', async () => {
		await expect(
			jsonAnswer({ ok: false, statusText: 'Forbidden' }, 'Load cases'),
		).rejects.toThrow('Load cases: Forbidden')
	})
})

describe('guarded', () => {
	it('answers the work and leaves the store loaded without an error', async () => {
		const store = { loading: false, error: 'old' }
		let loadingDuringWork = null

		const answer = await guarded(store, {
			work: async () => {
				loadingDuringWork = store.loading
				return 'done'
			},
			failed: vi.fn(),
		})

		expect(answer).toBe('done')
		expect(loadingDuringWork).toBe(true)
		expect(store).toEqual({ loading: false, error: null })
	})

	it('records a failure on the store, tells the caller and answers null', async () => {
		const store = { loading: false, error: null }
		const failed = vi.fn()

		const answer = await guarded(store, {
			work: async () => {
				throw new Error('Netwerkfout')
			},
			failed,
		})

		expect(answer).toBeNull()
		expect(store).toEqual({ loading: false, error: 'Netwerkfout' })
		expect(failed).toHaveBeenCalledWith(
			expect.objectContaining({ message: 'Netwerkfout' }),
		)
	})
})
