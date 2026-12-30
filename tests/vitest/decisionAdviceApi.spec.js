/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The decision-advice client: the case's form, a recommendation, an
 * override, and a refusal read as the server's sentence.
 *
 * @spec openspec/specs/enforcement-lhs/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
const mockPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { get: (...a) => mockGet(...a), post: (...a) => mockPost(...a) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

const { adviceForm, adviceRefusal, decide, recommend } =
	await import('../../src/services/decisionAdviceApi.js')

describe('decisionAdviceApi', () => {
	beforeEach(() => {
		mockGet.mockReset()
		mockPost.mockReset()
	})

	it("reads the case's advice form under the encoded case id", async () => {
		mockGet.mockResolvedValueOnce({ data: { fields: [] } })

		expect(await adviceForm('case/1')).toEqual({ fields: [] })
		expect(mockGet).toHaveBeenCalledWith(
			'/apps/dossiq/api/decision-advice/case/case%2F1/form',
		)
	})

	it('asks for a recommendation with the case and its inputs', async () => {
		mockPost.mockResolvedValueOnce({ data: { outcome: 'last-onder-dwangsom' } })

		expect(await recommend('case-1', { ernst: 'hoog' })).toEqual({
			outcome: 'last-onder-dwangsom',
		})
		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/decision-advice/recommend',
			{
				caseId: 'case-1',
				inputs: { ernst: 'hoog' },
			},
		)
	})

	it('overrides an advice with the outcome and the reason', async () => {
		mockPost.mockResolvedValueOnce({ data: { overridden: true } })

		expect(
			await decide('adv-1', {
				outcome: 'waarschuwing',
				reason: 'Eerste overtreding',
			}),
		).toEqual({
			overridden: true,
		})
		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/decision-advice/override',
			{
				adviceId: 'adv-1',
				outcome: 'waarschuwing',
				reason: 'Eerste overtreding',
			},
		)
	})

	it("reads a refusal as the server's error, then its message, then the fallback", () => {
		expect(
			adviceRefusal(
				{ response: { data: { error: 'Geen recht', message: 'x' } } },
				'fb',
			),
		).toBe('Geen recht')
		expect(
			adviceRefusal(
				{ response: { data: { message: 'Onbekend advies' } } },
				'fb',
			),
		).toBe('Onbekend advies')
		expect(adviceRefusal({ response: { data: { error: '' } } }, 'fb')).toBe('fb')
		expect(adviceRefusal(undefined, 'fb')).toBe('fb')
	})
})
