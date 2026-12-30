/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * No recorder, no affordance (case-management REQ-LIVE-03).
 *
 * A voice note or a screen capture attaches to a case where the platform
 * provides a recorder, and dossiq provides none of its own. On an instance
 * without one, a handler who opens the case must find nothing that offers to
 * record or capture: not on the case's live conversation card, and not among
 * the case's own actions. A button that cannot work costs a handler a click
 * and a guess.
 *
 * The platform's recorder is Nextcloud Talk's. The scenario's GIVEN is an
 * instance without it, read from the same availability endpoint the panel
 * reads; on an instance that has Talk the test is skipped with that reason.
 */

import { expect, test } from '@playwright/test'
import { openCasePanel } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

/** Anything that offers to record or capture, in either language. */
// "Record contact" logs a contact moment and is not a recorder, so a bare
// "record" is not in the pattern.
const RECORD =
	/voice ?note|audio|recording|record (a |an )?(voice|audio|video|screen)|screen ?capture|capture|spraak ?(memo|bericht|notitie)|geluidsopname|opname|opnemen|schermopname/i

let caseId = ''
let token = ''
let talk = true

test.describe('A capture without a recorder', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ request }) => {
		const res = await request.get(
			'/index.php/apps/dossiq/api/conversations/availability',
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		expect(res.status(), await res.text()).toBe(200)
		talk = (await res.json())?.available === true

		token = await getRequestToken(request)
		const caseType = await ensureCaseType(request, token)
		caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Constatering zonder recorder`,
				caseType: caseType.id,
			}),
		)
	})

	test.afterAll(async ({ request }) => {
		await cleanupRunObjects(request, token)
	})

	// @e2e case-management::no-recorder-no-affordance
	test('the case offers nothing to record or capture', async ({ page }) => {
		test.skip(
			talk,
			'Talk is installed here; this scenario is about an instance without a recorder',
		)

		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		const panel = await openCasePanel(page, 'conversations')

		// The card where a capture would be offered says why there is none.
		await expect(panel.getByText('Talk is not available')).toBeVisible(PAGE_LOAD)
		await expect(panel.getByRole('button', { name: RECORD })).toHaveCount(0)

		// Nor does the case page offer one anywhere else: not as a button and
		// not in the case's actions menu.
		await expect(page.getByRole('button', { name: RECORD })).toHaveCount(0)
		const actions = page
			.getByRole('button', { name: /^(Actions|Acties)$/ })
			.first()
		if (await actions.isVisible()) {
			await actions.click()
			const menu = page.getByRole('menu').last()
			await expect(menu).toBeVisible()
			await expect(menu.getByRole('menuitem', { name: RECORD })).toHaveCount(0)
		}
	})
})
