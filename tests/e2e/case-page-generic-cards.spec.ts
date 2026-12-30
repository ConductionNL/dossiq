/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The generic cards a case page draws when its case type declares neither
 * `overviewCards` nor `sideCards`, and the Access card's Share button, on the
 * simple case layout (switched for the run, restored after).
 *
 * NOT HERE: case-page "Share". On this layout the Access card's Share button
 * opens the case sidebar on Audit trail, not on Sharing (seen live, 7 Dec
 * 2026): the header action sets the sidebar's requested tab, and the
 * sidebar settles back on its default when the page republishes its tabs.
 * A test for it goes in once nextcloud-vue keeps the requested tab.
 *
 * The case type is the suite's own `ensureCaseType` one, which declares no
 * cards: a case type that lists them replaces these cards, and the domain
 * case types that do are not part of the e2e seed.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

let api: APIRequestContext
let token: string
let caseTypeId: string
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
 * The top edge of the first visible element matching a locator.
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
 * Open the seeded case.
 *
 * @param page The page.
 * @param hash The tab to open on, or ''.
 */
async function openCase(page: Page, hash = ''): Promise<void> {
	await page.goto(`${APP_URL}cases/${caseId}${hash}`, PAGE_LOAD)
	await dismissSupportDialog(page)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	caseTypeId = objectId(await ensureCaseType(api, token))
	const caseType = await showObject(api, 'caseType', caseTypeId)
	// The premise of both "without the setting" scenarios.
	expect(caseType.overviewCards ?? []).toEqual([])
	expect(caseType.sideCards ?? []).toEqual([])

	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Generieke kaarten`,
			caseType: caseTypeId,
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
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('a case whose type declares no cards', () => {
	test.setTimeout(180_000)

	// The spec carries this slug twice: once for `sideCards` (the side
	// column) and once for `overviewCards` (the Overview tab). This test
	// asserts both outcomes.
	// @e2e case-page::a-case-type-without-side-cards
	// @e2e case-page::a-case-type-without-overview-cards
	test('draws the generic Overview cards and side column', async ({ page }) => {
		await openCase(page)

		// Overview: the request and case data cards, as before.
		const main = page.locator('main, #app-content, #app-content-vue').first()
		await expect(
			main.getByText('The request', { exact: true }).first(),
		).toBeVisible({ timeout: 60_000 })
		await expect(
			main.getByText('Case details', { exact: true }).first(),
		).toBeVisible()

		// Side column: deadline, requester, handling and work instruction,
		// in that order from the top.
		const deadline = await top(
			page.getByText('Deadline', { exact: true }).first(),
		)
		const requester = await top(
			page.getByText('Requester', { exact: true }).first(),
		)
		const handling = await top(
			page.getByText('Handling', { exact: true }).first(),
		)
		const instruction = await top(
			page.getByText('Work instruction', { exact: true }).first(),
		)
		expect(deadline).toBeLessThan(requester)
		expect(requester).toBeLessThan(handling)
		expect(handling).toBeLessThan(instruction)
	})
})
