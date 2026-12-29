/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard reads its figures when it mounts and shows placeholders until
 * they arrive (REQ-DASH-032, DASH-032a). The KPI call is held back in the
 * browser, so the in-between state is long enough to look at: every KPI tile
 * draws a loading bone and no number, not even the figure an earlier visit in
 * the same browser drew, and one KPI request is made per load. Releasing the
 * call fills every tile with a number.
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-032-dashboard-refresh-behavior-mvp
 */

import type { APIRequestContext, Locator, Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken } from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = '/apps/dossiq/dashboard'
const KPIS = '**/api/dashboard/kpis**'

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

test.describe('the Dashboard reads its figures on mount', () => {
	test.setTimeout(120_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		menuBefore = await pinMenuStructure(api, token, 'full')
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, menuBefore)
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-032a-dashboard-loads-data-on-mount
	test('placeholders until the one KPI read answers, never the figures of an earlier visit', async ({
		page,
	}) => {
		// An earlier visit in this browser draws its figures.
		await page.goto(DASHBOARD_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(
			widget(page, 'kpi-open-cases').locator('.cn-kpi-card__value'),
		).toHaveText(/^\s*\d+\s*$/, { timeout: 30_000 })

		// The next visit: hold the KPI read back until the placeholders were seen.
		const held: Route[] = []
		let requests = 0
		await page.route(KPIS, (route) => {
			if (route.request().method() === 'GET') {
				requests++
			}
			held.push(route)
		})
		await page.goto(DASHBOARD_URL, PAGE_LOAD)
		await expect.poll(() => held.length, { timeout: 30_000 }).toBeGreaterThan(0)

		for (const id of KPI_TILES) {
			const tile = widget(page, id)
			await expect(
				tile.getByTestId('cn-stat-widget-loading'),
				`${id} shows a placeholder`,
			).toBeVisible()
			await expect(
				tile.locator('.cn-stat-widget__bone').first(),
				`${id} draws a loading bone`,
			).toBeAttached()
			await expect(
				tile.locator('.cn-kpi-card__value-row'),
				`${id} draws no figure yet`,
			).not.toContainText(/\d/)
		}

		// Released, the one read fills every tile.
		const answered = page.waitForResponse(
			(r) =>
				r.url().includes('/api/dashboard/kpis')
				&& r.request().method() === 'GET',
		)
		for (const route of held.splice(0)) {
			await route.continue()
		}
		await page.unroute(KPIS)
		expect((await answered).status()).toBe(200)
		for (const id of KPI_TILES) {
			await expect(
				widget(page, id).getByTestId('cn-stat-widget-loading'),
				`${id} placeholder gone`,
			).toHaveCount(0, { timeout: 30_000 })
			// SLA compliance has no figure without a closed case, and says so.
			const drawn = id === 'kpi-sla-compliance' ? /\d|No data/ : /\d/
			await expect(
				widget(page, id).locator('.cn-kpi-card__value-row'),
				`${id} draws its figure`,
			).toContainText(drawn)
		}
		expect(requests, 'one KPI read per load').toBe(1)
	})
})
