/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case's flow runs: the active and the completed runs, read by subject,
 * each run once; and the page a run opens on.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...a) => mockGet(...a) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

const { flowRunPageUrl, readCaseFlowRuns } =
	await import('../../src/services/caseFlowRuns.js')

describe('readCaseFlowRuns', () => {
	beforeEach(() => mockGet.mockReset())

	it('reads the active and the completed runs of the case, and lists each run once', async () => {
		mockGet
			.mockResolvedValueOnce({
				data: { results: [{ uuid: 'r1' }, { uuid: 'r2' }] },
			})
			.mockResolvedValueOnce({
				data: {
					results: [{ uuid: 'r2' }, { uuid: 'r3' }, { name: 'no uuid' }],
				},
			})

		const runs = await readCaseFlowRuns('case-1')

		expect(runs.map((run) => run.uuid)).toEqual(['r1', 'r2', 'r3'])
		expect(mockGet.mock.calls).toEqual([
			[
				'/apps/openregister/api/flow-runs/active',
				{ params: { subject: 'case-1', limit: 50 } },
			],
			[
				'/apps/openregister/api/flow-runs/completed',
				{ params: { subject: 'case-1', limit: 50 } },
			],
		])
	})

	it('reads an answer without results as none', async () => {
		mockGet
			.mockResolvedValueOnce({ data: null })
			.mockResolvedValueOnce({ data: { results: 'x' } })

		expect(await readCaseFlowRuns('case-2')).toEqual([])
	})
})

describe('flowRunPageUrl', () => {
	it("opens OpenRegister's page of the run, under its encoded uuid", () => {
		expect(flowRunPageUrl({ uuid: 'a b' })).toBe(
			'/apps/openregister/flow-runs/a%20b',
		)
	})
})
