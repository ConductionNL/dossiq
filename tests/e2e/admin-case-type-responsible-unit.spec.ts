/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The responsible unit of a case type (admin-settings "Responsible unit
 * selection"): the case type form lets the admin choose which organisational
 * unit handles its cases, from a dropdown, and the choice is stored.
 *
 * WHAT IS ASSERTED, AND WHY THIS WAY
 * ----------------------------------
 * The case type form (New case type) is filled; its Responsible unit field
 * offers a list of units to choose from. The test picks the LAST option
 * offered (not the first, so a form that silently stores a default fails),
 * creates the type, and reads the stored object back: its responsibleUnit is
 * the unit chosen.
 */

import type { APIRequestContext, Locator } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''

/**
 * Stored case types with exactly this title.
 *
 * @param title The title.
 * @return The rows.
 */
async function storedWithTitle(
	title: string,
): Promise<Array<Record<string, unknown>>> {
	const rows = await listObjects(api, 'caseType', { _search: title, _limit: 50 })
	return rows.filter((row: Record<string, unknown>) => String(row.title) === title)
}

test.describe('Choosing the responsible unit of a case type', () => {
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

	// @e2e admin-settings::responsible-unit-selection
	test('the case type form offers the units in a dropdown and stores the one chosen', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Afdeling kiezen`
		await page.goto('/apps/dossiq/settings/case-types', { timeout: 60_000 })
		await dismissSupportDialog(page)
		await page
			.getByRole('button', {
				name: /^(New case type|Nieuw zaaktype|Add case type|Zaaktype toevoegen)$/i,
			})
			.first()
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.locator('[data-testid-modal="cn-form-dialog"]') })
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		const input = (key: string): Locator =>
			dialog.locator(`[data-cn-field="${key}"]`)
		await input('title').locator('input').fill(title)
		await input('purpose').locator('textarea').fill('Een afdeling kiezen')
		await input('trigger').locator('textarea, input').first().fill('Aanvraag')
		await input('processingDeadline').locator('input[type="number"]').fill('56')

		const field = input('responsibleUnit')
		await field.locator('.vs__dropdown-toggle').click()
		const options = page.getByRole('option')
		await expect(options.first()).toBeVisible({ timeout: 20_000 })
		const labels = (await options.allInnerTexts())
			.map((label) => label.trim())
			.filter((label) => label !== '')
		expect(labels.length, `units offered: ${labels.join(', ')}`).toBeGreaterThan(
			1,
		)
		const chosen = labels[labels.length - 1]
		await options.filter({ hasText: chosen }).last().click()
		await expect(field.locator('.vs__selected')).toContainText(chosen)

		await page
			.getByRole('button', {
				name: /^\s*(Create as draft|Als concept aanmaken)\s*$/,
			})
			.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(async () => (await storedWithTitle(title)).length, {
				timeout: 30_000,
			})
			.toBe(1)
		const [stored] = await storedWithTitle(title)
		trackCreatedObject('caseType', objectId(stored))
		const unit = String(stored.responsibleUnit ?? '')
		expect(unit, 'a unit is stored').not.toBe('')
		expect(unit, 'the stored unit is the one chosen').toBe(chosen)
	})
})
