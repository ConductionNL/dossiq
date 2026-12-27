/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An old reference finds the case a record moved onto: by the case's
 * externalReference first, then by the record's own migratedTo.
 *
 * @spec openspec/specs/dossiq-sociaal-domein-participatiewet/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...a) => mockGet(...a) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

const { caseIdByReference } = await import('../../src/services/caseByReference.js')

describe('caseIdByReference', () => {
	beforeEach(() => mockGet.mockReset())

	it('asks nothing for an empty reference', async () => {
		expect(await caseIdByReference('')).toBe('')
		expect(mockGet).not.toHaveBeenCalled()
	})

	it('answers the case whose externalReference is the reference', async () => {
		mockGet.mockResolvedValueOnce({ data: { results: [{ id: 'case-9' }] } })

		expect(await caseIdByReference('rec-1', 'uitkering')).toBe('case-9')
		expect(mockGet).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/case',
			{
				params: { externalReference: 'rec-1', _limit: 1 },
			},
		)
		expect(mockGet).toHaveBeenCalledTimes(1)
	})

	it('reads the case id from @self when the row carries no id', async () => {
		mockGet.mockResolvedValueOnce({
			data: { results: [{ '@self': { id: 'case-8' } }] },
		})

		expect(await caseIdByReference('rec-1')).toBe('case-8')
	})

	it("falls back to the record's own migratedTo, read from its schema", async () => {
		mockGet
			.mockResolvedValueOnce({ data: { results: [] } })
			.mockResolvedValueOnce({ data: { migratedTo: 'case-7' } })

		expect(await caseIdByReference('rec 2', 'uitkering')).toBe('case-7')
		expect(mockGet).toHaveBeenLastCalledWith(
			'/apps/openregister/api/objects/dossiq/uitkering/rec%202',
		)
	})

	it('answers nothing without a schema to fall back on, or when a read fails', async () => {
		mockGet.mockResolvedValueOnce({ data: { results: [] } })
		expect(await caseIdByReference('rec-3')).toBe('')
		expect(mockGet).toHaveBeenCalledTimes(1)

		mockGet
			.mockRejectedValueOnce(new Error('down'))
			.mockRejectedValueOnce(new Error('down'))
		expect(await caseIdByReference('rec-4', 'uitkering')).toBe('')
	})
})
