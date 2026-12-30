/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Refresh in the Dashboard's Actions menu fetches the figures again in place
 * (REQ-DASH-032): a case opened after the page loaded is counted once the
 * reader presses Refresh, without the page reloading.
 *
 * "Without reloading" is proved with a marker set on `window` before the
 * refresh: a full reload would drop it. The count is a difference, so other
 * cases on the instance do not matter.
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-032-dashboard-refresh-behavior-mvp
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = '/apps/dossiq/dashboard'

let api: APIRequestContext
let token: string
let caseTypeId = ''

/**
 * The figure the Open cases card draws.
 *
 * @param page The page.
 * @return The value element.
 */
function openCases(page: Page): Locator {
	return page.locator(
		'.grid-stack-item[aria-label="kpi-open-cases"] .cn-kpi-card__value',
	)
}

test.describe('Refresh on the Dashboard', () => {
	test.setTimeout(120_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		caseTypeId = objectId(
			await createObject(api, token, 'caseType', {
				title: `${RUN_PREFIX} Verversen`,
				identifier: `${RUN_PREFIX.toLowerCase()}-verversen`,
				description: 'Case type seeded by the Dashboard refresh e2e spec.',
				isDraft: false,
			}),
		)
		const status = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Open`,
			caseType: caseTypeId,
			order: 1,
			isFinal: false,
		})
		await updateObject(api, token, 'caseType', caseTypeId, {
			initialStatus: objectId(status),
		})
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-032b-manual-refresh
	test('a case opened after the page loaded is counted once the reader presses Refresh, in place', async ({
		page,
	}) => {
		await page.goto(DASHBOARD_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(openCases(page)).toHaveText(/^\s*\d+\s*$/, { timeout: 30_000 })
		const before = Number((await openCases(page).innerText()).trim())
		await page.evaluate(() => {
			;(window as any).__dashboardNotReloaded = true
		})

		await seedCase(api, token, {
			title: `${RUN_PREFIX} Na het laden geopend`,
			caseType: caseTypeId,
		})
		// Not counted until the reader asks.
		await expect(openCases(page)).toHaveText(new RegExp(`^\\s*${before}\\s*$`))

		const refetched = page.waitForResponse(
			(r) =>
				r.url().includes('/api/dashboard/kpis')
				&& r.request().method() === 'GET',
		)
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByRole('menuitem', { name: /Refresh/ }).click()
		expect((await refetched).status()).toBe(200)

		await expect(openCases(page)).toHaveText(
			new RegExp(`^\\s*${before + 1}\\s*$`),
			{ timeout: 30_000 },
		)
		expect(
			await page.evaluate(
				() => (window as any).__dashboardNotReloaded === true,
			),
			'the page was not reloaded',
		).toBe(true)
	})
})
