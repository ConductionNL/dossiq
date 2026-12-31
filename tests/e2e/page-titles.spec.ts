/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The browser tab names the page on screen (openspec/specs/page-titles).
 *
 * `tests/vitest/pageTitle.spec.js` proves the title the helper composes. Only
 * a browser shows that the router actually sets it on every route change and
 * that the server's own title ("Dossiq - <instance>") is what follows the
 * page name, once, never with a second page name in front.
 *
 * The server title is read from the first response's HTML rather than
 * hard-coded, so the test holds on any instance name.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

/** The caseType id no menu entry can name: a fresh random UUID. */
const UNNAMED_CASE_TYPE = '00000000-0000-4000-8000-00000000e2e7'

let caseId = ''

/**
 * Open a dossiq route and return the title the server rendered for it.
 *
 * @param page The page.
 * @param path The path below /apps/dossiq.
 * @return The `<title>` of the server's HTML, before the app changed it.
 */
async function openAndReadServerTitle(page: Page, path: string): Promise<string> {
	const response = await page.goto(`/apps/${REGISTER}${path}`, PAGE_LOAD)
	const html = (await response?.text()) ?? ''
	const match = html.match(/<title>\s*([^<]*?)\s*<\/title>/)
	await dismissSupportDialog(page)
	return (match?.[1] ?? '').replace(/&amp;/g, '&')
}

test.describe('The browser tab names the page on screen', () => {
	test.setTimeout(150_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		const caseType = await ensureCaseType(api, token)
		const row = await seedCase(api, token, {
			title: `${RUN_PREFIX} page title`,
			caseType: caseType.id,
			description: 'Seeded for the page-titles scenarios.',
		})
		caseId = objectId(row)
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		await cleanupRunObjects(api, token, ['case'])
		await api.dispose()
	})

	// @e2e openspec/specs/page-titles/spec.md#opening-the-case-list
	test('the case list puts "Cases" in front of the server title', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		const server = await openAndReadServerTitle(page, '/cases')
		expect(server, 'the server rendered a title').toMatch(/^Dossiq - /)

		await expect(page).toHaveTitle(`Cases - ${server}`, { timeout: 30_000 })
		expect(errors, 'no dossiq errors on the case list').toEqual([])
	})

	// @e2e openspec/specs/page-titles/spec.md#moving-from-page-to-page
	test('moving from the list to a case and then home keeps one page name', async ({
		page,
	}) => {
		const server = await openAndReadServerTitle(page, '/cases')
		await expect(page).toHaveTitle(`Cases - ${server}`, { timeout: 30_000 })

		await page.evaluate((id) => {
			// An in-app route change, the way a click in the list makes it.
			window.history.pushState({}, '', `${window.location.pathname}/${id}`)
			window.dispatchEvent(new PopStateEvent('popstate'))
		}, caseId)
		await expect(page).toHaveTitle(`Case - ${server}`, { timeout: 30_000 })

		await page.evaluate(() => {
			window.history.pushState(
				{},
				'',
				window.location.pathname.replace(/\/cases\/[^/]+$/, '/'),
			)
			window.dispatchEvent(new PopStateEvent('popstate'))
		})
		await expect(page).toHaveTitle(`My work - ${server}`, { timeout: 30_000 })
	})

	// @e2e openspec/specs/page-titles/spec.md#a-case-type-the-menu-does-not-name
	test('a case type no menu entry names reads "Cases of one case type"', async ({
		page,
	}) => {
		const server = await openAndReadServerTitle(
			page,
			`/cases?caseType=${UNNAMED_CASE_TYPE}`,
		)

		await expect(page).toHaveTitle(`Cases of one case type - ${server}`, {
			timeout: 30_000,
		})
	})
})
