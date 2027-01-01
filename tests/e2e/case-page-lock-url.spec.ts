/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case page's lock request carries the real register, schema and case id.
 *
 * The detail page hands the lock composable getters for the three values. A
 * getter passed where a value was expected ends up stringified into the url
 * (`.../objects/() => this.register/...`), and OpenRegister answers that url
 * with 404, so no lock is ever taken while the page looks fine. Only the
 * request a real browser sends shows which of the two the page does.
 *
 * The page takes the lock when its edit form opens (CnDetailPage
 * `acquireEditLock`), so the test opens the case and then the edit form, and
 * reads the request off the wire.
 */

import type { APIRequestContext, Request } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

/**
 * The lock route OpenRegister declares, with the three values filled in. The
 * library calls the versioned alias (`/api/v1/objects/...`), which OpenRegister
 * routes to the same lock action as `/api/objects/...`.
 */
const LOCK_PATH =
	/\/apps\/openregister\/api\/(?:v1\/)?objects\/([^/]+)\/([^/]+)\/([^/]+)\/lock$/

let api: APIRequestContext
let token = ''
let caseId = ''

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseType = await ensureCaseType(api, token)
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} slot bij openen`,
			caseType: caseType.id,
		}),
	)
})

test.afterAll(async () => {
	await api.post(
		`/index.php/apps/openregister/api/objects/dossiq/case/${caseId}/unlock`,
		{
			headers: { requesttoken: token },
		},
	)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('The case page locks the case it shows, by its real address', () => {
	test.setTimeout(180_000)

	// @e2e case-management::opening-a-case
	// @e2e case-management::the-page-passes-getters
	test('the lock request names the dossiq register, the case schema and this case, and is not a 404', async ({
		page,
	}) => {
		const lockRequests: Request[] = []
		page.on('request', (request) => {
			if (
				request.method() === 'POST'
				&& /\/lock$/.test(new URL(request.url()).pathname)
			) {
				lockRequests.push(request)
			}
		})

		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const edit = page.getByTestId('cn-detail-page-edit')
		await expect(edit).toBeVisible(PAGE_LOAD)

		const lockResponse = page.waitForResponse(
			(response) =>
				response.request().method() === 'POST'
				&& LOCK_PATH.test(new URL(response.url()).pathname),
			{ timeout: 30_000 },
		)
		await edit.click()
		const response = await lockResponse

		const path = decodeURIComponent(new URL(response.url()).pathname)
		const [, register, schema, id] = path.match(LOCK_PATH)!
		expect(register).toBe('dossiq')
		expect(schema).toBe('case')
		expect(id).toBe(caseId)
		expect(path, 'no getter source in the url').not.toMatch(
			/function|=>|\(|\)|this\./,
		)
		expect(response.status(), await response.text()).not.toBe(404)
		expect(response.ok(), 'OpenRegister took the lock').toBe(true)

		// Every lock request the page sent went to that one address.
		for (const request of lockRequests) {
			expect(decodeURIComponent(new URL(request.url()).pathname)).toBe(path)
		}

		const read = await api.get(
			`/index.php/apps/openregister/api/objects/dossiq/case/${caseId}`,
		)
		const body = await read.json()
		expect(
			body?.['@self']?.locked ?? body?.locked,
			'the case read carries the lock the page took',
		).toBeTruthy()
	})
})
