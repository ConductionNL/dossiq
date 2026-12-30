/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The AWB term definitions in the admin settings (admin-settings, "The AWB
 * term definitions are one table" and "Integrations shows the newest term
 * definitions"): the Advanced tab's table draws one row per definition with
 * basis, duration, version, counting, closed day, validity and state; the
 * Integrations card draws the three newest and links to the full table.
 *
 * 🔴 ROWS ARE FOUND BY WHAT ONLY THIS RUN WROTE. The instance carries its own
 * definitions, so the table test names a case type slug of its own (the case
 * type column appears because a definition names one) and the summary test
 * dates its four definitions in 2099, so they are the newest on any instance
 * and the fourth-newest of them is the one the card must leave out.
 */

import type { APIRequestContext, Locator } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	RUN_PREFIX,
} from './helpers/fixtures.ts'
import { openAdminTab } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''

/** A case type slug only this run names. */
const SLUG = `${RUN_PREFIX.toLowerCase()}-omgevingsvergunning`

/**
 * The cells of a table row as trimmed texts.
 *
 * @param row The row.
 * @return The texts.
 */
async function cells(row: Locator): Promise<string[]> {
	return (await row.locator('td').allInnerTexts()).map((text) => text.trim())
}

test.describe('The AWB term definitions in the admin settings', () => {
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
		await cleanupRunObjects(api, token, ['deadlineDefinition'])
		await api.dispose()
	})

	// @e2e admin-settings::two-definitions
	test('two definitions are two table rows with basis, duration, version, counting, closed day, validity and state', async ({
		page,
	}) => {
		await createObject(api, token, 'deadlineDefinition', {
			caseType: SLUG,
			legalBasis: 'Awb 4:13',
			standardDurationWeeks: 8,
			countingMode: 'calendarDays',
			rollToWorkingDay: true,
			validFrom: '2026-01-01',
		})
		await createObject(api, token, 'deadlineDefinition', {
			caseType: SLUG,
			legalBasis: 'Awb 6:7',
			standardDurationDays: 42,
			countingMode: 'workingDays',
			rollToWorkingDay: false,
			validFrom: '2020-01-01',
			validUntil: '2020-12-31',
		})

		await openAdminTab(page, /^(Advanced|Geavanceerd)/)
		const section = page.locator('#section-term-definitions-all')
		await section.scrollIntoViewIfNeeded()
		const table = section.getByTestId('deadline-definitions-table')
		await expect(table).toBeVisible({ timeout: 30_000 })

		// The case type column is drawn, because these definitions name one.
		await expect(table.locator('thead th')).toHaveText([
			'Case type',
			'Basis',
			'Duration',
			'Version',
			'Counting',
			'Closed day',
			'Valid',
			'State',
			'Actions',
		])
		const ours = table
			.locator('tbody tr')
			.filter({ has: page.locator('td', { hasText: SLUG }) })
		await expect(ours).toHaveCount(2)

		const active = ours.filter({ hasText: 'Awb 4:13' })
		expect(await cells(active)).toEqual([
			SLUG,
			'Awb 4:13',
			'8 weeks',
			'v1',
			'Calendar days',
			'Moves off a closed day',
			'2026-01-01 → ∞',
			'Active',
			'New version',
		])
		const ended = ours.filter({ hasText: 'Awb 6:7' })
		expect(await cells(ended)).toEqual([
			SLUG,
			'Awb 6:7',
			'42 days',
			'v1',
			'Working days',
			'—',
			'2020-01-01 → 2020-12-31',
			'Inactive',
			'New version',
		])
		await expect(
			active.getByRole('button', { name: 'New version' }),
		).toBeVisible()
	})

	// @e2e admin-settings::more-than-three-definitions
	test('Integrations draws the three newest definitions and "All term definitions" opens the full table on Advanced', async ({
		page,
	}) => {
		for (const month of ['01', '02', '03', '04']) {
			await createObject(api, token, 'deadlineDefinition', {
				caseType: SLUG,
				legalBasis: `Awb 2099-${month}`,
				standardDurationDays: 14,
				countingMode: 'calendarDays',
				validFrom: `2099-${month}-01`,
			})
		}

		await openAdminTab(page, /^(Integrations|Integraties)/)
		const card = page.locator('#section-term-definitions')
		await card.scrollIntoViewIfNeeded()
		const rows = card
			.getByTestId('deadline-definitions-table')
			.locator('tbody tr')
		await expect(rows).toHaveCount(3, { timeout: 30_000 })
		// Latest validity first; the oldest of the four is left out.
		await expect(rows.nth(0)).toContainText('2099-04-01 → ∞')
		await expect(rows.nth(1)).toContainText('2099-03-01 → ∞')
		await expect(rows.nth(2)).toContainText('2099-02-01 → ∞')
		await expect(card).not.toContainText('Awb 2099-01')
		// The summary carries no row actions: those are on the full table.
		await expect(card.getByRole('button', { name: 'New version' })).toHaveCount(
			0,
		)

		await card.getByRole('link', { name: 'All term definitions' }).click()
		await expect(page).toHaveURL(/\/settings\/admin\/dossiq#advanced$/, {
			timeout: 30_000,
		})
		await expect(page.getByRole('tab', { selected: true })).toHaveText(
			/^(Advanced|Geavanceerd)/,
		)
		const full = page.locator('#section-term-definitions-all')
		await expect(full).toBeInViewport({ timeout: 30_000 })
		for (const month of ['01', '02', '03', '04']) {
			await expect(
				full.getByTestId('deadline-definitions-table'),
			).toContainText(`Awb 2099-${month}`)
		}
	})
})
