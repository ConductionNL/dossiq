/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type that lists its cards replaces the generic ones (the two
 * "A case type with the setting" scenarios of case-page, the counterpart of
 * case-page-generic-cards.spec.ts), on the simple case layout (switched for
 * the run, restored after).
 *
 * The case type is the jeugdwet package's Melding Jeugdwet, which every
 * instance installs: its `sideCards` are the health warning, Consent, Who,
 * History and the Status card (the banner stack), and its `overviewCards` is
 * the summary ("The report"). The spec reads both lists from the installed
 * case type first, so a package change that drops them fails here, in the
 * setup, and says so.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

let api: APIRequestContext
let token: string
let caseId: string
let menuBefore = ''

/**
 * Save the app's menu structure.
 *
 * @param value `simple` or `full`.
 */
async function saveMenuStructure(value: string): Promise<void> {
	const saved = await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: value },
	})
	expect(saved.status(), `POST /api/settings menu_structure=${value}`).toBe(200)
}

/**
 * The top edge of an element.
 *
 * @param locator The element.
 * @return Its y on the page.
 */
async function top(locator: Locator): Promise<number> {
	await expect(locator).toBeVisible({ timeout: 60_000 })
	const box = await locator.boundingBox()
	expect(box, 'a visible element has a box').not.toBeNull()
	return box!.y
}

/**
 * A side card's title, by its heading.
 *
 * @param page  The page.
 * @param title The title.
 * @return The heading.
 */
function sideTitle(page: Page, title: string): Locator {
	return page.getByRole('heading', { name: title, exact: true }).first()
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	const found = await api.get(
		`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?identifier=melding-jeugdwet&_limit=5`,
		{
			headers: { requesttoken: token },
		},
	)
	expect(
		found.ok(),
		`Melding Jeugdwet case type -> ${found.status()}`,
	).toBeTruthy()
	const type = ((await found.json()).results as any[]).find(
		(row) => row.isDraft !== true,
	)
	expect(
		type,
		'the jeugdwet package installs a published Melding Jeugdwet case type',
	).toBeTruthy()
	// The premise of both scenarios.
	expect(type.sideCards).toEqual([
		'side-special-data-health',
		'side-social-consent',
		'side-social-people',
		'side-social-history',
		'case-banner-stack',
	])
	expect(type.overviewCards).toEqual(['case-summary'])

	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Melding Jeugdwet kaarten`,
			caseType: objectId(type),
			assignee: 'admin',
			// The case type processes health data, and a case of it must say so.
			gdprClassification: ['health'],
		}),
	)

	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token, ['case'])
	await api.dispose()
})

test.describe('a case whose type lists its cards', () => {
	test.setTimeout(180_000)

	// The spec carries this slug twice: once for `sideCards` (the side
	// column) and once for `overviewCards` (the Overview tab). This test
	// asserts both outcomes.
	// @e2e case-page::a-case-type-with-side-cards
	// @e2e case-page::a-case-type-with-overview-cards
	test('draws the listed cards in order and no generic card', async ({ page }) => {
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		// Overview: the summary card, and none of the generic ones.
		const main = page.locator('main, #app-content, #app-content-vue').first()
		await expect(
			main.getByText('The report', { exact: true }).first(),
		).toBeVisible({ timeout: 60_000 })
		await expect(main.getByText('The request', { exact: true })).toHaveCount(0)
		await expect(main.getByText('Case details', { exact: true })).toHaveCount(0)

		// Side column: the listed cards, in the listed order.
		const warning = await top(
			page
				.getByText('Special categories of personal data:', { exact: true })
				.first(),
		)
		const consent = await top(sideTitle(page, 'Consent'))
		const who = await top(sideTitle(page, 'Who'))
		const history = await top(sideTitle(page, 'History'))
		const status = await top(sideTitle(page, 'Status'))
		expect(warning).toBeLessThan(consent)
		expect(consent).toBeLessThan(who)
		expect(who).toBeLessThan(history)
		expect(history).toBeLessThan(status)

		// And none of the default column's generic cards.
		for (const generic of [
			'Deadline',
			'Requester',
			'Handling',
			'Work instruction',
		]) {
			await expect(
				page.getByText(generic, { exact: true }),
				`no generic ${generic} card`,
			).toHaveCount(0)
		}
	})
})
