/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-01 / CM-01g: the case type marked as the default is pre-selected in
 * the New case dialog, and the handler may still pick another.
 *
 * Marking a case type the default unmarks every other one (CaseTypeDefaultKeeper),
 * so the suite notes which case type held the mark before and gives it back in
 * afterAll: the instance keeps the default it had.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedStateMachine,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let defaultTitle = ''
let otherTitle = ''
let previousDefaults: string[] = []

/**
 * Open the New case dialog from the dashboard.
 *
 * @param page The page under test.
 * @return The dialog.
 */
async function openDialog(page: Page): Promise<Locator> {
	await page.goto('/apps/dossiq/', PAGE_LOAD)
	await dismissSupportDialog(page)
	await page.getByTestId('cn-action-new-case').click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-testid-modal="cn-form-dialog"]') })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	return dialog
}

/**
 * The value the dialog's Case type select shows.
 *
 * @param dialog The New case dialog.
 * @return The selected value.
 */
function caseTypeValue(dialog: Locator): Locator {
	return dialog.locator('.vs__selected').first()
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(240_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	const marked = await api.get(
		`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?isDefault=true&_limit=50`,
		{ headers: { 'OCS-APIRequest': 'true' } },
	)
	previousDefaults = ((await marked.json()).results ?? [])
		.filter((row: Record<string, unknown>) => row.isDefault === true)
		.map((row: Record<string, unknown>) => objectId(row))

	const chosen = await seedStateMachine(api, token)
	defaultTitle = chosen.caseTypeTitle
	otherTitle = (await seedStateMachine(api, token)).caseTypeTitle
	await updateObject(api, token, 'caseType', chosen.caseTypeId, {
		isDefault: true,
	})
})

test.afterAll(async () => {
	// Give the mark back first: marking it unmarks this run's case type, and
	// that save must land before the run's objects are removed.
	for (const id of previousDefaults) {
		await updateObject(api, token, 'caseType', id, { isDefault: true })
	}
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-01: the New case dialog starts from the default case type', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-01g-default-case-type-pre-selected
	test('the default case type is pre-selected, and another can still be chosen', async ({
		page,
	}) => {
		const dialog = await openDialog(page)
		await expect(caseTypeValue(dialog)).toHaveText(defaultTitle, {
			timeout: 20_000,
		})
		// The footer no longer asks for a case type, only for the title.
		await expect(dialog.getByText(/^Fill in:/)).not.toContainText('Case type')

		// The handler MAY change it.
		const combo = dialog.getByRole('combobox', { name: /Case type/ })
		await combo.click()
		await combo.pressSequentially(RUN_PREFIX, { delay: 30 })
		const option = page.getByRole('option').filter({ hasText: otherTitle })
		await expect(option).toBeVisible({ timeout: 20_000 })
		await option.click()
		await expect(caseTypeValue(dialog)).toHaveText(otherTitle)
	})
})
