/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where the lead time page (`Doorlooptijd`, route `/doorlooptijd`) is reached
 * from (REQ-DASH-010): the SLA Compliance card on the Dashboard opens it, the
 * Reports page lists a "Lead time" entry that opens the same route, and the
 * navigation carries no Analytics, Lead time or Doorlooptijd entry of its own,
 * in either menu profile (the Analytics entry is retired in both).
 *
 * The administrator reads the page: the SLA Compliance card is drawn for the
 * controller, beheerder and admin roles.
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-010-doorlooptijd-navigation-link-v1
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken } from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

/** An entry the retired Analytics item could be called by, in English or Dutch. */
const RETIRED = /^(Analytics|Analyse|Lead time|Doorlooptijd)$/i

let api: APIRequestContext
let token: string
let menuBefore: 'full' | 'simple' = 'full'

/**
 * Every entry name the navigation draws, with Advanced opened when it is there.
 *
 * @param page The page.
 * @return The names, top to bottom.
 */
async function navEntries(page: Page): Promise<string[]> {
	const nav = page.locator('#app-navigation-vue, .app-navigation').first()
	await expect(nav.getByRole('link', { name: /^Dashboard$/ })).toBeVisible({
		timeout: 60_000,
	})
	const advanced = nav.getByText('Advanced', { exact: true })
	if ((await advanced.count()) > 0) {
		await advanced.first().click()
		await expect(
			nav.getByRole('link', { name: /^Personal settings$/ }),
		).toBeVisible({ timeout: 30_000 })
	}
	return (await nav.locator('a').allInnerTexts())
		.map((text) => text.trim())
		.filter(Boolean)
}

test.describe('the lead time page is reached from the SLA card and from Reports, not from the menu', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, menuBefore)
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-010a-doorlooptijd-reached-from-the-sla-compliance-card-and-the-reports-page
	test('the SLA Compliance card and the Reports page open /doorlooptijd, and neither menu profile has an entry for it', async ({
		page,
	}) => {
		menuBefore = await pinMenuStructure(api, token, 'full')

		// The SLA Compliance card opens the lead time page.
		await page.goto('/apps/dossiq/dashboard', PAGE_LOAD)
		await dismissSupportDialog(page)
		const sla = page.locator('.grid-stack-item[aria-label="kpi-sla-compliance"]')
		await expect(sla).toBeVisible({ timeout: 60_000 })
		// The dashboard header carries no separate Analytics or Lead time tab.
		await expect(page.getByRole('link', { name: RETIRED })).toHaveCount(0)
		await expect(page.getByRole('tab', { name: RETIRED })).toHaveCount(0)
		expect(
			(await navEntries(page)).filter((name) => RETIRED.test(name)),
			'full profile: no lead time entry',
		).toEqual([])

		await sla.locator('.cn-stat-widget').click()
		await expect(page).toHaveURL(/\/apps\/dossiq\/doorlooptijd\b/, {
			timeout: 30_000,
		})
		await expect(
			page
				.getByRole('heading', { name: /^(Lead time|Doorlooptijd)$/ })
				.first(),
		).toBeVisible({ timeout: 30_000 })

		// Reports lists Lead time, and it opens the same route.
		await page.goto('/apps/dossiq/reports', PAGE_LOAD)
		await dismissSupportDialog(page)
		const entry = page.getByRole('link', { name: /^(Lead time|Doorlooptijd)$/ })
		await expect(entry).toBeVisible({ timeout: 60_000 })
		await entry.click()
		await expect(page).toHaveURL(/\/apps\/dossiq\/doorlooptijd\b/, {
			timeout: 30_000,
		})
		await expect(
			page
				.getByRole('heading', { name: /^(Lead time|Doorlooptijd)$/ })
				.first(),
		).toBeVisible({ timeout: 30_000 })

		// The simple profile has no entry for it either.
		await pinMenuStructure(api, token, 'simple')
		await page.goto('/apps/dossiq/dashboard', PAGE_LOAD)
		await dismissSupportDialog(page)
		expect(
			(await navEntries(page)).filter((name) => RETIRED.test(name)),
			'simple profile: no lead time entry',
		).toEqual([])
	})
})
