/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-04 (CM-04i): the Cases list pages through a long result.
 *
 * Twenty-four cases of one throwaway case type carry a title word nothing
 * else on the instance carries, so the search box narrows the list to
 * exactly them. With the list's page size of 20 the first page shows twenty,
 * the count reads "20 of 24" (the board's spelling of "Showing 20 of 24
 * cases"), and Next shows the other four. Together the two pages hold every
 * one of the twenty-four, none twice.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASES_URL = `/apps/${REGISTER}/cases`

/** How many cases match the search: more than one page of 20. */
const TOTAL = 24

/** The word every case of this spec carries in its title, and only those. */
const FAMILY = `${RUN_PREFIX} Paginering`

const TITLES = Array.from(
	{ length: TOTAL },
	(_, i) => `${FAMILY} ${String(i + 1).padStart(2, '0')}`,
)

let api: APIRequestContext
let token = ''

/**
 * The rows of this spec's cases on the current page.
 *
 * @param page The page.
 */
function rows(page: Page): Locator {
	return page
		.getByTestId('cn-object-list-table')
		.getByTestId('cn-object-row')
		.filter({ hasText: FAMILY })
}

/**
 * Which of this spec's titles the current page shows.
 *
 * @param page The page.
 */
async function shownTitles(page: Page): Promise<string[]> {
	const texts = await rows(page).allInnerTexts()
	return texts.map(
		(text) => TITLES.find((title) => text.includes(title)) ?? `?${text}`,
	)
}

test.describe('REQ-CM-04: the Cases list pages through a long result', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(300_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const machine = await seedStateMachine(api, token)
		for (const title of TITLES) {
			await seedCase(api, token, { title, caseType: machine.caseTypeId })
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-management::cm-04i-paginate-case-list
	test('24 matching cases show as 20 on page 1 and the other 4 after Next', async ({
		page,
	}) => {
		await page.goto(CASES_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByTestId('cn-object-list-table')).toBeVisible({
			timeout: 30_000,
		})
		const box = page
			.getByTestId('cn-actions-bar-row-search')
			.getByRole('searchbox')
			.or(page.getByTestId('cn-actions-bar-row-search').getByRole('textbox'))
			.first()
		await box.fill(FAMILY)

		const pagination = page.getByTestId('cn-pagination')
		await expect(pagination.getByTestId('cn-pagination-board-count')).toHaveText(
			/^\s*20 of 24\s*$/,
			{ timeout: 30_000 },
		)
		await expect(rows(page)).toHaveCount(20)
		await expect(pagination.locator('[aria-current="page"]')).toHaveText('1')
		const first = await shownTitles(page)

		await pagination.getByTestId('cn-pagination-next').click()
		await expect(rows(page)).toHaveCount(TOTAL - 20, { timeout: 30_000 })
		await expect(pagination.locator('[aria-current="page"]')).toHaveText('2')
		await expect(pagination.getByTestId('cn-pagination-next')).toHaveCount(0)
		const second = await shownTitles(page)

		const both = [...first, ...second]
		expect(new Set(both).size, 'no case shows on both pages').toBe(TOTAL)
		expect([...both].sort()).toEqual([...TITLES].sort())
	})
})
