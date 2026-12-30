/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OpenRegister's search index as the admin settings page tells it.
 *
 * The figures come from OpenRegister's `GET /api/settings/search-index`. What
 * an instance really answers depends on whether maintenance ever ran there, so
 * each test fixes the answer with a route: the page's reading of that answer
 * is what is under test, and every THEN is read off the page. The System tab's
 * search index section, the Integrations tab's run facts and the Advanced
 * tab's rows card each read the same answer.
 *
 * @e2e admin-settings::maintenance-never-ran
 * @e2e admin-settings::maintenance-ran
 * @e2e admin-settings::a-search-index-that-never-ran
 * @e2e admin-settings::indexed-counts-by-the-schema-slugs-openregister-answers
 * @e2e admin-settings::openregister-does-not-answer
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PAGE_LOAD } from './helpers/nav.ts'

const SETTINGS = '/index.php/settings/admin/dossiq'
// The request goes out as /api/v1/settings/search-index; the run endpoint is not matched.
const STATUS_URL = /\/apps\/openregister\/api\/(v1\/)?settings\/search-index(\?|$)/

const NO_RUN = {
	concurrentRebuildSupported: true,
	tables: [],
	tableCount: 3,
	indexCount: 2,
	lastRun: [],
	rowsInTables: 125,
	rowsInIndex: 0,
	indexed: [],
}

const A_RUN = {
	...NO_RUN,
	lastRun: {
		startedAt: '2026-10-01T02:00:00+00:00',
		finishedAt: '2026-10-01T02:03:00+00:00',
		state: 'done',
	},
	rowsInIndex: 125,
	indexed: { case: 118, document: 7, inspection: 42 },
}

/** Answer OpenRegister's search index status with a fixed body (or a failure). */
async function answer(page: Page, body: unknown, status = 200): Promise<void> {
	await page.route(STATUS_URL, (route) =>
		route.fulfill({
			status,
			contentType: 'application/json',
			body: JSON.stringify(body),
		}),
	)
}

/**
 * Open a tab of the admin page by its fragment and bring a section into view:
 * the search index sections only read OpenRegister once they are near the view.
 */
async function openSection(page: Page, tab: string, section: string): Promise<void> {
	await page.goto(`${SETTINGS}#${tab}`, PAGE_LOAD)
	const target = page.locator(`#${section}`)
	await expect(target).toBeAttached({ timeout: 30_000 })
	await target.scrollIntoViewIfNeeded()
}

/** The value next to a label in the Integrations tab's run facts. */
function fact(page: Page, label: string) {
	return page
		.locator('#section-search-index-run .settings-facts__row')
		.filter({
			has: page.locator('dt', { hasText: new RegExp(`^${label}$`) }),
		})
		.locator('dd')
}

test.describe('the search index on the admin settings page', () => {
	test('a run that never happened reads Never in the System tab, never blank', async ({
		page,
	}) => {
		await answer(page, NO_RUN)
		await openSection(page, 'system', 'section-search-index')

		const lastRun = page.getByTestId('search-index-last-run')
		await expect(lastRun).toBeVisible({ timeout: 30_000 })
		await expect(lastRun).toHaveText('Never')
	})

	test('a finished run reads its date in the System tab, not an object', async ({
		page,
	}) => {
		await answer(page, A_RUN)
		await openSection(page, 'system', 'section-search-index')

		const lastRun = page.getByTestId('search-index-last-run')
		await expect(lastRun).toBeVisible({ timeout: 30_000 })
		await expect(lastRun).toContainText('2026')
		await expect(lastRun).toContainText(/Oct/)
		await expect(lastRun).not.toContainText('object')
		await expect(lastRun).not.toHaveText('Never')
	})

	test('on Integrations, no run reads Never, no run yet and nothing yet', async ({
		page,
	}) => {
		await answer(page, NO_RUN)
		await openSection(page, 'integrations', 'section-search-index-run')

		// The card and its Update now button share a test id, so the section scopes it.
		const facts = page.locator('#section-search-index-run .search-index-facts')
		await expect(facts).toBeVisible({ timeout: 30_000 })
		await expect(fact(page, 'Latest run')).toContainText('Never')
		await expect(fact(page, 'Duration')).toContainText('no run yet')
		await expect(fact(page, 'Indexed')).toContainText('nothing yet')
	})

	test('on Integrations, a run reads its duration and the case and document counts only', async ({
		page,
	}) => {
		await answer(page, A_RUN)
		await openSection(page, 'integrations', 'section-search-index-run')

		// The card and its Update now button share a test id, so the section scopes it.
		const facts = page.locator('#section-search-index-run .search-index-facts')
		await expect(facts).toBeVisible({ timeout: 30_000 })
		await expect(fact(page, 'Latest run')).toContainText('2026')
		await expect(fact(page, 'Duration')).toContainText('3 min 0 s')
		await expect(fact(page, 'Indexed')).toContainText('118 cases, 7 documents')
		await expect(
			facts,
			'a slug other than case or document is not named',
		).not.toContainText(/inspection|42/)
	})

	test('when OpenRegister does not answer, the Advanced card says so and draws no figures', async ({
		page,
	}) => {
		await answer(page, { error: 'Search index status is not available' }, 500)
		await openSection(page, 'advanced', 'section-search-index-rows')

		const error = page
			.getByTestId('search-index-facts-rows')
			.getByTestId('search-index-facts-error')
		await expect(error).toBeVisible({ timeout: 30_000 })
		await expect(error).toContainText('OpenRegister does not answer')
		await expect(page.getByTestId('search-index-facts-rows')).not.toContainText(
			'Rows in the index',
		)

		// Control: with an answer, the same card draws its rows.
		await page.unroute(STATUS_URL)
		await answer(page, A_RUN)
		await page.reload(PAGE_LOAD)
		await openSection(page, 'advanced', 'section-search-index-rows')
		await expect(page.getByTestId('search-index-facts-rows')).toContainText(
			'Rows in the index',
			{ timeout: 30_000 },
		)
		await expect(page.getByTestId('search-index-facts-error')).toHaveCount(0)
	})
})
