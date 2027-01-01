/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Suspending asks when the case comes back (case-management, "Suspending
 * asks when the case comes back", scenario "a later return day").
 *
 * The Opschorten form shows "The case comes back on" beside the days the
 * applicant is given, set to today plus those days. The handler gives 14
 * days, reads today plus 14, then moves the date six days later: the days
 * field reads 20 and the suspend act posts 20 days, because the suspend
 * API takes days, not a date.
 *
 * The dates are counted from the browser's own today, as the form counts
 * them, so the spec holds on any day it runs.
 */

import type { APIRequestContext, Page, Request } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	updateObject,
} from './helpers/fixtures.ts'
import {
	caseActReason,
	clickHeaderAction,
	dismissSupportDialog,
	PAGE_LOAD,
} from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let caseId = ''

/**
 * A date some days from the browser's today, as YYYY-MM-DD in local time.
 *
 * @param page The page, whose clock the form reads.
 * @param days Days from today.
 */
async function localDay(page: Page, days: number): Promise<string> {
	return page.evaluate((offset) => {
		const date = new Date()
		date.setDate(date.getDate() + offset)
		const pad = (n: number) => String(n).padStart(2, '0')
		return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
	}, days)
}

/**
 * Open the case's acts dialog and choose Suspend.
 *
 * @param page The page.
 */
async function openSuspend(page: Page): Promise<void> {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
	await expect(page.getByTestId('case-acts-list')).toBeVisible({ timeout: 25_000 })
	await caseActReason(page, 'suspend').click()
	await expect(page.getByTestId('case-act-comes-back')).toBeVisible({
		timeout: 15_000,
	})
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const machine = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', machine.caseTypeId, {
		suspensionAllowed: true,
	})
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Opschorten terugkomdatum`,
			caseType: machine.caseTypeId,
			assignee: 'admin',
		}),
	)
	await updateObject(api, token, 'case', caseId, {
		status: machine.statusInProgress,
	})
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('Suspending asks when the case comes back', () => {
	test.setTimeout(180_000)

	// @e2e case-management::a-later-return-day
	test('14 days reads today plus 14, and a date six days later posts 20 days', async ({
		page,
	}) => {
		await openSuspend(page)
		const dialog = page.getByTestId('case-acts-dialog')
		const days = dialog
			.getByTestId('case-act-days-input')
			.locator('input')
			.or(dialog.locator('input[data-testid="case-act-days-input"]'))
			.first()
		const comesBack = dialog
			.getByTestId('case-act-comes-back')
			.locator('input[type="date"]')

		await days.fill('14')
		await expect(comesBack).toHaveValue(await localDay(page, 14))

		await comesBack.fill(await localDay(page, 20))
		await expect(days).toHaveValue('20')

		await dialog
			.getByTestId('case-act-reason-input')
			.locator('textarea, input')
			.first()
			.or(
				dialog.locator(
					'[data-testid="case-act-reason-input"]:is(textarea, input)',
				),
			)
			.first()
			.fill(`${RUN_PREFIX} wacht op de aanvrager`)

		const posted: Promise<Request> = page.waitForRequest(
			(request) =>
				request.method() !== 'GET'
				&& /suspend/i.test(request.url() + (request.postData() ?? '')),
			{ timeout: 30_000 },
		)
		await page.getByTestId('case-acts-confirm').click()
		const body = (await posted).postDataJSON() ?? {}
		const sent =
			body.days
			?? body.parameters?.days
			?? body.input?.days
			?? body.inputs?.days
		expect(
			Number(sent),
			`the suspend act posts the days, got ${JSON.stringify(body)}`,
		).toBe(20)
	})
})
