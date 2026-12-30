/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 spec-coverage tests for semantic-case-intake. The backend /
 * cross-app scenarios (SemanticTypeResolver discovery, graceful degrade,
 * the pipelinq→dossiq handoff execution, and the declarative notification)
 * run inside OpenRegister's handoff engine + pipelinq's produce-side and
 * carry @e2e excludes in the spec (proven by PHPUnit against the REAL
 * HandoffKindContracts, plus OR's own engine tests). This test covers the
 * dossiq-owned UI surface: where a case that came in through a pipelinq
 * request shows where it came from.
 *
 * The board decides how that looks. DqCase draws no separate "received via
 * handoff" block: the case's Linked card ("Gekoppeld") carries "Vraag in
 * pipelinq", the request the case was converted from, as a link into
 * pipelinq, and the case's own Started date is the moment it came in. The
 * request names its case in `caseReference` ("on a request it is the single
 * case the request converted into"), so the link is the provenance and its
 * target is the source. The earlier `handoff-provenance` block with "Received
 * via handoff" and "Open source object" is not on the board and is gone from
 * the app; this spec followed it until 30 Nov 2026.
 *
 * Needs pipelinq: the Linked card leaves out the pipelinq leaf on an
 * instance without it, so the test skips, saying why, when the ticket
 * schema is not there.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { request as pwRequest } from '@playwright/test'
import { STORAGE_STATE } from '../helpers/auth.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
} from '../helpers/fixtures.ts'

const APP = '/index.php/apps/dossiq'
const TICKETS = '/index.php/apps/openregister/api/objects/pipelinq/ticket'

test.describe('Semantic case intake — handoff provenance UI', () => {
	let api: APIRequestContext
	let token: string
	let caseId: string
	let requestId = ''
	let pipelinqHere = false

	test.beforeAll(async ({ baseURL }) => {
		api = await pwRequest.newContext({ baseURL, storageState: STORAGE_STATE })
		token = await getRequestToken(api)
		const ct = await ensureCaseType(api, token)
		// A case that looks handoff-created: the mandatory contract `source`
		// field maps to handoffSource. The case schema's intakeChannel enum has
		// no 'handoff', so the channel is 'other'.
		const kase = await seedCase(api, token, {
			title: `${RUN_PREFIX} handoff intake`,
			caseType: ct.id,
			description: 'Case that arrived via the ns#Case semantic handoff.',
			intakeChannel: 'other',
			handoffSource: 'urn:openregister:pipelinq:request:demo-123',
		})
		caseId = objectId(kase)

		// The request it was converted from, as pipelinq stores it. Only a
		// missing ticket schema (no pipelinq) skips; a refused write fails.
		const probe = await api.get(`${TICKETS}?_limit=1`, {
			headers: { requesttoken: token },
		})
		pipelinqHere = probe.ok()
		if (!pipelinqHere) {
			return
		}
		const res = await api.post(TICKETS, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: {
				ticketType: 'request',
				title: `${RUN_PREFIX} request that became a case`,
				caseReference: caseId,
			},
		})
		expect(res.ok(), await res.text()).toBe(true)
		requestId = objectId(await res.json())
	})

	test.afterAll(async () => {
		if (requestId !== '') {
			await api.delete(`${TICKETS}/${requestId}`, {
				headers: { requesttoken: token },
			})
		}
		await cleanupRunObjects(api, token)
		await api?.dispose()
	})

	// The Werkvoorraad ("All cases in progress") list was retired (work-queue
	// streamlining); the handoff-provenance scenario is covered on the case.
	// @e2e openspec/specs/semantic-case-intake/spec.md#behandelaar-sees-the-handoff-case-with-origin
	test('case detail links the pipelinq request the case came from', async ({
		page,
	}) => {
		test.skip(
			!pipelinqHere,
			'pipelinq is not installed: the Linked card has no pipelinq leaf to show',
		)

		await page.goto(`${APP}/cases/${caseId}`)
		const link = page.getByRole('link', { name: 'Question in pipelinq' })
		await expect(link).toBeVisible({ timeout: 20000 })
		await expect(link).toHaveAttribute(
			'href',
			new RegExp(`/apps/pipelinq/tickets/${requestId}`),
		)
	})
})
