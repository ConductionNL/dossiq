/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard when its data API is unavailable (REQ-DASH-032, DASH-032c).
 * The page draws no error banner and no retry button of its own: each of the
 * five KPI tiles shows a dash with the failure as its title, never a 0 or a
 * partial figure, and Actions > Refresh, the page's one retry, reads the
 * figures again once the API answers.
 *
 * The failure is made in the browser (the dashboard calls are answered 503 by
 * a route), so the instance itself is never broken for other specs.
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
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = '/index.php/apps/dossiq/dashboard'
// Every dashboard data call, but not the visibility check that decides which tiles exist.
function KPIS(url: URL): boolean {
	return (
		url.pathname.includes('/api/dashboard/')
		&& !url.pathname.includes('/widget-visibility')
	)
}
const FAILURE = 'Dashboard data is unavailable'

const KPI_TILES = [
	'kpi-open-cases',
	'kpi-overdue',
	'kpi-completed',
	'kpi-my-tasks',
	'kpi-sla-compliance',
]

let api: APIRequestContext
let token: string
let menuBefore: 'full' | 'simple' = 'full'

/**
 * One dashboard grid item by its widget id.
 *
 * @param page The page.
 * @param id   The widget id.
 * @return The grid item.
 */
function widget(page: Page, id: string): Locator {
	return page.locator(`.grid-stack-item[aria-label="${id}"]`)
}

test.describe('the Dashboard when its data API is unavailable', () => {
	test.setTimeout(150_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		menuBefore = await pinMenuStructure(api, token, 'full')

		const caseTypeId = objectId(
			await createObject(api, token, 'caseType', {
				title: `${RUN_PREFIX} Data niet beschikbaar`,
				identifier: `${RUN_PREFIX.toLowerCase()}-data-niet-beschikbaar`,
				description:
					'Case type seeded by the Dashboard unavailable-API e2e spec.',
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
		// One open case, so the two charts have a bar to keep.
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Zaak voor de grafieken`,
			caseType: caseTypeId,
		})
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, menuBefore)
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-032c-api-error-during-dashboard-load
	test('every KPI tile shows a dash with the failure instead of a figure, and Refresh brings the figures back', async ({
		page,
	}) => {
		await page.route(KPIS, (route) =>
			route.fulfill({
				status: 503,
				contentType: 'application/json',
				body: JSON.stringify({ message: FAILURE }),
			}),
		)
		const failed = page.waitForResponse(
			(r) => r.url().includes('/api/dashboard/kpis') && r.status() === 503,
		)
		await page.goto(DASHBOARD_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await failed

		// Each tile that could not be read shows a dash, with the failure as its title.
		for (const id of KPI_TILES) {
			const tile = widget(page, id)
			const failure = tile.locator('.cn-stat-widget__error')
			await expect(failure, `${id} shows a dash`).toHaveText(/^\s*[—–-]\s*$/, {
				timeout: 30_000,
			})
			await expect(failure, `${id} names the failure`).toHaveAttribute(
				'title',
				FAILURE,
			)
			await expect(
				tile.locator('.cn-kpi-card__value'),
				`${id} draws no figure`,
			).toHaveCount(0)
			await expect(tile, `${id} is not a 0`).not.toContainText(/\b0\b/)
		}

		// Refresh in the Actions menu is the retry: it reads every section again.
		await page.unroute(KPIS)
		const refetched = page.waitForResponse(
			(r) =>
				r.url().includes('/api/dashboard/kpis')
				&& r.request().method() === 'GET',
		)
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByRole('menuitem', { name: /Refresh/ }).click()
		expect((await refetched).status()).toBe(200)

		await expect(
			widget(page, 'kpi-open-cases').locator('.cn-kpi-card__value'),
		).toHaveText(/^\s*[1-9]\d*\s*$/, { timeout: 30_000 })
		for (const id of KPI_TILES) {
			await expect(
				widget(page, id).locator('.cn-stat-widget__error'),
				`${id} no longer shows the failure`,
			).toHaveCount(0)
		}
	})
})
