/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A list with no held order sorts as it does today (REQ-CPL-05).
 *
 * A handler may hold an order of their own on the case list; the held order
 * is never the default. So a handler who never ordered the list by hand sees
 * it in the order it had before held orders existed: the register's own
 * answer for the same search, with no order of the list's laid over it.
 *
 * A colleague signs in fresh, so no held order of the administrator's, nor of
 * any earlier run, can stand in for the default. The three cases are created
 * with titles in the reverse of their creation order: a list sorted by title,
 * or in an order of its own, then reads differently from one sorted by
 * number, and the assertion can tell them apart.
 *
 * @spec openspec/specs/case-management/spec.md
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
const COLLEAGUE = 'e2e-fresh-order'
const PASSWORD = 'e2e-Fresh-order-2026!'
const SEARCH = `${RUN_PREFIX} standaardvolgorde`

/** Created in this order; the titles run the other way. */
const TITLES = [`${SEARCH} c`, `${SEARCH} b`, `${SEARCH} a`]

let api: APIRequestContext
let token: string
const identifiers: string[] = []

/**
 * Open the Cases list narrowed to this run's rows.
 *
 * @param page The page, signed in as the colleague.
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

test.describe('a list with no held order', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(180_000)
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', COLLEAGUE, PASSWORD)
		await provisioning.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseTypeId = (await ensureCaseType(api, token)).id
		for (const title of TITLES) {
			const row = await seedCase(api, token, {
				title,
				caseType: caseTypeId,
				assignee: COLLEAGUE,
			})
			identifiers.push(String(row.identifier ?? ''))
		}
		expect(
			identifiers.every((id) => id !== ''),
			`numbered: ${identifiers.join(', ')}`,
		).toBeTruthy()
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['case'])
		await api.dispose()
	})

	// @e2e case-management::a-fresh-list-sorts-as-it-does-today
	test("a handler who never ordered the list sees it in the register's own order", async ({
		browser,
		baseURL,
	}) => {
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
		try {
			const page = await context.newPage()
			const rows = await openRows(page)

			// What the register answers for the same search with no order asked:
			// the order the list had before anyone could hold one.
			const answer = await context.request.get(
				`/index.php/apps/openregister/api/objects/${REGISTER}/case`,
				{
					params: { _search: SEARCH, _limit: 50 },
					headers: { 'OCS-APIRequest': 'true' },
				},
			)
			expect(answer.ok(), await answer.text()).toBeTruthy()
			const results = ((await answer.json()).results ?? []) as Array<{
				identifier?: string
			}>
			const expected = results
				.map((row) => String(row.identifier ?? ''))
				.filter((id) => identifiers.includes(id))
			expect(expected).toHaveLength(3)

			// THEN the rows stand in that order, not one of the list's own.
			await expect
				.poll(async () => {
					const texts = await rows.allInnerTexts()
					return texts.map(
						(text) => identifiers.find((id) => text.includes(id)) ?? '',
					)
				}, PAGE_LOAD)
				.toEqual(expected)
			const titlesDrawn = (await rows.allInnerTexts()).map(
				(text) => TITLES.find((title) => text.includes(title)) ?? '',
			)
			expect(titlesDrawn, 'not ordered by title').not.toEqual(
				[...TITLES].sort(),
			)
		} finally {
			await context.close()
		}
	})
})
