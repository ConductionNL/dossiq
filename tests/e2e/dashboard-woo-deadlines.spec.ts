/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lead time page's (Doorlooptijd) Woo statutory deadlines card (widget
 * `processing-time-case-type-deadlines`, REQ-DASH-V1-004): the at-risk list
 * narrowed to the Woo case type. A Woo case past its 28-day term is listed and
 * its row opens the case; when no Woo case is at risk the card reads "No open
 * Woo requests" instead of an error or an empty box.
 *
 * The empty state is read with the report answered empty, so the run does not
 * depend on which other Woo cases the shared instance holds at that moment.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-v1-004-woo-deadline-tracking-panel-v1
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = '/apps/dossiq/doorlooptijd'
const DAY = 86_400_000

/** The seeded Woo-verzoek case type of the example set (a 28-day term). */
const WOO_CASE_TYPE = '3c0f5a00-0000-4000-a000-00000000a001'

const TITLE = `${RUN_PREFIX} Woo-verzoek buiten de termijn`

let api: APIRequestContext
let token: string
let caseId: string

/**
 * The Woo statutory deadlines card.
 *
 * @param page The page.
 * @return The grid item.
 */
function wooCard(page: Page): Locator {
	return page.locator('.grid-stack-item').filter({
		has: page.getByText(/^(Woo statutory deadlines|Woo-wettelijke termijnen)$/),
	})
}

/**
 * Open the lead time page and wait for the Woo card to be drawn.
 *
 * @param page The page.
 * @return The card.
 */
async function openWoo(page: Page): Promise<Locator> {
	await page.goto(DASHBOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	const card = wooCard(page)
	await expect(card).toHaveCount(1, { timeout: 30_000 })
	return card
}

test.describe('the Woo statutory deadlines card on the lead time page', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(120_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		// Thirty days into a 28-day term: two days past it.
		const start = new Date(Date.now() - 30 * DAY).toISOString().slice(0, 10)
		const created = await seedCase(api, token, {
			title: TITLE,
			caseType: WOO_CASE_TYPE,
			startDate: start,
		})
		caseId = objectId(created)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(
			api,
			token,
			FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
		)
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-004d-click-navigates-to-case-detail
	test('a Woo case row opens the case', async ({ page }) => {
		const card = await openWoo(page)
		const row = card.getByRole('row').filter({ hasText: TITLE })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.click()
		await expect(page).toHaveURL(new RegExp(`/cases/${caseId}`), {
			timeout: 30_000,
		})
		await expect(page.getByText(TITLE).first()).toBeVisible({
			timeout: 30_000,
		})
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-004c-no-woo-cases
	test('with no Woo case at risk the card says so instead of showing an error', async ({
		page,
	}) => {
		await page.route('**/api/reports/processing-time**', async (route) => {
			const url = new URL(route.request().url())
			if (url.searchParams.get('caseType') !== 'woo-verzoek') {
				await route.continue()
				return
			}
			await route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					period: { preset: '12m' },
					caseType: 'woo-verzoek',
					truncated: false,
					atRisk: [],
				}),
			})
		})
		const card = await openWoo(page)
		await expect(card.getByText('No open Woo requests')).toBeVisible({
			timeout: 30_000,
		})
		await expect(card.getByRole('row').filter({ hasText: TITLE })).toHaveCount(0)
	})
})
