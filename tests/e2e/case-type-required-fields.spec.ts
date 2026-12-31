/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The New case type form names every field it still needs (admin-settings,
 * "Validation on required fields").
 *
 * Opened empty, the footer lists all four required fields (Title, Processing
 * deadline, Purpose, Responsible unit) and Create as draft stays off. Each
 * field that is filled leaves the list, and only when the list is empty is
 * Create as draft offered. Cancelling creates nothing.
 *
 * Wording: the form says it once in the footer ("Fill in: ...") rather than
 * one "X is required" line per field. The test pins the shipped footer.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	listObjects,
	RUN_PREFIX,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const CASE_TYPES_URL = '/apps/dossiq/settings/case-types'

let api: APIRequestContext
let token = ''

/**
 * Open the New case type form.
 *
 * @param page The Playwright page.
 * @return The dialog.
 */
async function openNewCaseType(page: Page): Promise<Locator> {
	await page.goto(CASE_TYPES_URL, { timeout: 60_000 })
	await dismissSupportDialog(page)
	await page
		.getByRole('button', {
			name: /^(New case type|Nieuw zaaktype|Add case type|Zaaktype toevoegen)$/i,
		})
		.first()
		.click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-cn-field="processingDeadline"]') })
	await expect(dialog).toBeVisible({ timeout: 20_000 })

	return dialog
}

test.describe('Case type required fields', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e admin-settings::validation-on-required-fields
	test('an empty form names all four required fields and each filled one leaves the list', async ({
		page,
	}) => {
		const dialog = await openNewCaseType(page)
		const field = (key: string) => dialog.locator(`[data-cn-field="${key}"]`)
		const create = dialog.getByRole('button', {
			name: /^\s*(Create as draft|Als concept aanmaken)\s*$/,
		})
		const footer = dialog.getByText(/^(Fill in|Vul in):/)
		const names = (...labels: string[]) =>
			new RegExp(`^(Fill in|Vul in):\\s*${labels.join(', ')}\\s*$`)

		await expect(footer).toHaveText(
			names(
				'(Title|Titel)',
				'(Processing deadline|Behandeltermijn)',
				'(Purpose|Doel)',
				'(Responsible unit|Verantwoordelijke afdeling)',
			),
		)
		await expect(create).toBeDisabled()

		const purpose = `${RUN_PREFIX} Vereiste velden`
		await field('purpose').locator('textarea').fill(purpose)
		await expect(footer).toHaveText(
			names(
				'(Title|Titel)',
				'(Processing deadline|Behandeltermijn)',
				'(Responsible unit|Verantwoordelijke afdeling)',
			),
		)
		await expect(create).toBeDisabled()

		await field('title').locator('input').fill(`${RUN_PREFIX} Vereiste velden`)
		await field('processingDeadline').locator('input[type="number"]').fill('56')
		await expect(footer).toHaveText(
			names('(Responsible unit|Verantwoordelijke afdeling)'),
		)
		await expect(create).toBeDisabled()

		await field('responsibleUnit').locator('.vs__dropdown-toggle').click()
		await page.getByRole('option').first().click()
		await expect(footer).toBeHidden()
		await expect(create).toBeEnabled()

		await dialog
			.getByRole('button', { name: /^\s*(Cancel|Annuleren)\s*$/ })
			.click()
		await expect(dialog).toBeHidden()

		const stored = (
			await listObjects(api, 'caseType', { _search: RUN_PREFIX, _limit: 50 })
		).filter((row: any) => String(row.purpose ?? '') === purpose)
		expect(stored, 'cancelling created nothing').toHaveLength(0)
	})
})
