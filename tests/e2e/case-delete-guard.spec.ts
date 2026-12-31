/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-90 with REQ-CM-35: a case is never deleted by anyone, through any
 * door, whatever holds it or does not. A held case is refused like every other
 * case, and the case is still there afterwards.
 *
 * WHY THIS CHANGED. This suite was written for REQ-CM-35 as it read before
 * Ruben's decision of 17 November 2026 (cases-are-archival-no-delete): a case
 * nothing holds was deleted, a held one was refused by
 * `CaseDeleteGuardListener` naming the rule. Since then the `case` schema
 * declares `x-openregister-archival`, and OpenRegister refuses every
 * user-driven delete on it with 403 `SCHEMA_ARCHIVAL_IMMUTABLE` before any
 * pre-persist hook runs. The listener still guards the destruction-list path
 * and its decision (which rules hold, named together) is pinned in
 * `tests/Unit/Listener/CaseDeleteGuardListenerTest.php`; it is no longer
 * reachable from a user's DELETE, so it is not asserted here.
 *
 * WHY THIS IS AN E2E AND NOT ONLY A UNIT TEST. The refusal is OpenRegister's,
 * driven by a schema property dossiq ships. No PHPUnit in this repo crosses
 * that seam: a schema that lost the property, or an OpenRegister that stopped
 * honouring it, passes every unit test and deletes every case. Only a real
 * DELETE through a real OpenRegister shows the store refuses it.
 *
 * WHICH DOOR. Both doors a client can knock on: OpenRegister's generic object
 * API (403 `SCHEMA_ARCHIVAL_IMMUTABLE`) and dossiq's own
 * `POST /api/case/{caseId}/delete` (403 `cases_are_archival`). Every test
 * also reads the case back, because a refusal that answered 403 and deleted
 * the row anyway would satisfy the status assertion alone.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { provisioningContext } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	createObject,
	deleteObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	tryDeleteObject,
} from './helpers/fixtures.ts'

/** The status both doors answer a case delete with. */
const REFUSED = 403

/** The code OpenRegister's object API carries for a delete on an archival schema. */
const STORE_REFUSAL = 'SCHEMA_ARCHIVAL_IMMUTABLE'

/** The code dossiq's own delete gesture carries (REQ-CM-90). */
const APP_REFUSAL = 'cases_are_archival'

/** Ids of the deadlineInstance rows this suite seeded, for teardown. */
const seededTerms: string[] = []

test.describe('A case is never deleted, held or not, and it is still there afterwards', () => {
	test.setTimeout(180_000)

	let api: APIRequestContext
	let token = ''
	let caseTypeId = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		caseTypeId = (await ensureCaseType(api, token)).id
	})

	test.afterAll(async () => {
		// The terms first: a deadlineInstance points at a case, and it is not
		// in FIXTURE_SCHEMAS, so the shared sweep does not own it.
		for (const id of seededTerms) {
			await deleteObject(api, token, 'deadlineInstance', id)
		}
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	/**
	 * Delete the case through OpenRegister's object API, expect the archival
	 * refusal, and read the case back.
	 *
	 * @param id The case id.
	 * @param why What the refusal protects, for the failure message.
	 */
	const expectStoreRefuses = async (id: string, why: string): Promise<void> => {
		const outcome = await tryDeleteObject(api, token, 'case', id)
		expect(outcome.status, `${why}: ${JSON.stringify(outcome.body)}`).toBe(
			REFUSED,
		)
		expect(
			(outcome.body as any)?.error,
			'the refusal is the archival rule speaking',
		).toBe(STORE_REFUSAL)
		const survivor = await showObject(api, 'case', id)
		expect(objectId(survivor)).toBe(id)
	}

	// @e2e case-management::an-open-term-blocks-the-delete
	//
	// The term is seeded `lopend`, which is the status TermService writes
	// when it starts a beslistermijn, so this is the shape a real running case
	// has rather than one invented for the test.
	test('a case with an open term is not deleted', async () => {
		const held = await seedCase(api, token, {
			title: `${RUN_PREFIX} held by a running term`,
			caseType: caseTypeId,
		})
		const heldId = objectId(held)

		const term = await createObject(api, token, 'deadlineInstance', {
			case: heldId,
			status: 'lopend',
			startDate: '2026-01-05T09:00:00+00:00',
			// Required by deadlineInstance (60-termijnbewaking.json): the end
			// date as first calculated, before any extension moved it.
			endDateCalculated: '2046-02-16',
			endDateCurrent: '2046-02-16',
		})
		seededTerms.push(objectId(term))

		await expectStoreRefuses(
			heldId,
			'a case with a running term must be refused by the store',
		)
	})

	// @e2e case-management::a-free-case-is-not-deleted-either
	//
	// The case the old requirement called free: closed, past its disposal date,
	// no sub-cases, no hold, no term. It leaves the register only through an
	// archival destruction list, never through a delete.
	test('a closed case past its retention, held by nothing, is not deleted either', async () => {
		const free = await seedCase(api, token, {
			title: `${RUN_PREFIX} held by nothing`,
			caseType: caseTypeId,
			endDate: '2006-01-31',
			archiveActionDate: '2016-01-31',
		})

		await expectStoreRefuses(
			objectId(free),
			'a case nothing holds is still archival',
		)
	})

	// @e2e case-management::a-handler-tries-to-delete-a-case
	// @e2e case-dashboard-view::cdv-12a-a-case-is-not-deleted
	test("dossiq's own delete gesture is refused and the case is unchanged", async () => {
		const open = await seedCase(api, token, {
			title: `${RUN_PREFIX} open, asked to delete`,
			caseType: caseTypeId,
			archiveActionDate: '2046-01-31',
		})
		const openId = objectId(open)
		const before = await showObject(api, 'case', openId)

		const response = await api.post(
			`/index.php/apps/${REGISTER}/api/case/${openId}/delete`,
			{ headers: { requesttoken: token } },
		)
		expect(response.status()).toBe(REFUSED)
		expect((await response.json()).code).toBe(APP_REFUSAL)

		const after = await showObject(api, 'case', openId)
		expect(objectId(after)).toBe(openId)
		expect(after.title).toBe(before.title)

		// And the store door refuses the same case too.
		await expectStoreRefuses(
			openId,
			'an open case is archival from its first day',
		)
	})

	// @e2e case-management::an-administrator-tries-to-delete-a-case
	//
	// The administrator is named here, not inherited from the suite's session:
	// a basic-auth context with an empty cookie jar (provisioningContext), so
	// the request is the admin's own and not a handler's session riding along.
	// "Any case" is taken literally: an open one and a closed one past its
	// retention date, which is the case an administrator would most expect to
	// be allowed to remove.
	test("an administrator's delete is refused for any case, open or closed", async ({
		playwright,
		baseURL,
	}) => {
		const admin = await provisioningContext(playwright, String(baseURL))
		try {
			const whoami = await admin.get('/ocs/v2.php/cloud/user?format=json')
			expect(whoami.status()).toBe(200)
			const uid = (await whoami.json())?.ocs?.data?.id
			const groups = await admin.get(
				`/ocs/v2.php/cloud/users/${uid}/groups?format=json`,
			)
			expect(
				(await groups.json())?.ocs?.data?.groups,
				'the caller is an administrator',
			).toContain('admin')

			const open = await seedCase(api, token, {
				title: `${RUN_PREFIX} open, the admin asks to delete`,
				caseType: caseTypeId,
				archiveActionDate: '2046-01-31',
			})
			const closed = await seedCase(api, token, {
				title: `${RUN_PREFIX} closed, the admin asks to delete`,
				caseType: caseTypeId,
				endDate: '2006-01-31',
				archiveActionDate: '2016-01-31',
			})

			for (const id of [objectId(open), objectId(closed)]) {
				const before = await showObject(api, 'case', id)
				const response = await admin.post(
					`/index.php/apps/${REGISTER}/api/case/${id}/delete`,
				)
				expect(response.status(), `admin delete of ${id}`).toBe(REFUSED)
				expect((await response.json()).code).toBe(APP_REFUSAL)

				const after = await showObject(api, 'case', id)
				expect(objectId(after)).toBe(id)
				expect(after.title).toBe(before.title)
			}
		} finally {
			await admin.dispose()
		}
	})
})
