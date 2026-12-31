/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the case type forms refuse and accept (case-types CT-14a, CT-14b,
 * CT-14d).
 *
 * - The New case type form will not create a type without a title or a
 *   processing deadline: Create as draft stays off and the footer names what
 *   is missing, and nothing reaches the register.
 * - The processing deadline is a number and a unit, so a free-text value such
 *   as "two months" cannot be typed at all; every unit the field offers is
 *   stored as its ISO 8601 duration (P8W, P2M, P1Y) and read back as the same
 *   number and unit.
 *
 * CT-05b ("56 days" typed as the deadline is rejected) is the same refusal
 * as CT-14c: the amount field takes digits only, so the text never reaches
 * the store and no error sentence is needed or drawn.
 *
 * Wording: CT-14a/b name the errors "Title is required" / "Processing
 * deadline is required"; the form says it once, in its footer ("Fill in:
 * Title, Processing deadline, ..."). The test pins the shipped footer.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	showObject,
	trackCreatedObject,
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

/**
 * Open a case type's Edit dialog.
 *
 * @param page The Playwright page.
 * @param id   The case type id.
 * @return The dialog.
 */
async function openEdit(page: Page, id: string): Promise<Locator> {
	await page.goto(`/apps/dossiq/settings/case-types/${id}`, { timeout: 60_000 })
	await dismissSupportDialog(page)
	await page
		.getByRole('button', { name: /^\s*(Edit|Bewerken)\s*$/ })
		.first()
		.click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-cn-field="processingDeadline"]') })
	await expect(dialog).toBeVisible({ timeout: 20_000 })

	return dialog
}

test.describe('Case type form validation', () => {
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

	// @e2e case-types::ct-14a-title-is-required
	// @e2e case-types::ct-14b-processing-deadline-is-required
	test('without a title or a processing deadline the form names both and creates nothing', async ({
		page,
	}) => {
		const dialog = await openNewCaseType(page)
		const field = (key: string) => dialog.locator(`[data-cn-field="${key}"]`)
		const create = dialog.getByRole('button', {
			name: /^\s*(Create as draft|Als concept aanmaken)\s*$/,
		})
		const footer = dialog.getByText(/^(Fill in|Vul in):/)

		// Everything else the form asks for is filled.
		const purpose = `${RUN_PREFIX} Zonder titel`
		await field('purpose').locator('textarea').fill(purpose)
		await field('responsibleUnit').locator('.vs__dropdown-toggle').click()
		await page.getByRole('option').first().click()

		await expect(footer).toHaveText(
			/^(Fill in|Vul in):\s*(Title|Titel), (Processing deadline|Behandeltermijn)\s*$/,
		)
		await expect(create).toBeDisabled()

		// A title alone is not enough: the deadline is still named.
		await field('title').locator('input').fill(`${RUN_PREFIX} Alleen titel`)
		await expect(footer).toHaveText(
			/^(Fill in|Vul in):\s*(Processing deadline|Behandeltermijn)\s*$/,
		)
		await expect(create).toBeDisabled()

		// A deadline without the title is refused the same way.
		await field('processingDeadline').locator('input[type="number"]').fill('56')
		await field('title').locator('input').fill('')
		await expect(footer).toHaveText(/^(Fill in|Vul in):\s*(Title|Titel)\s*$/)
		await expect(create).toBeDisabled()
		await create.click({ force: true }).catch(() => undefined)
		await expect(dialog).toBeVisible()

		// With both, it is offered.
		await field('title').locator('input').fill(`${RUN_PREFIX} Alleen titel`)
		await expect(create).toBeEnabled()
		await dialog
			.getByRole('button', { name: /^\s*(Cancel|Annuleren)\s*$/ })
			.click()
		await expect(dialog).toBeHidden()

		const stored = (
			await listObjects(api, 'caseType', { _search: RUN_PREFIX, _limit: 50 })
		).filter((row: any) => String(row.purpose ?? '') === purpose)
		expect(stored, 'nothing was created').toHaveLength(0)
	})

	// @e2e case-types::ct-14d-valid-iso-8601-durations-accepted
	// @e2e case-types::ct-14c-processing-deadline-must-be-valid-iso-8601-duration
	// @e2e case-types::ct-05b-invalid-processing-deadline-format
	test('8 weeks, 2 months and 1 year are stored as P8W, P2M and P1Y and read back the same; free text cannot be typed', async ({
		page,
	}) => {
		const row = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Termijnen`,
			identifier: `${RUN_PREFIX.toLowerCase()}-termijnen`,
			processingDeadline: 'P56D',
			isDraft: true,
		})
		const id = trackCreatedObject('caseType', objectId(row))

		for (const [amount, unit, iso] of [
			['8', 'weeks', 'P8W'],
			['2', 'months', 'P2M'],
			['1', 'years', 'P1Y'],
		]) {
			const dialog = await openEdit(page, id)
			const field = dialog.locator('[data-cn-field="processingDeadline"]')
			const number = field.locator('input[type="number"]')

			// CT-14c: the amount is a number field, so "two months" never
			// reaches the store.
			await number.fill('')
			await number.pressSequentially('two months')
			await expect(number).toHaveValue('')

			await number.fill(amount)
			await field.locator('.vs__dropdown-toggle').click()
			await page
				.getByRole('option', { name: new RegExp(`^\\s*${unit}\\s*$`) })
				.click()
			await dialog
				.getByRole('button', { name: /^\s*(Save|Opslaan)\s*$/ })
				.click()
			await expect(dialog).toBeHidden({ timeout: 30_000 })

			await expect
				.poll(
					async () =>
						(await showObject(api, 'caseType', id)).processingDeadline,
					{ timeout: 30_000 },
				)
				.toBe(iso)

			const again = await openEdit(page, id)
			const back = again.locator('[data-cn-field="processingDeadline"]')
			await expect(back.locator('input[type="number"]')).toHaveValue(amount)
			await expect(back.locator('.vs__selected')).toHaveText(
				new RegExp(`^\\s*${unit}\\s*$`),
			)
			await again
				.getByRole('button', { name: /^\s*(Cancel|Annuleren)\s*$/ })
				.click()
		}
	})
})
