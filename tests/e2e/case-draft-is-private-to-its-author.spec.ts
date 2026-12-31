/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-LIFE-14 from a colleague's chair: a draft is private to its author.
 *
 * The colleague searches the Cases list, the place a handler looks for a
 * case. Before the case is a draft the same search finds it, so the empty
 * answer afterwards is the draft being kept out and not a colleague who can
 * see nothing at all. A control case in the same search stays visible
 * throughout, which tells a broken search apart from a hidden draft.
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
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASES_URL = `/apps/${REGISTER}/cases`
const COLLEAGUE = 'e2e-draft-colleague'
const PASSWORD = 'e2e-Draft-colleague-2026!'
const SEARCH = `${RUN_PREFIX} concept`
const CONTROL = `${SEARCH} gewone zaak`
const DRAFT = `${SEARCH} telefoonnotitie`

let api: APIRequestContext
let token: string
let draftId = ''

/**
 * Search the Cases list for this run's two cases.
 *
 * @param page The page under test.
 */
async function search(page: Page) {
	await page.goto(CASES_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	const box = page.getByPlaceholder(/^(Search by case|Zoek op zaak)/).first()
	await box.fill(SEARCH)
	await box.press('Enter')
	await expect(page.getByRole('row', { name: new RegExp(CONTROL) })).toHaveCount(
		1,
		PAGE_LOAD,
	)
}

test.describe("a draft is its author's alone", () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', COLLEAGUE, PASSWORD)
		await provisioning.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseTypeId = (await ensureCaseType(api, token)).id
		await seedCase(api, token, {
			title: CONTROL,
			caseType: caseTypeId,
			assignee: COLLEAGUE,
		})
		draftId = objectId(
			await seedCase(api, token, {
				title: DRAFT,
				caseType: caseTypeId,
				assignee: COLLEAGUE,
			}),
		)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['case'])
		await api.dispose()
	})

	// @e2e case-management::a-draft-is-private-to-its-author
	test("a colleague's search finds the case until its author makes it a draft", async ({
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
		const colleague = await context.newPage()

		// Not a draft yet: the colleague's search finds it.
		await search(colleague)
		await expect(
			colleague.getByRole('row', { name: new RegExp(DRAFT) }),
		).toHaveCount(1)

		// The author (the signed-in administrator) makes it a draft.
		const drafted = await api.post(
			`/index.php/apps/dossiq/api/case/${draftId}/draft`,
			{
				headers: {
					'Content-Type': 'application/json',
					requesttoken: token,
					'OCS-APIRequest': 'true',
				},
				data: {},
			},
		)
		expect(drafted.status(), await drafted.text()).toBe(200)
		expect((await showObject(api, 'case', draftId)).isDraft).toBe(true)

		// The same search no longer finds it; the control case is still there.
		await search(colleague)
		await expect(
			colleague.getByRole('row', { name: new RegExp(DRAFT) }),
		).toHaveCount(0)
		await context.close()
	})
})
