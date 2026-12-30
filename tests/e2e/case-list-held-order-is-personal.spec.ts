/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A list ordered by hand is one person's order (REQ-CPL-05).
 *
 * case-page-and-list-as-a-place.spec.ts drags a row as the administrator and
 * then only checks that the order was not written onto the records, because a
 * fresh context of the same account reads the same preference back. This file
 * signs a SECOND person in: a colleague who opens the same list after the
 * administrator reordered it must see it in the order it always had.
 *
 * The three cases are assigned to the colleague, because a handler reads the
 * cases assigned to them; the administrator reads every case.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	captureStorageState,
	ensureUser,
	provisioningContext,
	storageStatePath,
} from './helpers/auth.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASES_URL = `/apps/${REGISTER}/cases`
const COLLEAGUE = 'e2e-order-colleague'
const PASSWORD = 'e2e-Order-colleague-2026!'
const SEARCH = `${RUN_PREFIX} volgorde`

let api: APIRequestContext
let token: string

/**
 * Open the Cases list narrowed to this run's rows and return them.
 *
 * @param page The page, signed in as someone.
 * @return The rows, in the order the list draws them.
 */
async function openRows(page: Page) {
	await page.goto(CASES_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	const search = page.getByPlaceholder(/^(Search by case|Zoek op zaak)/).first()
	await search.fill(SEARCH)
	await search.press('Enter')
	const rows = page.getByRole('row', { name: new RegExp(SEARCH) })
	await expect(rows).toHaveCount(3, PAGE_LOAD)
	return rows
}

/**
 * The titles of the rows, in order.
 *
 * @param page The page.
 * @return The run-prefixed titles as drawn.
 */
async function titles(page: Page): Promise<string[]> {
	const rows = page.getByRole('row', { name: new RegExp(SEARCH) })
	const texts = await rows.allInnerTexts()
	return texts.map((text) => (text.match(new RegExp(`${SEARCH} \\d`)) ?? [''])[0])
}

test.describe("a held order is one person's", () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', COLLEAGUE, PASSWORD)
		await provisioning.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseTypeId = (await ensureCaseType(api, token)).id
		for (const i of [1, 2, 3]) {
			await seedCase(api, token, {
				title: `${SEARCH} ${i}`,
				caseType: caseTypeId,
				assignee: COLLEAGUE,
			})
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['case'])
		await api.dispose()
	})

	// @e2e case-management::one-persons-order-is-not-everyones
	test('a colleague sees the unchanged order after a handler reorders the list by hand', async ({
		page,
		browser,
		baseURL,
	}) => {
		// The colleague first, with no held order: the order the list has.
		const statePath = storageStatePath(COLLEAGUE)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: COLLEAGUE,
			password: PASSWORD,
			statePath,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: statePath,
		})
		const colleague = await context.newPage()
		await openRows(colleague)
		const untouched = await titles(colleague)
		expect(
			untouched.every((title) => title !== ''),
			'every run row is read by title',
		).toBeTruthy()

		// The administrator orders the same list by hand.
		const rows = await openRows(page)
		const mine = await titles(page)
		await rows.nth(1).dragTo(rows.first())
		await expect.poll(() => titles(page), PAGE_LOAD).not.toEqual(mine)
		// And it holds for them across a reload: the order was kept.
		const held = await titles(page)
		await openRows(page)
		await expect.poll(() => titles(page), PAGE_LOAD).toEqual(held)

		// THEN the colleague, opening the same list, sees the order unchanged.
		await openRows(colleague)
		await expect.poll(() => titles(colleague), PAGE_LOAD).toEqual(untouched)
		await context.close()
	})
})
