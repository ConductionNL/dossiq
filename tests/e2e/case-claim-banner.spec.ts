/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A reader who is not the handler can claim the case to edit it
 * (case-management, "A reader who is not the handler can claim the case").
 *
 * `tests/vitest/caseClaimBanner.spec.js` pins the manifest: one banner, one
 * button, one declared action name. It cannot show that OpenRegister grants
 * that name to a real reader. Until this spec the manifest named
 * `claim-as-handler` while the case schema declares `claim`, so `@self.can`
 * never granted the banner's action and the banner never showed, for anybody,
 * while every unit test stayed green.
 *
 * So these tests sign in as ordinary colleagues in a real browser:
 *
 *   - a member of the case's group, with the case unassigned, reads it with
 *     `can.update` false and `can.claim` true: the banner shows, and its button
 *     makes them the handler, after which the banner goes;
 *   - the handler reads the same kind of case with `can.update` true: no banner.
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser, login } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'
import { PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

const STAFF = 'dossiq-medewerkers'
const PASSWORD = 'case-claim-banner-Pass-1'
function name(suffix: string): string {
	return `${RUN_PREFIX.toLowerCase()}-${suffix}`.replace(/[^a-z0-9-]/g, '')
}
const PEOPLE = {
	member: name('cbm'),
	handler: name('cbh'),
}
const GROUP = name('cbgroup')

const BANNER = 'Add yourself as handler to be able to edit.'
const BUTTON = 'Add me as handler'

let api: APIRequestContext
let token = ''
const cases: Record<string, string> = {}

/**
 * A browser signed in as one colleague, with no trace of the admin session.
 *
 * @param browser The test's browser.
 * @param baseURL The instance under test.
 * @param uid     The account.
 * @return The context and a page on it.
 */
async function signedInAs(
	browser: Browser,
	baseURL: string,
	uid: string,
): Promise<{ close: () => Promise<void>; page: Page }> {
	const context = await browser.newContext({
		baseURL,
		storageState: { cookies: [], origins: [] },
		locale: 'en-US',
	})
	const page = await context.newPage()
	await login(page, uid, PASSWORD)
	return { close: () => context.close(), page }
}

/**
 * The rights OpenRegister hands the page for a case, read off the page's own
 * object request.
 *
 * @param page   The page about to open the case.
 * @param caseId The case.
 * @return Resolves to `@self.can` as the page received it.
 */
function rightsSeenBy(page: Page, caseId: string): Promise<Record<string, boolean>> {
	return page
		.waitForResponse(
			(response) =>
				response.request().method() === 'GET'
				&& response.url().includes(`/objects/${REGISTER}/case/${caseId}`)
				&& response.url().includes('self.can'),
			PAGE_LOAD,
		)
		.then(async (response) => (await response.json())?.['@self']?.can ?? {})
}

test.describe('A reader who is not the handler can claim the case to edit it', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const types = await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?identifier=woo-verzoek&_limit=10`,
		)
		const woo = ((await types.json())?.results ?? []).find(
			(row: any) => row?.isDraft !== true,
		)
		expect(
			woo,
			'no published Woo request case type on this instance',
		).toBeTruthy()

		expect((await occRun(['group:add', GROUP])).code).toBe(0)
		for (const uid of Object.values(PEOPLE)) {
			await ensureUser(api, token, uid, PASSWORD)
			await occRun(['group:adduser', STAFF, uid])
			await occRun(['group:adduser', GROUP, uid])
		}

		cases.unassigned = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} claim banner unassigned`,
				caseType: objectId(woo),
				assignedGroup: GROUP,
				confidentiality: 'intern',
			}),
		)
		cases.handled = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} claim banner handled`,
				caseType: objectId(woo),
				assignedGroup: GROUP,
				assignee: PEOPLE.handler,
				confidentiality: 'intern',
			}),
		)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token, ['case'])
		for (const uid of Object.values(PEOPLE)) {
			await occRun(['user:delete', uid])
		}
		await occRun(['group:delete', GROUP])
		await api.dispose()
	})

	// @e2e case-management::a-group-member-opens-a-case-they-do-not-handle
	test('a group member who does not handle the case is offered the claim, and it makes them the handler', async ({
		browser,
		baseURL,
	}) => {
		const member = await signedInAs(browser, String(baseURL), PEOPLE.member)
		try {
			const { page } = member
			const rights = rightsSeenBy(page, cases.unassigned)
			await page.goto(
				`/index.php/apps/${REGISTER}/cases/${cases.unassigned}`,
				PAGE_LOAD,
			)

			const can = await rights
			expect(
				can.update,
				'a group member reads, but may not change the case',
			).toBe(false)
			expect(can.claim, 'and may claim it, since nobody handles it').toBe(true)

			const banner = page.getByText(BANNER)
			await expect(banner).toBeVisible(PAGE_LOAD)
			// The edit controls are off: no Edit in the header.
			const edit = page.getByRole('button', { name: 'Edit', exact: true })
			await expect(edit).toHaveCount(0)
			const claim = page.getByRole('button', { name: BUTTON })
			await expect(claim).toBeVisible()

			const after = rightsSeenBy(page, cases.unassigned)
			await claim.click()

			// The page reads the case again and follows the new rights.
			expect((await after).update, 'the handler may change the case').toBe(
				true,
			)
			await expect(banner).toHaveCount(0, PAGE_LOAD)
			await expect(edit).toBeVisible(PAGE_LOAD)

			const stored = await showObject(api, 'case', cases.unassigned)
			expect(
				stored.assignee,
				'the claim should write the reader onto the case',
			).toBe(PEOPLE.member)
		} finally {
			await member.close()
		}
	})

	// @e2e case-management::the-handler-opens-the-case
	test('the handler opens the case and is not offered the claim', async ({
		browser,
		baseURL,
	}) => {
		const handler = await signedInAs(browser, String(baseURL), PEOPLE.handler)
		try {
			const { page } = handler
			const rights = rightsSeenBy(page, cases.handled)
			await page.goto(
				`/index.php/apps/${REGISTER}/cases/${cases.handled}`,
				PAGE_LOAD,
			)

			expect((await rights).update, 'the handler may change the case').toBe(
				true,
			)
			await expect(
				page.getByRole('heading', {
					name: `${RUN_PREFIX} claim banner handled`,
				}),
			).toBeVisible(PAGE_LOAD)
			await expect(
				page.getByRole('button', { name: 'Edit', exact: true }),
			).toBeVisible(PAGE_LOAD)
			await expect(page.getByText(BANNER)).toHaveCount(0)
			await expect(page.getByRole('button', { name: BUTTON })).toHaveCount(0)
		} finally {
			await handler.close()
		}
	})
})
