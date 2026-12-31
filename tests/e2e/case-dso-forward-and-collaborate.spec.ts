/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case that came in through the DSO carries `dsoStatus`. Its case page
 * header then offers two actions: forward the case to another competent
 * authority (VTH019) and start a collaboration with one (VTH008-VTH009). Both
 * post to the case's DSO route, which checks the handler may change the case
 * and writes the outcome to the case history: who did it, when, and which
 * authority. The tests drive the header action and the dialog the way a
 * handler would, and read the outcome back on the case page itself.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let sm: StateMachine

/**
 * Open a DSO case's page and the header action with the given label.
 *
 * @param page  The page.
 * @param id    The case.
 * @param label The action's label.
 */
async function openHeaderAction(
	page: Page,
	id: string,
	label: string,
): Promise<void> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(
		page.getByRole('button', { name: 'More', exact: true }).first(),
	).toBeVisible({ timeout: 60_000 })
	const direct = page.getByRole('button', { name: label, exact: true })
	if (await direct.isVisible().catch(() => false)) {
		await direct.click()
		return
	}
	// The header folds actions past the first few into its More menu.
	await page.getByRole('button', { name: 'More', exact: true }).first().click()
	await page.getByRole('menuitem', { name: label }).click()
}

/**
 * Open the case's History tab and return the entry carrying the text, once shown.
 *
 * @param page The page.
 * @param id   The case.
 * @param text The entry's message.
 */
async function historyEntry(page: Page, id: string, text: string): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await openCaseTab(page, /^(History|Historie)\b/)
	const list = page.locator(
		'[data-testid="cn-timeline-manage"]:not(.cn-timeline-manage--composer-only)',
	)
	await expect(list).toBeVisible(PAGE_LOAD)
	const entry = list.getByRole('listitem').filter({ hasText: text })
	await expect(entry.first()).toBeVisible({ timeout: 60_000 })
	// The entry says who did it: the handler signed in for this run.
	await expect(entry.first()).toContainText('admin')
	return entry.first()
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('a DSO case is forwarded or shared from the case page', () => {
	test.setTimeout(180_000)

	// @e2e dso-omgevingsloket::forwarding-verzoek-to-another-bevoegd-gezag
	test('a handler forwards a DSO case and the case history records to whom', async ({
		page,
	}) => {
		const id = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} DSO doorsturen`,
				caseType: sm.caseTypeId,
				dsoStatus: 'submitted',
			}),
		)
		const authority = `Waterschap Rivierenland ${Date.now()}`

		await openHeaderAction(page, id, 'Forward to another competent authority')
		const dialog = page.getByTestId('dso-forward-dialog')
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		const confirm = dialog.getByTestId('dso-forward-confirm')
		// Nothing goes out without an authority and a reason.
		await expect(confirm).toBeDisabled()
		await dialog.getByLabel('Competent authority').fill(authority)
		await expect(confirm).toBeDisabled()
		await dialog
			.getByLabel('Reason')
			.fill('Lozing op oppervlaktewater, niet ons bevoegd gezag')
		await confirm.click()

		// THEN the forward went through the DSO route and the dialog says to whom.
		await expect(dialog.getByTestId('dso-forward-sent')).toContainText(
			`The case was forwarded to ${authority}.`,
			{ timeout: 30_000 },
		)
		await dialog.getByTestId('dso-forward-close').click()

		// AND the case history records who forwarded it, and to which authority.
		const entry = await historyEntry(
			page,
			id,
			`Forwarded through the DSO to ${authority}`,
		)
		await expect(entry).toContainText('Lozing op oppervlaktewater')
	})

	// @e2e dso-omgevingsloket::dso-lv-samenwerkfunctionaliteit-via-openconnector
	test('a handler starts a collaboration with another authority and the case history records it', async ({
		page,
	}) => {
		const id = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} DSO samenwerking`,
				caseType: sm.caseTypeId,
				dsoStatus: 'submitted',
				competentAuthority: 'Gemeente Vaartveld',
			}),
		)
		const authority = `Waterschap De Dommel ${Date.now()}`

		await openHeaderAction(page, id, 'Start a collaboration')
		const dialog = page.getByTestId('dso-collaborate-dialog')
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await dialog.getByLabel('Competent authority').fill(authority)
		await dialog
			.getByLabel('What the collaboration is about')
			.fill('Advies gevraagd over de watervergunning')
		await dialog.getByTestId('dso-collaborate-confirm').click()

		// THEN the request is stored and the dialog says with whom.
		await expect(dialog.getByTestId('dso-collaborate-sent')).toContainText(
			authority,
			{ timeout: 30_000 },
		)
		await dialog.getByTestId('dso-collaborate-close').click()

		// AND the case history references the samenwerkverzoek for the audit trail.
		await historyEntry(
			page,
			id,
			`Collaboration requested through the DSO from ${authority}`,
		)
	})
})
