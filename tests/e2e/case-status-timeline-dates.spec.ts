/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-07: the status timeline on the case page carries the date the case
 * reached each status it passed.
 *
 * The Timeline is the library `stages` widget (`cn-stages-widget`), fed by the
 * case type's blueprint read with `?case=`, which answers `reachedAt` per
 * status from the case's own status records. A status the case has not
 * reached carries no date. The machine is seedStateMachine's
 * (Ontvangen -> In behandeling -> Afgehandeld); the case is moved today, so
 * both reached statuses carry today's date and the third none.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let sm: StateMachine

/**
 * Open a case and return its Timeline widget once the stages are drawn.
 *
 * @param page The page.
 * @param id   The case.
 */
async function openTimeline(page: Page, id: string): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const widget = page.getByTestId('cn-stages-widget').filter({
		has: page.getByRole('list', { name: 'Case progress' }),
	})
	await expect(widget.getByRole('listitem')).toHaveCount(3, { timeout: 60_000 })
	return widget
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-07: dates on the status timeline', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-07b-status-timeline-with-dates
	test('each passed status shows the date it was reached, a later one shows none', async ({
		page,
	}) => {
		const id = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Tijdlijn met data`,
				caseType: sm.caseTypeId,
				status: sm.statusInProgress,
			}),
		)
		const widget = await openTimeline(page, id)
		const stages = widget.getByRole('listitem')
		// Today as the strip writes it (`Dec 13`): both moves happened today.
		const today = await page.evaluate(() =>
			new Date().toLocaleDateString('en-US', {
				month: 'short',
				day: 'numeric',
			}),
		)

		// THEN the passed status carries the date it was reached, under its node.
		await expect(stages.nth(0)).toContainText(today, { timeout: 30_000 })
		// The strip draws as dots or as bars (the look); both mark a passed status.
		await expect(stages.nth(0)).toHaveClass(/stage--completed|bar-step--done/)
		// AND the current one the date it was reached too.
		await expect(stages.nth(1)).toHaveAttribute('aria-current', 'step')
		await expect(stages.nth(1)).toContainText(`since ${today}`)
		// AND the status not reached yet carries no date at all.
		await expect(stages.nth(2)).not.toContainText(today)
		await expect(stages.nth(2)).not.toContainText(
			/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) \d{1,2}\b/,
		)
	})
})
