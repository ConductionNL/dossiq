/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-01 (CM-01b, CM-01c): the New case dialog refuses a case without a
 * case type or without a title. Create stays disabled and the dialog footer
 * names the missing field ("Fill in: Case type, Title"), which is
 * the board's form of "Case type is required" and "Title is required". Once
 * the field is filled, Create enables, so it is that field that held it back.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	RUN_PREFIX,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let caseTypeTitle = ''

/**
 * Open the New case dialog from the page header and return its root.
 *
 * @param page The page.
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
 * Choose this run's case type in the dialog's picker.
 *
 * @param page   The page.
 * @param dialog The dialog root.
 */
async function chooseCaseType(page: Page, dialog: Locator): Promise<void> {
	const combo = dialog.getByRole('combobox', { name: /Case type/ })
	await combo.click()
	const option = page.getByRole('option').filter({ hasText: caseTypeTitle })
	if (!(await option.isVisible().catch(() => false))) {
		await combo.pressSequentially(RUN_PREFIX, { delay: 30 })
	}
	await expect(option).toBeVisible({ timeout: 20_000 })
	await option.click()
}

/**
 * The dialog's Title input.
 *
 * @param dialog The dialog root.
 */
function titleInput(dialog: Locator): Locator {
	return dialog.getByRole('textbox', { name: /^\s*Title\b/ }).first()
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	caseTypeTitle = (await seedStateMachine(api, token)).caseTypeTitle
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-01: the New case dialog refuses a case without its required fields', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-01b-case-type-is-required-at-creation
	// @e2e case-management::cm-20b-case-type-is-required
	test('without a case type Create stays disabled and the dialog asks for one', async ({
		page,
	}) => {
		const dialog = await openDialog(page)
		const create = dialog.getByRole('button', { name: /^\s*Create case\s*$/ })
		await titleInput(dialog).fill(`${RUN_PREFIX} Zaak zonder zaaktype`)
		await expect(create).toBeDisabled()
		await expect(dialog).toContainText(/Fill in:[^\n]*Case type/)

		await chooseCaseType(page, dialog)
		await expect(dialog).not.toContainText(/Fill in:[^\n]*Case type/)
		await expect(create).toBeEnabled()
	})

	// @e2e case-management::cm-01c-title-is-required-at-creation
	// @e2e case-management::cm-20a-title-is-required
	test('with a case type but no title Create stays disabled and the dialog asks for the title', async ({
		page,
	}) => {
		const dialog = await openDialog(page)
		const create = dialog.getByRole('button', { name: /^\s*Create case\s*$/ })
		await chooseCaseType(page, dialog)
		await titleInput(dialog).fill('')
		await expect(create).toBeDisabled()
		await expect(dialog).toContainText(/Fill in:[^\n]*Title/)

		await titleInput(dialog).fill(`${RUN_PREFIX} Klacht over de afvalinzameling`)
		await expect(dialog).not.toContainText(/Fill in:[^\n]*Title/)
		await expect(create).toBeEnabled()
	})
})
