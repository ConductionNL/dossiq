/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Handing a case to another team FROM THE CASE PAGE: the header action
 * "Hand to another team" opens the assign dialog, the handler picks the new
 * team, writes why, and presses Hand it over. handing-a-case-over.spec.ts
 * proves the endpoint's state machine over the API; this file proves the
 * same act through the screen a handler uses, and reads the outcome back off
 * that screen (the Parties tab's Seats section).
 *
 * The receiving team is a Nextcloud group this run creates through the OCS
 * provisioning API (an administrator's run may), so the picker has a named
 * team to find instead of `admin`. The group is removed again afterwards.
 *
 * "The applicant is not told" for an internal move has nothing to show on a
 * screen: there is no message. It is read off the answer the dialog's own
 * request got, which carries the handover's announcement verdict.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`

/** A group id this run owns; group ids allow letters, digits and dashes. */
const TEAM = `${RUN_PREFIX}-toezicht`.replace(/[^a-zA-Z0-9-]/g, '-')
const SENDING_TEAM = 'vergunningen'
const REASON = 'Dit is toezicht, geen vergunning'

let api: APIRequestContext
let token: string
let caseId = ''

/**
 * The Seats section on the Parties tab, wherever the profile draws that tab
 * (on the full profile it is folded into the strip's More tabs menu).
 *
 * @param page The page, on the case.
 * @return The section holding the seats.
 */
async function seatsSection(page: Page) {
	await openCaseTab(page, /^(People|Parties|Betrokkenen)\b/)
	const section = page.getByTestId('cn-section-case-seats')
	await expect(section).toBeVisible({ timeout: 60_000 })
	return section
}

test.describe('handing a case over from the case page', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const created = await api.post('/ocs/v2.php/cloud/groups?format=json', {
			headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
			form: { groupid: TEAM },
		})
		expect(
			created.ok(),
			`create group ${TEAM} -> ${created.status()}`,
		).toBeTruthy()

		const caseTypeId = (await ensureCaseType(api, token)).id
		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} handover from the page`,
			caseType: caseTypeId,
			assignedGroup: SENDING_TEAM,
		})
		caseId = objectId(seeded)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['case', 'caseTransfer'])
		await api.delete(
			`/ocs/v2.php/cloud/groups/${encodeURIComponent(TEAM)}?format=json`,
			{
				headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
			},
		)
		await api.dispose()
	})

	// @e2e case-management::vergunningen-hands-a-case-to-toezicht
	// @e2e case-management::an-internal-move-is-not-announced
	test('the handler hands the case to another team in the dialog, and only the team changes', async ({
		page,
	}) => {
		const before = await showObject(api, 'case', caseId)
		expect(before.assignedGroup).toBe(SENDING_TEAM)

		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await clickHeaderAction(page, 'cn-action-case-hand-over')

		const dialog = page.getByTestId('cn-assign-dialog')
		await expect(dialog).toBeVisible(PAGE_LOAD)
		await expect(dialog).toContainText('Hand this case to another team')
		// Nothing picked, nothing written: the act needs a team.
		await expect(dialog.getByTestId('cn-assign-dialog-confirm')).toBeDisabled()

		const picker = dialog.getByTestId('cn-assign-dialog-assignee')
		await picker.locator('input').fill(TEAM)
		const option = page.getByRole('option', { name: new RegExp(TEAM) }).first()
		await expect(option).toBeVisible(PAGE_LOAD)
		await option.click()

		await dialog.getByRole('textbox', { name: 'Why it is moving' }).fill(REASON)
		// An internal move: the doorzending switch stays off.
		await expect(
			dialog.getByRole('checkbox', { name: /doorzending/ }),
		).not.toBeChecked()

		const answered = page.waitForResponse(
			(res) =>
				res.url().includes(`/api/case/${caseId}/handover`)
				&& res.request().method() === 'POST',
		)
		await dialog.getByTestId('cn-assign-dialog-confirm').click()
		const response = await answered
		expect(response.ok(), `handover -> ${response.status()}`).toBeTruthy()
		const transfer = await response.json()
		// The dialog wrote the transfer record; teardown removes it with the case.
		trackCreatedObject('caseTransfer', objectId(transfer))
		expect(transfer.doorzending).toBe(false)
		// Nobody outside is told about a move inside the organisation.
		expect(transfer.announcement.reason).toBe('internal-move')

		// THEN, on the screen: the Seats section names the new team and says the
		// case waits to be picked up.
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const card = await seatsSection(page)
		await expect(card).toContainText(TEAM)
		await expect(card).toContainText(/Waiting to be picked up\s*Yes/)

		// AND its number, its history and its term are unchanged.
		const after = await showObject(api, 'case', caseId)
		expect(after.assignedGroup).toBe(TEAM)
		expect(after.identifier).toBe(before.identifier)
		expect(after.deadline ?? null).toEqual(before.deadline ?? null)
		expect(after.startDate ?? null).toEqual(before.startDate ?? null)
	})
})
