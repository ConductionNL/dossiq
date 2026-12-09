// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Which registers integriq lists (dossiq#3188 part 3, task 2).
 *
 * @spec openspec/changes/registry-backed-fields-take-over-the-fixed-slots/tasks.md
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { forgetPropertySources, hasPropertySource, propertySources, providerIdsOf } from '../../src/services/propertySources.js'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

describe('integriq property sources', () => {
	beforeEach(() => {
		forgetPropertySources()
		axios.get.mockReset()
	})

	it('reads the ids from a list of providers, bare or under results', () => {
		expect(providerIdsOf([{ id: 'bag', label: 'BAG' }, { id: 'BRP' }, 'kvk', { id: 'bag' }, { label: 'no id' }])).toEqual(['bag', 'brp', 'kvk'])
		expect(providerIdsOf({ results: [{ id: 'kvk' }] })).toEqual(['kvk'])
		expect(providerIdsOf(null)).toEqual([])
	})

	it('asks integriq once per page', async () => {
		axios.get.mockResolvedValue({ data: [{ id: 'brp' }] })

		expect(await hasPropertySource('brp')).toBe(true)
		expect(await hasPropertySource('bag')).toBe(false)
		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(axios.get).toHaveBeenCalledWith('/apps/integriq/api/property-sources')
	})

	it('answers no registers when integriq is missing or fails', async () => {
		axios.get.mockRejectedValue(Object.assign(new Error('Not found'), { response: { status: 404 } }))

		expect(await propertySources()).toEqual([])
		expect(await hasPropertySource('kvk')).toBe(false)
	})

	it('answers no registers for an empty list', async () => {
		axios.get.mockResolvedValue({ data: [] })

		expect(await propertySources()).toEqual([])
	})
})
