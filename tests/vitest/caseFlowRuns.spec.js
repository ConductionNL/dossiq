/*!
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

const { flowRunPageUrl, readCaseFlowRuns, writingRunsOf } =
	await import('../../src/services/caseFlowRuns.js')

const AUDIT = '/apps/openregister/api/objects/dossiq/case/case-1/audit-trails'

/**
 * Answer each read by its address.
 *
 * @param {object} answers The answer of each address; an Error is thrown.
 * @return {void}
 */
function answer(answers) {
	mockGet.mockImplementation((url) => {
		const reply = answers[url]
		if (reply instanceof Error) {
			return Promise.reject(reply)
		}
		return Promise.resolve({ data: reply ?? null })
	})
}

describe('readCaseFlowRuns', () => {
	beforeEach(() => mockGet.mockReset())

	it('reads the active and the completed runs of the case, and lists each run once', async () => {
		answer({
			'/apps/openregister/api/flow-runs/active': {
				results: [{ uuid: 'r1' }, { uuid: 'r2' }],
			},
			'/apps/openregister/api/flow-runs/completed': {
				results: [{ uuid: 'r2' }, { uuid: 'r3' }, { name: 'no uuid' }],
			},
		})

		const runs = await readCaseFlowRuns('case-1')

		expect(runs.map((run) => run.uuid)).toEqual(['r1', 'r2', 'r3'])
		expect(mockGet).toHaveBeenCalledWith(
			'/apps/openregister/api/flow-runs/active',
			{ params: { subject: 'case-1', limit: 50 } },
		)
		expect(mockGet).toHaveBeenCalledWith(
			'/apps/openregister/api/flow-runs/completed',
			{ params: { subject: 'case-1', limit: 50 } },
		)
	})

	it('reads an answer without results as none', async () => {
		answer({
			'/apps/openregister/api/flow-runs/active': null,
			'/apps/openregister/api/flow-runs/completed': { results: 'x' },
		})

		expect(await readCaseFlowRuns('case-1')).toEqual([])
	})

	it('lists a run that wrote the case without being its subject, with its flow and step', async () => {
		answer({
			[AUDIT]: {
				results: [
					{
						flowRun: 'sync-1',
						flowNode: 'upsert',
						flowStep: 3,
						created: '2026-12-30T10:00:00Z',
					},
					{ created: '2026-12-30T09:00:00Z' },
				],
			},
			'/apps/openregister/api/flow-runs/sync-1': {
				uuid: 'sync-1',
				flowName: 'jira-issue-upsert',
				status: 'completed',
			},
		})

		const runs = await readCaseFlowRuns('case-1')

		expect(runs).toEqual([
			{
				created: '2026-12-30T10:00:00Z',
				uuid: 'sync-1',
				flowName: 'jira-issue-upsert',
				status: 'completed',
				writtenBy: { node: 'upsert', step: 3 },
			},
		])
	})

	it('lists a subject run that also wrote the case once, as a subject run', async () => {
		answer({
			'/apps/openregister/api/flow-runs/active': {
				results: [{ uuid: 'r1', flowName: 'Case behandeling' }],
			},
			[AUDIT]: {
				results: [
					{ flowRun: 'r1', flowNode: 'n', flowStep: 1, created: 'x' },
				],
			},
		})

		const runs = await readCaseFlowRuns('case-1')

		expect(runs).toEqual([{ uuid: 'r1', flowName: 'Case behandeling' }])
		expect(mockGet).not.toHaveBeenCalledWith(
			'/apps/openregister/api/flow-runs/r1',
		)
	})

	it('lists a pruned writing run from the audit rows alone', async () => {
		answer({
			[AUDIT]: [{ flowRun: 'gone', flowNode: 'n', created: 'x' }],
			'/apps/openregister/api/flow-runs/gone': new Error('404'),
		})

		const runs = await readCaseFlowRuns('case-1')

		expect(runs).toEqual([
			{ created: 'x', uuid: 'gone', writtenBy: { node: 'n', step: null } },
		])
	})

	it('still lists the subject runs when the audit rows cannot be read', async () => {
		answer({
			'/apps/openregister/api/flow-runs/active': { results: [{ uuid: 'r1' }] },
			[AUDIT]: new Error('403'),
		})

		expect((await readCaseFlowRuns('case-1')).map((r) => r.uuid)).toEqual(['r1'])
	})
})

describe('writingRunsOf', () => {
	it('names each run once, newest first, with the first step it wrote', () => {
		expect(
			writingRunsOf([
				{
					flowRun: 'a',
					flowNode: 'one',
					flowStep: 1,
					created: '2026-01-01',
				},
				{
					flowRun: 'b',
					flowNode: 'two',
					flowStep: 2,
					created: '2026-03-01',
				},
				{
					flowRun: 'a',
					flowNode: 'three',
					flowStep: 5,
					created: '2026-02-01',
				},
				{ flowRun: ' ' },
				null,
			]).map(({ uuid, node, step }) => [uuid, node, step]),
		).toEqual([
			['b', 'two', 2],
			['a', 'one', 1],
		])
	})

	it('reads no rows as none', () => {
		expect(writingRunsOf(undefined)).toEqual([])
	})
})

describe('flowRunPageUrl', () => {
	it("opens OpenRegister's page of the run, under its encoded uuid", () => {
		expect(flowRunPageUrl({ uuid: 'a b' })).toBe(
			'/apps/openregister/flow-runs/a%20b',
		)
	})
})
