/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case's Custody tab, as a holder reads and answers it (REQ-CUS-01,
 * REQ-CUS-02).
 *
 * `custody-and-handover-of-a-case.spec.ts` pins the chain over the API. This
 * file drives the page: the handover goes through the case's Hand over
 * dialog, and a colleague's request is answered with the tab's own buttons,
 * so what is asserted is what a handler sees and does.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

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

/** The case page. */
const APP_URL = `/apps/${REGISTER}/`

/** Two groups this run owns; group ids allow letters, digits and dashes. */
const SENDING = `${RUN_PREFIX}-vergunningen`.replace(/[^a-zA-Z0-9-]/g, '-')
const RECEIVING = `${RUN_PREFIX}-toezicht`.replace(/[^a-zA-Z0-9-]/g, '-')

let api: APIRequestContext
let token = ''
let caseTypeId = ''

/**
 * A dossiq case API route.
 *
 * @param caseId The case.
 * @param verb The route after the case id.
 * @return The path.
 */
function caseApi(caseId: string, verb: string): string {
	return `/index.php/apps/${REGISTER}/api/case/${caseId}/${verb}`
}

/**
 * Seed a case the sending team holds.
 *
 * @param title What it is called, after the run prefix.
 * @return The case id.
 */
async function heldCase(title: string): Promise<string> {
	return objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} ${title}`,
			caseType: caseTypeId,
			assignedGroup: SENDING,
		}),
	)
}

/**
 * A colleague asks the holder for the case, with a reason.
 *
 * @param caseId The case.
 * @param reason Why they ask.
 * @return The request id.
 */
async function askFor(caseId: string, reason: string): Promise<string> {
	const asked = await api.post(caseApi(caseId, 'takeover'), {
		headers: { requesttoken: token },
		data: { reason },
	})
	expect(
		asked.ok(),
		`takeover -> ${asked.status()} ${await asked.text()}`,
	).toBeTruthy()
	return objectId(await asked.json())
}

/**
 * Open the case on its Custody tab.
 *
 * @param page The page.
 * @param caseId The case.
 * @return The custody pane.
 */
async function openCustody(page: Page, caseId: string): Promise<Locator> {
	await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await openCaseTab(page, /^(Custody|Bewaring|Beheer|Archiving|Archivering)\b/)
	const pane = page.getByTestId('case-custody')
	await expect(pane).toBeVisible({ timeout: 60_000 })
	return pane
}

test.describe('the Custody tab', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		for (const group of [SENDING, RECEIVING]) {
			const created = await api.post('/ocs/v2.php/cloud/groups?format=json', {
				headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
				form: { groupid: group },
			})
			expect(
				created.ok(),
				`create group ${group} -> ${created.status()}`,
			).toBeTruthy()
		}
		caseTypeId = (await ensureCaseType(api, token)).id
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['case', 'caseTransfer'])
		for (const group of [SENDING, RECEIVING]) {
			await api.delete(
				`/ocs/v2.php/cloud/groups/${encodeURIComponent(group)}?format=json`,
				{
					headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
				},
			)
		}
		await api.dispose()
	})

	// @e2e case-management::a-transfer-closes-one-holding-and-opens-the-next
	test("a handover closes the sending team's holding and opens the next one with its reason", async ({
		page,
	}) => {
		const caseId = await heldCase('custody chain')
		const reason = 'Dit is handhaving, geen vergunning'

		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await clickHeaderAction(page, 'cn-action-case-hand-over')
		const dialog = page.getByTestId('cn-assign-dialog')
		await expect(dialog).toBeVisible(PAGE_LOAD)
		await dialog
			.getByTestId('cn-assign-dialog-assignee')
			.locator('input')
			.fill(RECEIVING)
		const option = page
			.getByRole('option', { name: new RegExp(RECEIVING) })
			.first()
		await expect(option).toBeVisible(PAGE_LOAD)
		await option.click()
		await dialog.getByRole('textbox', { name: 'Why it is moving' }).fill(reason)
		const answered = page.waitForResponse(
			(res) =>
				res.url().includes(`/api/case/${caseId}/handover`)
				&& res.request().method() === 'POST',
		)
		await dialog.getByTestId('cn-assign-dialog-confirm').click()
		const response = await answered
		expect(response.ok(), `handover -> ${response.status()}`).toBeTruthy()
		trackCreatedObject('caseTransfer', objectId(await response.json()))

		const pane = await openCustody(page, caseId)
		const holdings = pane.getByTestId('case-custody-holding')
		await expect(holdings).toHaveCount(2, { timeout: 30_000 })

		// The sending team's holding is closed: handed over, with a period
		// that ends.
		await expect(holdings.nth(0)).toContainText(SENDING)
		await expect(holdings.nth(0)).toContainText(/Handed over|Overgedragen/)
		await expect(holdings.nth(0)).toContainText(/From .+ to .+|Van .+ tot .+/)
		await expect(holdings.nth(0)).not.toHaveClass(/case-custody__holding--open/)

		// The receiving team's holding is the open one and carries the reason.
		await expect(holdings.nth(1)).toContainText(RECEIVING)
		await expect(holdings.nth(1)).toContainText(/Holder now|Houder nu/)
		await expect(holdings.nth(1)).toContainText(reason)
		await expect(holdings.nth(1)).toHaveClass(/case-custody__holding--open/)

		// The one moment: the first holding ends where the second begins, and
		// the new holding names who moved it.
		const chain = await (
			await api.get(caseApi(caseId, 'custody'), {
				headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
			})
		).json()
		expect(chain.holdings[0].until).toBe(chain.holdings[1].from)
		expect(chain.holdings[1].movedBy).toBe('admin')
	})

	// @e2e case-management::the-holder-refuses-with-a-reason
	test('the holder keeps the case and says why, and the refusal reads on the case', async ({
		page,
	}) => {
		const caseId = await heldCase('custody refused')
		await askFor(caseId, 'Dit dossier hoort bij mijn wijk')
		const why = 'Ik ben er al mee bezig, de hoorzitting is volgende week'

		const pane = await openCustody(page, caseId)
		const request = pane.getByTestId('case-custody-request')
		await expect(request).toHaveCount(1, { timeout: 30_000 })
		await expect(request).toContainText('Dit dossier hoort bij mijn wijk')

		await request.getByTestId('case-custody-keep').click()
		const keep = request.getByTestId('case-custody-refuse')
		// No reason, no answer.
		await expect(keep).toBeDisabled()
		await request
			.getByRole('textbox', {
				name: /Why you are keeping it|Waarom je hem houdt/,
			})
			.fill(why)
		await expect(keep).toBeEnabled()
		await keep.click()

		await expect(request).toHaveAttribute('data-status', 'refused', {
			timeout: 30_000,
		})
		await expect(request).toContainText(why)
		await expect(request.getByTestId('case-custody-accept')).toHaveCount(0)

		// Still the holder's: nothing moved, so no second holding.
		await openCustody(page, caseId)
		await expect(page.getByTestId('case-custody-request')).toContainText(why, {
			timeout: 30_000,
		})
		await expect(page.getByTestId('case-custody-holding')).toHaveCount(1)
		expect((await showObject(api, 'case', caseId)).assignedGroup).toBe(SENDING)
	})

	// @e2e case-management::accepting-moves-the-case-and-writes-the-next-holding
	test('the holder hands the case over, and a new holding opens naming the asker', async ({
		page,
	}) => {
		const caseId = await heldCase('custody accepted')
		await askFor(caseId, 'Mijn wijk')

		const pane = await openCustody(page, caseId)
		const request = pane.getByTestId('case-custody-request')
		await expect(request).toHaveCount(1, { timeout: 30_000 })
		await request.getByTestId('case-custody-accept').click()

		await expect(request).toHaveAttribute('data-status', 'accepted', {
			timeout: 30_000,
		})
		const holdings = pane.getByTestId('case-custody-holding')
		await expect(holdings).toHaveCount(2, { timeout: 30_000 })
		await expect(holdings.nth(1)).toContainText(/Holder now|Houder nu/)
		// The asker is the account this suite runs as.
		await expect(holdings.nth(1)).toContainText(/\badmin\b/)
		await expect(holdings.nth(1)).toContainText('Mijn wijk')
		await expect(holdings.nth(0)).toContainText(/Handed over|Overgedragen/)

		const moved = await showObject(api, 'case', caseId)
		expect(moved.assignee).toBe('admin')
	})
})
