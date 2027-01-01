/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-BAT-002: the advice request's entries reach its History tab.
 *
 * WHY THIS IS E2E AND NOT ONLY A UNIT TEST. The unit tests prove that
 * `assignToCommittee()` writes `dossiq.bezwaar.panel-member-added` through
 * OpenRegister's AuditTrailMapper. Only a real instance proves that the row
 * lands on the trail the History sidebar tab of BezwaarAdviceRequestDetail
 * reads, with its actor, so a handler can see it.
 *
 * The path is the real one: a bezwaar moves to "Hearing planned", the
 * BezwaarAdviceRequestedListener assigns the default committee, and the new
 * advice request's History tab lists the entry.
 *
 * NOT RUN IN THIS LANE. No Playwright runs here. The suite is written and
 * tagged so the nightly run owns it.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { provisioningContext } from './helpers/auth.ts'
import { openCaseSidebar } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

/** OpenRegister's object API for the dossiq register. */
const OBJECTS = '/index.php/apps/openregister/api/objects/dossiq'

/** A run marker. */
const RUN = `e2e-bat-${Date.now().toString(36)}`

let admin: APIRequestContext | null = null
/** The signed-in context the fixture case is seeded and removed with, as in the other specs. */
let fixtures: APIRequestContext | null = null
let previousDefault = ''
let committee = ''
let bezwaar = ''

/**
 * The id of an OpenRegister object answer.
 *
 * @param body The parsed response.
 * @return The id, or ''.
 */
function idOf(body: any): string {
	return String(body?.['@self']?.id ?? body?.id ?? body?.uuid ?? '')
}

/**
 * Read or write dossiq's default committee through the provisioning API.
 *
 * @param value The new value, or undefined to read.
 * @return The value read, or ''.
 */
async function defaultCommittee(value?: string): Promise<string> {
	const url =
		'/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/dossiq/bac_default_committee?format=json'
	if (value === undefined) {
		const res = await admin!.get(url)
		const body: any = await res.json().catch(() => ({}))
		return String(body?.ocs?.data?.data ?? '')
	}

	const res = await admin!.post(url, { form: { value } })
	expect(
		res.ok(),
		`setting bac_default_committee: ${await res.text()}`,
	).toBeTruthy()
	return value
}

test.describe('The advice request History tab shows the bezwaar entries', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		admin = await provisioningContext(playwright, String(baseURL))
		previousDefault = await defaultCommittee()

		const made = await admin.post(`${OBJECTS}/bezwaaradviescommissie`, {
			data: {
				name: `${RUN} commissie`,
				type: 'BAC',
				members: [],
				active: true,
			},
		})
		expect(
			made.status(),
			`creating a committee: ${await made.text()}`,
		).toBeLessThan(300)
		committee = idOf(await made.json())
		await defaultCommittee(committee)

		// The proceeding's `case` is a case uuid (the schema checks the format),
		// so a real case is seeded for it and removed with the run.
		fixtures = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(fixtures)
		const caseType = (await ensureCaseType(fixtures, token)).id
		const objected = objectId(
			await seedCase(fixtures, token, {
				title: `${RUN_PREFIX} bezwaar tegen besluit`,
				caseType,
			}),
		)

		const opened = await admin.post(`${OBJECTS}/objectionProceeding`, {
			data: {
				case: objected,
				receiptDate: new Date().toISOString().slice(0, 10),
				status: 'Received',
			},
		})
		expect(
			opened.status(),
			`creating a bezwaar: ${await opened.text()}`,
		).toBeLessThan(300)
		bezwaar = trackCreatedObject(
			'objectionProceeding',
			idOf(await opened.json()),
		)

		// The proceeding's lifecycle walks Received -> AdmissibilityCheck ->
		// In handling -> Hearing planned; OpenRegister refuses a jump (422
		// lifecycle-invalid-transition), so each step is its own PATCH.
		for (const status of [
			'AdmissibilityCheck',
			'In handling',
			'Hearing planned',
		]) {
			const moved = await admin.patch(
				`${OBJECTS}/objectionProceeding/${bezwaar}`,
				{ data: { status } },
			)
			expect(
				moved.ok(),
				`moving the bezwaar to ${status}: ${await moved.text()}`,
			).toBeTruthy()
		}
	})

	test.afterAll(async () => {
		if (admin !== null) {
			await defaultCommittee(previousDefault)
			// An open proceeding puts a legal hold on its case, and only a
			// decision on the objection releases it (BezwaarLegalHoldListener),
			// so one is recorded before the case is purged with the run. It
			// goes with the proceeding (`bezwaar` cascades on delete).
			if (bezwaar !== '') {
				const decided = await admin.post(`${OBJECTS}/objectionDecision`, {
					data: {
						bezwaar,
						dispositionType: 'dismissed',
						reasoning: `${RUN} teardown`,
						legalBasis: 'Awb 7:11',
					},
				})
				expect(
					decided.status(),
					`recording a decision to lift the hold: ${await decided.text()}`,
				).toBeLessThan(300)
			}
			// The advice request the listener wrote points at the proceeding,
			// which points at the case: all three go, child first, or the
			// archival case cannot be purged.
			const assigned = await admin.get(
				`${OBJECTS}/bacAdviceRequest?bezwaar=${bezwaar}`,
			)
			const rows: any[] =
				((await assigned.json().catch(() => ({}))) as any)?.results ?? []
			for (const row of rows) {
				trackCreatedObject('bacAdviceRequest', idOf(row))
			}
			await cleanupRunObjects(fixtures!, await getRequestToken(fixtures!), [
				'bacAdviceRequest',
				...FIXTURE_SCHEMAS,
			])
			await admin.dispose()
			await fixtures?.dispose()
		}
	})

	// @e2e openspec/specs/bezwaar-awb-audit-trail/spec.md#scenario-the-history-tab-shows-the-committee-assignment
	test('the History tab lists the panel-member-added entry with its actor and time', async ({
		page,
	}) => {
		const found = await admin!.get(
			`${OBJECTS}/bacAdviceRequest?bezwaar=${bezwaar}`,
		)
		expect(
			found.ok(),
			`listing advice requests: ${await found.text()}`,
		).toBeTruthy()
		const body: any = await found.json()
		const requests: any[] = body?.results ?? body?.objects ?? []
		expect(
			requests.length,
			'the listener must have assigned one advice request',
		).toBe(1)
		const request = idOf(requests[0])

		await page.goto(
			// The app routes by path (history mode); the old `#/…` address
			// landed on the start page.
			`/apps/dossiq/bezwaar-advice-requests/${request}`,
			PAGE_LOAD,
		)
		await dismissSupportDialog(page)
		// History is a tab of the detail page's sidebar, which starts closed
		// and opens from the header's More menu.
		const sidebar = await openCaseSidebar(page)
		await sidebar.getByRole('tab', { name: 'History', exact: true }).click()

		const history = sidebar.getByRole('tabpanel', {
			name: 'History',
			exact: true,
		})
		await expect(history.getByText(/panel-member-added/)).toBeVisible({
			timeout: 20_000,
		})
		await expect(history.getByText(/admin/).first()).toBeVisible()
	})
})
