// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The assessment rows of one case: the URL, the case filter and the empty answer.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const get = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...a) => get(...a) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

import { readAssessedRows } from '../../src/services/assessedRows.js'

describe('readAssessedRows', () => {
	beforeEach(() => get.mockReset())

	it('asks the register for the rows of one case', async () => {
		get.mockResolvedValue({ data: { results: [{ id: 'a' }] } })
		const rows = await readAssessedRows({ register: 'r s', schema: 'doc' }, 'c1')
		expect(rows).toEqual([{ id: 'a' }])
		expect(get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/r%20s/doc',
			{
				params: { case: 'c1', _limit: 500 },
			},
		)
	})

	it('filters on the declared case field', async () => {
		get.mockResolvedValue({ data: {} })
		expect(
			await readAssessedRows(
				{ register: 'r', schema: 's', caseField: 'zaak' },
				'c2',
			),
		).toEqual([])
		expect(get.mock.calls[0][1].params).toEqual({ zaak: 'c2', _limit: 500 })
	})
})
