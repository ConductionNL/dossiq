/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Advice on this case type, live (case-type-advice-types 4.1): a case type
 * declares a mandatory Brandveiligheid advice with the Brandweer for four
 * weeks; a case of that type that is received carries the request without
 * anybody asking for it, and the step to the decision is withheld until the
 * advice is in.
 *
 * WHY E2E. The request is placed by a queued job (MandatoryAdviceJob) after
 * the receipt event, and the refusal is the transition engine reading the
 * obligation the request mirrors. Each half has unit tests that hand it the
 * other half's answer; only a real instance shows the job running, the
 * obligation written and the move withheld, and the answer releasing it.
 *
 * The job is run through `occ background-job:execute` (occRunQueuedJobs): a
 * throwaway instance's cron runs minutes behind, and waiting for it would
 * measure the cron rather than the job.
 *
 * Needs decidiq: a consultation raises its decidiq advice decision and fails
 * closed without it.
 *
 * @spec openspec/changes/archive/2026-12-07-case-type-advice-types/tasks.md
 * @spec openspec/specs/consultation-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	executeTransition,
	FIXTURE_SCHEMAS,
	getAvailableTransitions,
	getRequestToken,
	listObjects,
	objectId,
	patchObject,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { occRunQueuedJobs } from './helpers/occ.ts'

const API = '/index.php/apps/dossiq/api'
const ADVICE = 'Brandveiligheid'

test.describe('A mandatory advice type on the case type', () => {
	test.setTimeout(240_000)

	let api: APIRequestContext
	let token = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS,
			'obligation',
			'advisoryBody',
		])
		await api.dispose()
	})

	/**
	 * The consultations on a case, read through dossiq's API.
	 *
	 * @param caseId The case.
	 * @return The consultation rows.
	 */
	async function consultationsOn(caseId: string): Promise<any[]> {
		const res = await api.get(`${API}/consultations/case/${caseId}`, {
			headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
		})
		expect(res.status(), `GET consultations of ${caseId}`).toBe(200)
		const body = await res.json()
		return Array.isArray(body)
			? body
			: (body.results ?? body.consultations ?? [])
	}

	test('a received case carries the request, and the decision waits for the answer', async () => {
		const machine = await seedStateMachine(api, token)

		// The step to the decision declares that open advice holds it.
		const transitions = [
			{
				id: 't1',
				label: 'Start behandeling',
				fromStatus: machine.statusReceived,
				toStatus: machine.statusInProgress,
				guards: [],
			},
			{
				id: 't2',
				label: 'Besluit',
				fromStatus: machine.statusInProgress,
				toStatus: machine.statusDone,
				guards: [],
				requiresSettled: [
					{ kind: 'obligationOpen', obligationKind: 'advice' },
				],
			},
		]
		const wf = await createObject(api, token, 'workflowTemplate', {
			title: `${RUN_PREFIX} Workflow with mandatory advice`,
			caseType: machine.caseTypeId,
			isActive: true,
			isDraft: false,
			version: 2,
			transitions: JSON.stringify(transitions),
		})
		expect(objectId(wf)).toBeTruthy()
		await patchObject(
			api,
			token,
			'workflowTemplate',
			machine.workflowTemplateId,
			{ isActive: false },
		)

		const brandweer = await createObject(api, token, 'advisoryBody', {
			name: `${RUN_PREFIX} Brandweer`,
			type: 'external',
			active: true,
		})
		const brandweerId = trackCreatedObject('advisoryBody', objectId(brandweer))

		await patchObject(api, token, 'caseType', machine.caseTypeId, {
			adviceTypes: [
				{
					name: ADVICE,
					mandatory: true,
					advisoryBody: brandweerId,
					defaultTerm: 'P4W',
				},
				{
					name: 'Welstandstoets',
					mandatory: false,
					advisoryBody: brandweerId,
					defaultTerm: 'P3W',
				},
			],
		})

		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} Mandatory advice on receipt`,
			caseType: machine.caseTypeId,
		})
		const caseId = objectId(seeded)

		// The job is queued on receipt; run it now rather than wait for cron.
		let requests: any[] = []
		await expect
			.poll(
				async () => {
					const ran = await occRunQueuedJobs(
						'OCA\\Dossiq\\BackgroundJob\\MandatoryAdviceJob',
						caseId,
					)
					requests = await consultationsOn(caseId)
					return requests.length > 0 ? requests.length : -ran.length
				},
				{ timeout: 60_000, intervals: [1_000, 2_000, 3_000] },
			)
			.toBeGreaterThan(0)

		expect(requests, 'only the mandatory advice type is placed').toHaveLength(1)
		const request = requests[0]
		expect(request.subject).toBe(ADVICE)
		expect(request.mandatory).toBe(true)
		expect(String(request.adviceAuthority)).toContain('Brandweer')
		const due = new Date()
		due.setDate(due.getDate() + 28)
		expect(String(request.latestResponseDate).slice(0, 10)).toBe(
			due.toISOString().slice(0, 10),
		)

		const obligations = await listObjects(api, 'obligation', { case: caseId })
		for (const row of obligations)
			trackCreatedObject('obligation', objectId(row))

		// Into handling, where the decision is the next step.
		const started = await executeTransition(api, token, caseId, 't1')
		expect(started.status, JSON.stringify(started.body)).toBe(200)

		const held = await getAvailableTransitions(api, token, caseId)
		expect(held.status).toBe(200)
		expect(held.body.transitions.map((entry: any) => entry.id)).not.toContain(
			't2',
		)
		const withheld = (held.body.withheld ?? []).find(
			(row: any) => row.id === 't2',
		)
		expect(withheld, 'the decision is withheld with its reason').toBeTruthy()
		expect(withheld.reasons.join(' ')).toContain(ADVICE)

		const refused = await executeTransition(api, token, caseId, 't2')
		expect(
			refused.status,
			'the step to the decision is refused',
		).toBeGreaterThanOrEqual(400)

		// The Brandweer acknowledges, works on it and answers: the request's own
		// lifecycle walks open, received, in handling, advice given.
		for (const status of ['received', 'in_handling']) {
			const moved = await api.post(
				`${API}/consultations/${objectId(request)}/status`,
				{
					headers: {
						requesttoken: token,
						'Content-Type': 'application/json',
						'OCS-APIRequest': 'true',
					},
					data: { status },
				},
			)
			expect(
				moved.status(),
				`request to ${status}: ${await moved.text()}`,
			).toBe(200)
		}
		const answered = await api.post(
			`${API}/consultations/${objectId(request)}/response`,
			{
				headers: {
					requesttoken: token,
					'Content-Type': 'application/json',
					'OCS-APIRequest': 'true',
				},
				data: { advice: 'positive', notes: 'Geen bezwaar.' },
			},
		)
		expect(answered.status(), await answered.text()).toBe(200)

		const released = await getAvailableTransitions(api, token, caseId)
		expect(released.body.transitions.map((entry: any) => entry.id)).toContain(
			't2',
		)
		expect(released.body.withheld ?? []).toEqual([])

		const decided = await executeTransition(api, token, caseId, 't2')
		expect(decided.status, JSON.stringify(decided.body)).toBe(200)
	})
})
