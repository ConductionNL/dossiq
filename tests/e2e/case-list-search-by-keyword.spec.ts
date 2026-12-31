/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-04 (CM-04g): the Cases list searches by keyword.
 *
 * Three cases of one throwaway case type: two whose titles differ in the word
 * the user types, and one that only carries the word in its description. The
 * search box narrows the list to the case whose title carries the word, and
 * a word that appears only in a description finds that case too. A word
 * nothing carries leaves no row of this spec's.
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

const FAMILY = `${RUN_PREFIX} Zoek`
const TITLE_KEIZER = `${FAMILY} Bouwvergunning Keizersgracht 100`
const TITLE_PRINS = `${FAMILY} Bouwvergunning Prinsengracht 50`
const TITLE_SUBSIDIE = `${FAMILY} Subsidie innovatie`
const DESCRIPTION_WORD = `Herengracht${RUN_PREFIX.replace(/[^A-Za-z0-9]/g, '')}`

let api: APIRequestContext
let token = ''

/**
 * This spec's rows on the current page.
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
 * Type a keyword into the list's search box.
 *
 * @param page    The page.
 * @param keyword The text to search for.
 */
async function search(page: Page, keyword: string): Promise<void> {
	const box = page
		.getByTestId('cn-actions-bar-row-search')
		.getByRole('searchbox')
		.or(page.getByTestId('cn-actions-bar-row-search').getByRole('textbox'))
		.first()
	await box.fill(keyword)
}

test.describe('REQ-CM-04: the Cases list searches by keyword', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(300_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const machine = await seedStateMachine(api, token)
		await seedCase(api, token, {
			title: TITLE_KEIZER,
			caseType: machine.caseTypeId,
		})
		await seedCase(api, token, {
			title: TITLE_PRINS,
			caseType: machine.caseTypeId,
		})
		await seedCase(api, token, {
			title: TITLE_SUBSIDIE,
			caseType: machine.caseTypeId,
			description: `Aanvraag voor ${DESCRIPTION_WORD}`,
		})
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	test.beforeEach(async ({ page }) => {
		await page.goto(CASES_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByTestId('cn-object-list-table')).toBeVisible({
			timeout: 30_000,
		})
	})

	// @e2e case-management::cm-04g-search-cases-by-keyword
	test('searching a street name shows only the case whose title carries it', async ({
		page,
	}) => {
		await search(page, 'Keizersgracht')
		await expect(rows(page)).toHaveCount(1, { timeout: 30_000 })
		await expect(rows(page).first()).toContainText(TITLE_KEIZER)
		await expect(page.getByText(TITLE_PRINS)).toHaveCount(0)
		await expect(page.getByText(TITLE_SUBSIDIE)).toHaveCount(0)
	})

	// @e2e case-management::cm-04g-search-cases-by-keyword
	test('a word only a description carries finds that case', async ({ page }) => {
		await search(page, DESCRIPTION_WORD)
		await expect(rows(page)).toHaveCount(1, { timeout: 30_000 })
		await expect(rows(page).first()).toContainText(TITLE_SUBSIDIE)
	})

	// @e2e case-management::cm-04g-search-cases-by-keyword
	test('a word nothing carries leaves none of the cases', async ({ page }) => {
		await search(page, 'Onvindbaar')
		await expect(rows(page)).toHaveCount(0, { timeout: 30_000 })
	})
})
