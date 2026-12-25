/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The calculation client: OpenRegister's operators, or nothing when it cannot
 * say; and a tried calculation, whose refusal is an answer, never a throw.
 *
 * @spec openspec/specs/property-definition-management/spec.md#requirement-a-computed-field-declares-a-json-expression-not-a-template-req-pdm-13
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
const mockPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { get: (...a) => mockGet(...a), post: (...a) => mockPost(...a) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

const { fetchCalculationOperators, tryCalculation } =
	await import('../../src/services/calculationApi.js')

describe('fetchCalculationOperators', () => {
	beforeEach(() => mockGet.mockReset())

	it("answers OpenRegister's list when it carries operators", async () => {
		const data = { operators: [{ name: 'add' }] }
		mockGet.mockResolvedValueOnce({ data })

		expect(await fetchCalculationOperators()).toBe(data)
		expect(mockGet).toHaveBeenCalledWith(
			'/apps/openregister/api/schemas/calculation-operators',
		)
	})

	it('answers null for an answer without operators, or a failed read', async () => {
		mockGet.mockResolvedValueOnce({ data: { operators: 'none' } })
		expect(await fetchCalculationOperators()).toBeNull()

		mockGet.mockRejectedValueOnce(new Error('404'))
		expect(await fetchCalculationOperators()).toBeNull()
	})
})

describe('tryCalculation', () => {
	beforeEach(() => mockPost.mockReset())

	it('posts the calculation with the object and answers the result', async () => {
		mockPost.mockResolvedValueOnce({ data: { ok: true, value: 42 } })

		expect(await tryCalculation({ add: [40, 2] }, { id: 'o1' })).toEqual({
			ok: true,
			value: 42,
		})
		expect(mockPost).toHaveBeenCalledWith(
			'/apps/openregister/api/schemas/calculation-evaluate',
			{
				calculation: { add: [40, 2] },
				object: { id: 'o1' },
			},
		)
	})

	it("answers a refusal with OpenRegister's body, marked not ok", async () => {
		mockPost.mockRejectedValueOnce({
			response: { data: { error: { path: 'add' } } },
		})
		expect(await tryCalculation({}, {})).toEqual({
			ok: false,
			error: { path: 'add' },
		})

		mockPost.mockRejectedValueOnce(new Error('network'))
		expect(await tryCalculation({}, {})).toEqual({ ok: false, error: {} })
	})
})
