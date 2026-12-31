/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case's Access tab (CaseAccessTab) asks OpenRegister's trail who held a
 * right on a date the reader picks. A date before the case existed is a moment
 * the trail does not reach: the tab must say so in words and must NOT render
 * an empty holders table, because an empty table reads as "nobody held
 * anything then", which is a different claim (REQ-CGP-06).
 *
 * The answer comes from a real OpenRegister history read (`asOf: null` for a
 * moment before the case's first trail entry); nothing is stubbed. A tab that
 * rendered the answered branch for it (an empty holders table) fails here.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseSidebar } from './helpers/case-panels.ts'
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

/** A date years before any case of this run was written. */
const BEFORE_THE_TRAIL = '2020-01-15'

let api: APIRequestContext
let token = ''
let caseId = ''

/**
 * Open the case's Access tab and wait for its date control.
 *
 * @param page The page.
 * @return The history section.
 */
async function openHistory(page: Page) {
	await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const sidebar = await openCaseSidebar(page)
	await sidebar.locator('#tab-button-access').click({ timeout: 15_000 })
	const history = page.locator('.case-access-tab__history')
	await expect(history, 'the reader may ask the trail about a date').toBeVisible({
		timeout: 30_000,
	})
	return history
}

/**
 * Pick a date in the history control and wait for the trail's answer.
 *
 * @param history The history section.
 * @param date The date, YYYY-MM-DD.
 */
async function askAbout(history: ReturnType<Page['locator']>, date: string) {
	const answered = history
		.page()
		.waitForResponse(
			(response) =>
				response
					.url()
					.includes(
						`/objects/${REGISTER}/case/${caseId}/permissions/history`,
					),
			{ timeout: 30_000 },
		)
	await history.locator('input[type="date"]').fill(date)
	await history.locator('input[type="date"]').dispatchEvent('change')
	await answered
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} access trail`,
			caseType: caseTypeId,
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

// @e2e case-management::a-date-the-trail-does-not-reach-says-so
test('a date before the trail starts is reported as unanswered, not as nobody', async ({
	page,
}) => {
	test.setTimeout(120_000)
	const history = await openHistory(page)

	await askAbout(history, BEFORE_THE_TRAIL)
	await expect(
		history.getByText(
			`The trail does not reach ${BEFORE_THE_TRAIL}, so nobody can be reported for it.`,
			{ exact: true },
		),
	).toBeVisible({ timeout: 15_000 })
	await expect(
		history.locator('table'),
		'no empty holders table stands in for the unanswered moment',
	).toHaveCount(0)
})
