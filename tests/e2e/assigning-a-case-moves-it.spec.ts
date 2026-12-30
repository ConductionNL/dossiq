/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Assigning an unassigned open case takes it off the queue and puts it on the
 * assignee's My Work, while the full case list keeps showing it.
 */

import type { APIRequestContext } from '@playwright/test'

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
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'
import { CasesSavedView } from './helpers/page-components.ts'

const TEAM = 'behandelaars'
const PASSWORD = 'assign-moves-e2e-Pass-1'
const MEMBER = `${RUN_PREFIX.toLowerCase()}-am`.replace(/[^a-z0-9-]/g, '')
const ROW = 'tbody tr, .cn-object-list__item, .cn-object-card'

let api: APIRequestContext
let token = ''
let caseId = ''
const title = `${RUN_PREFIX} assignment moves this case`

test.describe('Assigning a case moves it', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const types = await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?identifier=woo-verzoek&_limit=10`,
		)
		const body: any = await types.json()
		const woo = (body?.results ?? []).find(
			(row: any) =>
				row?.handling?.defaultGroup === TEAM && row?.isDraft !== true,
		)
		expect(
			woo,
			'no published Woo request case type handled by behandelaars on this instance',
		).toBeTruthy()

		await ensureUser(api, token, MEMBER, PASSWORD)
		const joined = await occRun(['group:adduser', TEAM, MEMBER])
		expect(joined.code, joined.output).toBe(0)

		caseId = objectId(
			await seedCase(api, token, { title, caseType: objectId(woo) }),
		)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['case'])
		await occRun(['user:delete', MEMBER])
		await api.dispose()
	})

	// @e2e add-work-queue::assigning-a-case-moves-it
	test('claiming an unassigned case drops it from the queue, shows it on My Work and keeps it in the case list', async ({
		browser,
		baseURL,
	}) => {
		const context = await browser.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		await login(page, MEMBER, PASSWORD)

		await page.goto(`/apps/${REGISTER}/queue`, PAGE_LOAD)
		const queued = page.locator(ROW).filter({ hasText: title })
		await expect(queued).toHaveCount(1, { timeout: 30_000 })

		await queued.locator('button').last().click()
		const menu = page.locator('[role="menu"]').last()
		await expect(menu).toBeVisible({ timeout: 10_000 })
		const claim = menu
			.getByRole('menuitem', { name: /^(Claim|Oppakken)/ })
			.first()
		await expect(claim).toBeVisible()
		await claim.click()

		// The queue drops the row as soon as the claim lands.
		await expect(queued).toHaveCount(0, { timeout: 30_000 })
		await expect
			.poll(
				async () =>
					String((await showObject(api, 'case', caseId)).assignee ?? ''),
				{ timeout: 30_000, message: 'the claim did not set the assignee' },
			)
			.toBe(MEMBER)

		// THEN the case no longer appears on the queue.
		await page.goto(`/apps/${REGISTER}/queue`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByText(/queue|wachtrij/i).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.locator(ROW).filter({ hasText: title })).toHaveCount(0, {
			timeout: 30_000,
		})

		// AND it appears on the assignee's My Work.
		await page.goto(`/index.php/apps/dossiq${CasesSavedView('my-work')}`)
		await dismissSupportDialog(page)
		await expect(page.getByText(title).first()).toBeVisible({ timeout: 60_000 })

		// AND it appears on the case list.
		await page.goto(`/apps/${REGISTER}/cases`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByText(title).first()).toBeVisible({ timeout: 60_000 })
		await context.close()
	})
})
