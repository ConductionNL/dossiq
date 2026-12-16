/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My Work lists exactly the cases the signed-in person is the assignee of, and
 * shows the index's own empty state to a person who holds none. Two fresh
 * administrator accounts: the first is the assignee of three cases while a
 * fourth case belongs to somebody else; the second holds no case at all.
 *
 * @spec openspec/specs/my-work/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser, login } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'
import { CasesSavedView } from './helpers/page-components.ts'

const SUFFIX = RUN_PREFIX.slice(-10)
	.toLowerCase()
	.replace(/[^a-z0-9]/g, '')
const JAN = `e2e-jan-${SUFFIX}`
const EMPTY = `e2e-leeg-${SUFFIX}`
const PASSWORD = 'Collega-wachtwoord-2026!'
const OCS = { 'OCS-APIRequest': 'true' }

const MINE = [1, 2, 3].map((n) => `${RUN_PREFIX} Mine ${n}`)
const OTHERS = `${RUN_PREFIX} Somebody else's`

let api: APIRequestContext
let token: string

/**
 * Open My Work as a fresh account.
 *
 * @param browser The browser.
 * @param baseURL The instance.
 * @param uid     The account to sign in as.
 * @return The signed-in page on My Work.
 */
async function openMyWorkAs(
	browser: import('@playwright/test').Browser,
	baseURL: string | undefined,
	uid: string,
): Promise<Page> {
	const context = await browser.newContext({
		baseURL,
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await login(page, uid, PASSWORD)
	await page.goto(`/index.php/apps/dossiq${CasesSavedView('my-work')}`)
	await dismissSupportDialog(page)
	return page
}

test.describe('My Work lists the cases a person is assigned to', () => {
	test.setTimeout(300_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		for (const uid of [JAN, EMPTY]) {
			await ensureUser(api, token, uid, PASSWORD)
			await api.post(`/ocs/v2.php/cloud/users/${uid}/groups?format=json`, {
				headers: { ...OCS, requesttoken: token },
				form: { groupid: 'admin' },
			})
		}
		const caseType = objectId(await ensureCaseType(api, token))
		for (const title of MINE) {
			await seedCase(api, token, { title, caseType, assignee: JAN })
		}
		await seedCase(api, token, { title: OTHERS, caseType, assignee: 'admin' })
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		for (const uid of [JAN, EMPTY]) {
			await api.delete(`/ocs/v2.php/cloud/users/${uid}?format=json`, {
				headers: { ...OCS, requesttoken: token },
			})
		}
		await api.dispose()
	})

	// @e2e openspec/specs/my-work/spec.md#view-assigned-cases
	test('shows exactly the three cases Jan is assignee on and not the one that is not his', async ({
		browser,
		baseURL,
	}) => {
		const page = await openMyWorkAs(browser, baseURL, JAN)
		for (const title of MINE) {
			await expect(page.getByText(title).first()).toBeVisible({
				timeout: 60_000,
			})
		}
		await expect(page.getByText(OTHERS)).toHaveCount(0)
		await expect(
			page.locator('.cn-object-card', { hasText: RUN_PREFIX }),
		).toHaveCount(MINE.length)
	})

	// @e2e openspec/specs/my-work/spec.md#no-assigned-cases
	test('shows the index empty state, and no error, to a person with no assigned case', async ({
		browser,
		baseURL,
	}) => {
		const page = await openMyWorkAs(browser, baseURL, EMPTY)
		await expect(page.getByText(RUN_PREFIX)).toHaveCount(0)
		await expect(
			page.getByText(/no (cases|results|items)|nothing to show|geen/i).first(),
		).toBeVisible({ timeout: 60_000 })
		await expect(page.getByText(/internal server error/i)).toHaveCount(0)
	})
})
