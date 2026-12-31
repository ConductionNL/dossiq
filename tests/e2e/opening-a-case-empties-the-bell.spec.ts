/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-management, REQ-URS-03 "A notification clears when its subject is
 * opened": the handler who opens the case a notification was about finds the
 * notification gone from the header bell, without dismissing it.
 *
 * WHAT IS REAL. The notification is the platform's own: an administrator
 * assigns a fresh case to the ordinary e2e account, and OpenRegister's
 * dispatch job (run now through occ, because a throwaway instance has no
 * cron) writes the in-app notification. The handler's browser session opens
 * the bell, then the case, then the bell again. Nothing is staged.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { captureStorageState, storageStatePath } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRunQueuedJobs } from './helpers/occ.ts'

const HANDLER = process.env.E2E_USER_NAME || 'e2euser'
const HANDLER_PASS = process.env.E2E_USER_PASS || 'e2e-user-pass'
const DISPATCH_JOB =
	'OCA\\OpenRegister\\BackgroundJob\\AnnotationNotificationDispatchJob'
const TITLE = `${RUN_PREFIX} Melding over de bel`

let api: APIRequestContext
let caseId = ''

/**
 * Open the header bell and return its panel.
 *
 * @param page The handler's page, on any Nextcloud page.
 */
async function openBell(page: Page) {
	const bell = page
		.locator('#notifications')
		.getByRole('button', { name: 'Notifications' })
	await expect(bell).toBeVisible(PAGE_LOAD)
	await bell.click()
	const panel = page
		.locator('#header-menu-notifications, .notification-container')
		.first()
	await expect(panel).toBeVisible(PAGE_LOAD)
	return panel
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(240_000)
	api = await playwright.request.newContext({ baseURL })
	const token = await getRequestToken(api)
	const caseTypeId = (await ensureCaseType(api, token)).id
	// GIVEN a notification about a case: an administrator assigns it to the
	// handler, and the platform's dispatch writes the in-app notification.
	caseId = objectId(
		await seedCase(api, token, {
			title: TITLE,
			caseType: caseTypeId,
			assignee: HANDLER,
		}),
	)
	const ran = await occRunQueuedJobs(DISPATCH_JOB, caseId)
	expect(
		ran.length,
		'the assignment queued a notification dispatch for this case',
	).toBeGreaterThan(0)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, await getRequestToken(api))
	await api.dispose()
})

test.describe('A notification clears when its subject is opened', () => {
	test.setTimeout(180_000)

	// @e2e case-management::doing-the-work-empties-the-bell
	test('opening the case a notification was about takes it out of the bell, with no dismissal', async ({
		browser,
		baseURL,
	}) => {
		const statePath = storageStatePath(HANDLER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: HANDLER,
			password: HANDLER_PASS,
			statePath,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: statePath,
		})
		const page = await context.newPage()
		try {
			// The notification is in the handler's bell.
			await page.goto(`/apps/${REGISTER}/`, PAGE_LOAD)
			await dismissSupportDialog(page)
			let panel = await openBell(page)
			await expect(
				panel.getByText(TITLE, { exact: false }),
				'the assignment reached the bell',
			).toBeVisible(PAGE_LOAD)
			await page.keyboard.press('Escape')

			// WHEN the handler opens that case (and does nothing else).
			const recorded = page.waitForResponse(
				(res) =>
					res.url().includes(`/${caseId}/read-state`)
					&& res.request().method() === 'PUT',
				PAGE_LOAD,
			)
			await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
			await dismissSupportDialog(page)
			await expect(
				page.getByRole('heading', { name: TITLE }).first(),
			).toBeVisible(PAGE_LOAD)
			expect(
				(await recorded).ok(),
				'opening the case recorded it as read',
			).toBeTruthy()

			// THEN the notification is gone from the bell, on a fresh read of it,
			// and no dismissal was asked for.
			await page.goto(`/apps/${REGISTER}/`, PAGE_LOAD)
			await dismissSupportDialog(page)
			panel = await openBell(page)
			await expect(panel.getByText(TITLE, { exact: false })).toHaveCount(0)
		} finally {
			await context.close()
		}
	})
})
