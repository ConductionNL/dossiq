/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type made on the Case types page with a service target and a
 * notification domain shows both on its own page (case-types REQ-CT-SVC-1,
 * "set a service target at creation").
 *
 * The New case type form asks both fields (`serviceTarget` as a duration,
 * `notificationDomain` as a select over the domains the shipped notification
 * rules declare). On the case type page the full profile (the suite's
 * baseline, ci-seed.sh) draws the service target on the Terms card and the
 * domain on the Case type card.
 *
 * Hermetic: the case type carries the run prefix and is removed afterwards.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASE_TYPES_URL = '/apps/dossiq/settings/case-types'
const TITLE = `${RUN_PREFIX} Servicenorm vergunning`

let api: APIRequestContext
let token = ''

/**
 * The stored case types with exactly this title.
 *
 * @param title The title.
 * @return The rows.
 */
async function storedWithTitle(title: string): Promise<any[]> {
	const rows = await listObjects(api, 'caseType', { _search: title, _limit: 50 })
	return rows.filter((row: any) => String(row.title) === title)
}

/**
 * Open the New case type dialog from the Case types page.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openNewCaseType(page: Page) {
	await page.goto(CASE_TYPES_URL, PAGE_LOAD)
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
	return dialog
}

test.describe('Service target and notification domain at creation', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		for (const row of await storedWithTitle(TITLE)) {
			trackCreatedObject('caseType', objectId(row))
		}
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::set-a-service-target-at-creation
	test('a case type created with service target P42D and domain Zaken shows P42D under Terms and Zaken under Case type', async ({
		page,
	}) => {
		const dialog = await openNewCaseType(page)
		const field = (key: string) => dialog.locator(`[data-cn-field="${key}"]`)

		await field('title').locator('input').fill(TITLE)
		await field('purpose').locator('textarea').fill('Beoordelen bouwplannen')
		await field('trigger')
			.locator('textarea, input')
			.first()
			.fill('Aanvraag van burger/bedrijf')
		await field('processingDeadline').locator('input[type="number"]').fill('56')
		// 42 days in the service target's own unit select.
		await field('serviceTarget').locator('input[type="number"]').fill('42')
		await expect(field('serviceTarget').locator('.vs__selected')).toHaveText(
			/^\s*(days|dagen)\s*$/,
		)
		await field('validFrom').locator('input[type="date"]').fill('2026-01-01')
		await field('responsibleUnit').locator('.vs__dropdown-toggle').click()
		await page.getByRole('option').first().click()
		// Pick another domain first, then Zaken, so the value is the one chosen here.
		const domain = field('notificationDomain')
		await domain.locator('.vs__dropdown-toggle').click()
		await page
			.getByRole('option', { name: /^\s*(Werkvoorraad|werkvoorraad)\s*$/ })
			.click()
		await domain.locator('.vs__dropdown-toggle').click()
		await page.getByRole('option', { name: /^\s*(Zaken|zaken)\s*$/ }).click()
		await expect(domain.locator('.vs__selected')).toHaveText(
			/^\s*(Zaken|zaken)\s*$/,
		)

		await page
			.getByRole('button', {
				name: /^\s*(Create as draft|Als concept aanmaken|Create|Aanmaken)\s*$/,
			})
			.last()
			.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(async () => (await storedWithTitle(TITLE)).length, {
				timeout: 30_000,
			})
			.toBe(1)
		const [stored] = await storedWithTitle(TITLE)
		expect(stored.serviceTarget).toBe('P42D')
		expect(stored.notificationDomain).toBe('zaken')

		await page.goto(`${CASE_TYPES_URL}/${objectId(stored)}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const card = (title: RegExp) =>
			page
				.locator('.cn-widget-wrapper')
				.filter({
					has: page.locator('.cn-widget-wrapper__title', {
						hasText: title,
					}),
				})
				.first()

		const terms = card(/^(Terms|Termijnen)$/)
		await expect(terms).toBeVisible({ timeout: 30_000 })
		await expect(terms).toContainText(/Service target|Servicenorm/)
		await expect(terms).toContainText('P42D')

		const core = card(/^(Case type|Zaaktype)$/)
		await expect(core).toBeVisible({ timeout: 30_000 })
		// The domain reads as its name, not the stored code.
		await expect(core).toContainText(
			/(Notification domain|Meldingsdomein)\s*Zaken/,
		)
		await expect(core).not.toContainText(
			/(Notification domain|Meldingsdomein)\s*zaken/,
		)
	})
})
