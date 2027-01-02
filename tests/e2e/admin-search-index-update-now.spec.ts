/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Update now on the Integrations tab's search index card (admin-settings
 * "Update now"): dossiq asks OpenRegister to queue a maintenance run as a
 * background job and says so, or shows OpenRegister's refusal.
 *
 * WHAT IS ASSERTED, AND WHY THIS WAY
 * ----------------------------------
 * - Queued: the press goes to the real instance. The POST it sends is read
 *   off the wire, and the message on screen must be the one that matches
 *   what OpenRegister answered (queued, or already waiting), so a page that
 *   says "updated" without asking, or ignores the answer, fails.
 * - Refused: the same POST is answered 500 with a message by a route, and
 *   the page must show that refusal and no success message.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PAGE_LOAD } from './helpers/nav.ts'

const SETTINGS = '/index.php/settings/admin/dossiq'
const QUEUED = 'The search index is updated in the background.'
const WAITING = 'An update of the search index is already waiting to run.'

/**
 * Open the Integrations tab with its search index run card in view.
 *
 * @param page The Playwright page.
 */
async function openRunCard(page: Page): Promise<void> {
	await page.goto(`${SETTINGS}#integrations`, PAGE_LOAD)
	const section = page.locator('#section-search-index-run')
	await expect(section).toBeAttached({ timeout: 30_000 })
	await section.scrollIntoViewIfNeeded()
	await expect(section.locator('.search-index-facts')).toBeVisible({
		timeout: 30_000,
	})
}

test.describe('Update now on the search index card', () => {
	// @e2e admin-settings::update-now
	test('asks OpenRegister to queue a run and says what it answered', async ({
		page,
	}) => {
		await openRunCard(page)
		const button = page
			.locator('#section-search-index-run')
			.getByRole('button', { name: /^(Update now|Nu bijwerken)$/ })
		await expect(button).toBeEnabled({ timeout: 30_000 })

		const [request] = await Promise.all([
			page.waitForRequest(
				(req) => req.method() === 'POST' && /search-index/.test(req.url()),
				{ timeout: 30_000 },
			),
			button.click(),
		])
		const response = await request.response()
		expect(response?.ok(), `the run request ${request.url()} is answered`).toBe(
			true,
		)
		const body = await response?.json()
		const said = body?.alreadyQueued === true ? WAITING : QUEUED
		const other = said === QUEUED ? WAITING : QUEUED
		await expect(page.getByText(said).first()).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText(other)).toHaveCount(0)
	})

	// @e2e admin-settings::update-now
	test("shows OpenRegister's refusal when the run is not queued", async ({
		page,
	}) => {
		await page.route(
			(url) => /search-index/.test(url.pathname),
			async (route) => {
				if (route.request().method() !== 'POST') {
					return route.fallback()
				}
				return route.fulfill({
					status: 500,
					contentType: 'application/json',
					body: JSON.stringify({
						message: 'Maintenance is switched off on this instance',
					}),
				})
			},
		)
		await openRunCard(page)
		await page
			.locator('#section-search-index-run')
			.getByRole('button', { name: /^(Update now|Nu bijwerken)$/ })
			.click()
		await expect(
			page.getByText(/^The search index could not be updated: /).first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText(QUEUED)).toHaveCount(0)
		await expect(page.getByText(WAITING)).toHaveCount(0)
	})
})
