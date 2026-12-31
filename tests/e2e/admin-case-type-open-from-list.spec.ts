/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Opening a case type from the Case types list (admin-settings "Click to
 * edit case type").
 *
 * WHAT IS ASSERTED, AND WHY THIS WAY
 * ----------------------------------
 * - Click: a type seeded through the object API is clicked by its title in
 *   the list; the page that opens is that type's own page (its id in the
 *   URL, its title as the heading), and its Edit button opens the form on
 *   that type's stored title.
 *
 * Every title carries RUN_PREFIX; controls are found by role and accessible
 * name in English and Dutch.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const CASE_TYPES_URL = '/apps/dossiq/settings/case-types'

let api: APIRequestContext
let token = ''

/**
 * Open the list on All, searched for one title.
 *
 * @param page  The Playwright page.
 * @param title The title.
 * @return The row.
 */
async function listRow(page: Page, title: string): Promise<Locator> {
	await page.goto(CASE_TYPES_URL, { timeout: 60_000 })
	await dismissSupportDialog(page)
	const all = page.getByRole('button', { name: /^(All|Alles|Alle)\s+\d+/ }).first()
	if (await all.isVisible().catch(() => false)) {
		await all.click()
	}
	await page
		.getByPlaceholder(
			/^(Search in this list|Zoeken in deze lijst|Search a case type|Zoek een zaaktype)/,
		)
		.first()
		.fill(title)
	const row = page.getByTestId('cn-object-row').filter({ hasText: title })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	return row
}

test.describe('Opening a case type from the list', () => {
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

	// @e2e admin-settings::click-to-edit-case-type
	test("clicking a type in the list opens that type's page, and Edit opens its form", async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Omgevingsvergunning`
		const row = await createObject(api, token, 'caseType', {
			title,
			identifier: `${RUN_PREFIX.toLowerCase()}-open`,
			processingDeadline: 'P56D',
			isDraft: true,
		})
		const id = trackCreatedObject('caseType', objectId(row))

		const listed = await listRow(page, title)
		await listed.getByRole('link', { name: title }).click()
		await expect(page).toHaveURL(
			new RegExp(`/settings/case-types/${id}(\\?|$)`),
			{ timeout: 30_000 },
		)
		await expect(page.getByRole('heading', { level: 1 })).toHaveText(title, {
			timeout: 30_000,
		})

		await page
			.getByRole('button', { name: /^(Edit|Bewerken)$/ })
			.first()
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.locator('[data-cn-field="title"]') })
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await expect(dialog.locator('[data-cn-field="title"] input')).toHaveValue(
			title,
		)
	})
})
