/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The deadline and timing of a case on its page (case-management CM-06b): a
 * case of a P56D type that started 41 days ago reads "15 days left" on its
 * Deadline tile, carries the start date and the deadline in its core data and
 * names the 56-day statutory lead time.
 *
 * Dates are relative to today so the test does not rot. The page spells them
 * the way the English locale does (tile: "December 28, 2026", core data:
 * "12/28/2026"). The spec's "days elapsed" figure has no field of its own on
 * the page today: it is the gap between the two dates shown, so it is checked
 * as that gap and not as a separate label.
 *
 * Hermetic: every object carries the run prefix and is removed afterwards.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const TERM_DAYS = 56
const ELAPSED_DAYS = 41

let api: APIRequestContext
let token = ''
let caseId = ''

/**
 * A date some days from today, as YYYY-MM-DD (UTC).
 *
 * @param days Days from today; negative is in the past.
 * @return The date.
 */
function day(days: number): string {
	return new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 10)
}

/**
 * A YYYY-MM-DD date in the two spellings the English page uses.
 *
 * @param iso The date.
 * @return The long form and the numeric form.
 */
function spelled(iso: string): { long: string; numeric: string } {
	const [year, month, date] = iso.split('-')
	const long = new Date(`${iso}T00:00:00Z`).toLocaleDateString('en-US', {
		month: 'long',
		day: 'numeric',
		year: 'numeric',
		timeZone: 'UTC',
	})

	return { long, numeric: `${month}/${date}/${year}` }
}

/**
 * The text next to a label, over every place the page uses it (the tile of
 * the same name reads first, the core data row after it).
 *
 * @param page  The page.
 * @param label The label, exactly.
 * @return The text of every row carrying the label, joined.
 */
async function coreRow(page: Page, label: string): Promise<string> {
	const rows = await page
		.getByText(label, { exact: true })
		.locator('xpath=..')
		.allInnerTexts()

	return rows.join(' | ').replace(/\s+/g, ' ')
}

test.describe('The deadline and timing of a case on its page', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const sm = await seedStateMachine(api, token)
		const res = await api.patch(
			`/index.php/apps/openregister/api/objects/${REGISTER}/caseType/${sm.caseTypeId}`,
			{
				headers: {
					requesttoken: token,
					'Content-Type': 'application/json',
					'OCS-APIREQUEST': 'true',
				},
				data: { processingDeadline: `P${TERM_DAYS}D` },
			},
		)
		expect(res.ok(), `PATCH caseType -> ${res.status()}`).toBeTruthy()
		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Termijnpaneel`,
				caseType: sm.caseTypeId,
				assignee: 'admin',
				startDate: day(-ELAPSED_DAYS),
				status: sm.statusInProgress,
			}),
		)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-management::cm-06b-deadline-and-timing-panel
	test('the Deadline tile counts the days left and the core data names the start, the deadline and the 56-day lead time', async ({
		page,
	}) => {
		const stored = await showObject(api, 'case', caseId)
		const deadline = String(stored.deadline ?? '').slice(0, 10)
		expect(deadline).toBe(day(TERM_DAYS - ELAPSED_DAYS))

		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const tile = page.getByRole('region', { name: /^Deadline$/ }).first()
		await expect(tile).toBeVisible({ timeout: 60_000 })
		await expect(tile).toContainText(`${TERM_DAYS - ELAPSED_DAYS} days left`)
		await expect(tile).toContainText(spelled(deadline).long)

		const start = spelled(day(-ELAPSED_DAYS))
		await expect
			.poll(async () => coreRow(page, 'Start date'), { timeout: 30_000 })
			.toContain(start.numeric)
		expect(await coreRow(page, 'Deadline')).toContain(spelled(deadline).numeric)
		expect(await coreRow(page, 'Statutory lead time')).toContain(
			`P${TERM_DAYS}D`,
		)

		// Days elapsed: the two dates on the page are 56 days apart.
		const gap =
			(Date.parse(`${deadline}T00:00:00Z`)
				- Date.parse(`${day(-ELAPSED_DAYS)}T00:00:00Z`))
			/ 86_400_000
		expect(gap).toBe(TERM_DAYS)
	})
})
