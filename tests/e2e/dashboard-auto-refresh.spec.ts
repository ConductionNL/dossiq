/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard reads its figures again every five minutes, in place
 * (REQ-DASH-032, DASH-032d). The browser's clock is faked, so five minutes
 * pass in a moment: the KPI figures are read once on mount, again when five
 * minutes have elapsed, without a page reload (a marker left on `window`
 * survives, the scroll position stays and a figure changed on the server shows
 * up), and not at all once the reader has left the Dashboard for another page
 * of the app (the timer is cleared on unmount).
 *
 * The changed figure is made in the browser (the second KPI read is answered
 * with a known Open cases count), so no object on the instance is touched.
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-032-dashboard-refresh-behavior-mvp
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken } from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = '/apps/dossiq/dashboard'
const KPIS = '**/api/dashboard/kpis**'
const MARKED_OPEN_CASES = 4321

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

test.describe('the Dashboard reads its figures again every five minutes', () => {
	test.setTimeout(150_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		menuBefore = await pinMenuStructure(api, token, 'full')
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, menuBefore)
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-032d-auto-refresh-interval
	test('a second read after five minutes, in place, and none after the reader left', async ({ page }) => {
		await page.clock.install()

		let reads = 0
		let markNext = false
		await page.route(KPIS, async (route) => {
			if (route.request().method() !== 'GET') {
				await route.continue()
				return
			}
			reads++
			if (!markNext) {
				await route.continue()
				return
			}
			const response = await route.fetch()
			// The Open cases tile reads `openCount` (src/manifest.json, kpi-open-cases).
			const body = await response.json()
			const data = body && typeof body === 'object' && body.data && typeof body.data === 'object' ? body.data : body
			data.openCount = MARKED_OPEN_CASES
			await route.fulfill({ response, json: body })
		})

		let documents = 0
		page.on('request', (r) => {
			if (r.resourceType() === 'document') {
				documents++
			}
		})

		await page.goto(DASHBOARD_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		const openCases = widget(page, 'kpi-open-cases').locator('.cn-kpi-card__value')
		await expect(openCases).toHaveText(/^\s*\d+\s*$/, { timeout: 30_000 })
		await expect.poll(() => reads, { message: 'one KPI read on mount' }).toBe(1)
		const before = (await openCases.innerText()).trim()
		expect(before, 'the marked figure is not the real one').not.toBe(String(MARKED_OPEN_CASES))

		// Leave a trace a reload would wipe, and scroll down a little.
		await page.evaluate(() => {
			(window as unknown as { __dashboardKept?: boolean }).__dashboardKept = true
		})
		const scroller = await page.evaluateHandle(() => {
			const candidates = [document.querySelector('#app-content-vue'), document.querySelector('#app-content'), document.scrollingElement]
			return candidates.find((el) => el && el.scrollHeight > el.clientHeight) ?? document.scrollingElement
		})
		await scroller.evaluate((el) => { (el as Element).scrollTop = 120 })
		const scrolled = await scroller.evaluate((el) => (el as Element).scrollTop)

		// Four minutes: nothing is read yet.
		documents = 0
		await page.clock.fastForward('04:00')
		await page.waitForTimeout(1_000)
		expect(reads, 'no second read before five minutes').toBe(1)

		// Five minutes since the load: the figures are read again, in place.
		markNext = true
		const second = page.waitForResponse((r) => r.url().includes('/api/dashboard/kpis') && r.request().method() === 'GET', { timeout: 30_000 })
		await page.clock.fastForward('01:05')
		expect((await second).status()).toBe(200)
		await expect(openCases, 'the figure read again is drawn').toHaveText(new RegExp(`^\\s*${MARKED_OPEN_CASES}\\s*$`), { timeout: 30_000 })
		expect(reads, 'exactly one read more').toBe(2)
		expect(documents, 'no page reload').toBe(0)
		expect(await page.evaluate(() => (window as unknown as { __dashboardKept?: boolean }).__dashboardKept), 'the page was not reloaded').toBe(true)
		expect(await scroller.evaluate((el) => (el as Element).scrollTop), 'the scroll position stays').toBe(scrolled)
		await expect(page.getByRole('heading', { name: 'Dashboard', exact: true }).first()).toBeVisible()

		// The reader leaves for My work inside the app: the timer goes with the page.
		markNext = false
		await page.getByRole('navigation').getByRole('link', { name: 'My work', exact: true }).first().click()
		await expect(page).toHaveURL(/\/my-work/, { timeout: 30_000 })
		await expect(widget(page, 'kpi-open-cases')).toHaveCount(0, { timeout: 30_000 })
		const left = reads
		await page.clock.fastForward('11:00')
		await page.waitForTimeout(2_000)
		expect(reads, 'no KPI read after the Dashboard was left').toBe(left)
		expect(documents, 'still no page reload').toBe(0)
	})
})
