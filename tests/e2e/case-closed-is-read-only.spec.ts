/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CDV-11: a case at a final status is read-only, and a reopened case is
 * editable again. The case page declares `readOnlyWhen: isFinalStatus`, so
 * while the case is closed CnDetailPage switches off the Edit button and
 * every inline editor of the Data panel; once the status is back to one that
 * is not final, both return.
 *
 * Two cases of one seeded type: one stays open as the control (the same
 * controls are there), one is closed with a result and then reopened.
 *
 * Labels are matched in English or Dutch, the two languages the test user
 * may have.
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const GRANTED = `${RUN_PREFIX} Verleend`

let api: APIRequestContext
let token = ''
let sm: StateMachine
let resultType = ''
const ids = { open: '', closed: '', moved: '' }

/** The Data tab's value cell for one field, by its label. */
function dataCell(page: Page, label: string) {
	return page
		.locator('.cn-object-data-widget__cell')
		.filter({
			has: page.locator('.cn-object-data-widget__label', {
				hasText: new RegExp(`^${label}$`),
			}),
		})
		.first()
}

/** The inline Edit button of the Title field. */
function editTitle(page: Page) {
	return page.getByRole('button', {
		name: /(Edit Title|Bewerk Titel|Titel bewerken)$/,
	})
}

/** The page header's Edit button. */
function headerEdit(page: Page) {
	return page
		.locator('.cn-detail-page')
		.getByRole('button', { name: /^(Edit|Bewerken)$/ })
		.first()
}

/**
 * Open a case page and wait for its Data panel.
 *
 * @param page The page under test.
 * @param id   The case to open.
 */
async function openCase(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(dataCell(page, 'Title|Titel')).toBeVisible({ timeout: 60_000 })
}

/**
 * Move a case to a status through dossiq's free-form move, as an
 * administrator reopens or closes a case off the edges.
 *
 * @param id     The case.
 * @param status The status to move to.
 * @param result A result type, needed for a final status.
 */
async function moveTo(id: string, status: string, result?: string): Promise<void> {
	const moved = await api.post(
		`/index.php/apps/dossiq/api/case/${id}/transition-freeform`,
		{
			headers: {
				requesttoken: token,
				'Content-Type': 'application/json',
				'OCS-APIREQUEST': 'true',
			},
			data: {
				toStatusId: status,
				comment: 'e2e',
				...(result ? { resultTypeId: result } : {}),
			},
		},
	)
	expect(
		moved.ok(),
		`move ${id} -> ${moved.status()} ${await moved.text()}`,
	).toBeTruthy()
}

test.describe('a closed case is read-only', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		sm = await seedStateMachine(api, token)
		resultType = objectId(
			await createObject(api, token, 'resultType', {
				name: GRANTED,
				caseType: sm.caseTypeId,
				archivalAction: 'blijvend_bewaren',
				archivalPeriod: 'P20Y',
			}),
		)
		ids.open = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Kapvergunning Lindelaan open`,
				caseType: sm.caseTypeId,
				assignee: 'admin',
				status: sm.statusInProgress,
			}),
		)
		ids.closed = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Kapvergunning Lindelaan gesloten`,
				caseType: sm.caseTypeId,
				assignee: 'admin',
				status: sm.statusDone,
				resultTypeId: resultType,
			}),
		)
		expect((await showObject(api, 'case', ids.closed)).isFinalStatus).toBe(true)
		// Closed through the move, as a handler closes it: the closing move
		// writes the result record the header chip reads (CaseMoveLedger).
		ids.moved = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Kapvergunning Lindelaan besloten`,
				caseType: sm.caseTypeId,
				assignee: 'admin',
				status: sm.statusInProgress,
			}),
		)
		await moveTo(ids.moved, sm.statusDone, resultType)
		expect((await showObject(api, 'case', ids.moved)).isFinalStatus).toBe(true)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api?.dispose()
	})

	// CDV-11a's read-only half on a case seeded at its final status; the
	// result chip is asserted on a case closed through the move, below.
	test('a case at its final status offers no editor; an open case of the same type does', async ({
		page,
	}) => {
		// The control: an open case of the same type has the editors.
		await openCase(page, ids.open)
		await expect(editTitle(page)).toBeVisible()
		await expect(headerEdit(page)).toBeEnabled()

		await openCase(page, ids.closed)
		await expect(dataCell(page, 'Status')).toContainText(
			`${RUN_PREFIX} Afgehandeld`,
		)
		// No inline editor on any field, and no Edit on the page.
		await expect(editTitle(page)).toHaveCount(0)
		await expect(
			page
				.locator('.cn-object-data-widget')
				.getByRole('button', { name: /^(Edit|Bewerk) / }),
		).toHaveCount(0)
		await expect(headerEdit(page)).toHaveCount(0)
	})

	// @e2e case-dashboard-view::cdv-11a-final-status-read-only
	// The lifecycle half (no move on a closed case) is held by
	// case-lifecycle-on-the-page.spec.ts 'a closed case offers no move at all'.
	test('a case closed with a result names it in the header and offers no editor', async ({
		page,
	}) => {
		// The control: the open case of the same type shows no result chip.
		await openCase(page, ids.open)
		await expect(editTitle(page)).toBeVisible()
		await expect(
			page.locator('[data-testid="cn-detail-header-chip-result"]'),
		).toHaveCount(0)

		await openCase(page, ids.moved)
		const chip = page.locator('[data-testid="cn-detail-header-chip-result"]')
		await expect(chip).toBeVisible({ timeout: 30_000 })
		await expect(chip).toContainText(GRANTED)
		await expect(editTitle(page)).toHaveCount(0)
		await expect(headerEdit(page)).toHaveCount(0)
	})

	// @e2e case-dashboard-view::cdv-11b-reopened-case-becomes-editable
	test('a reopened case is editable again: the title edits in place and is stored', async ({
		page,
	}) => {
		await moveTo(ids.closed, sm.statusInProgress)
		expect((await showObject(api, 'case', ids.closed)).isFinalStatus).toBe(false)

		await openCase(page, ids.closed)
		await expect(headerEdit(page)).toBeEnabled()
		await editTitle(page).click()
		const renamed = `${RUN_PREFIX} Kapvergunning Lindelaan heropend`
		const input = page.getByRole('textbox', { name: /^(Title|Titel)$/ })
		await input.fill(renamed)
		await input.press('Enter')
		await expect(
			dataCell(page, 'Title|Titel').locator('.cn-object-data-widget__value'),
		).toHaveText(renamed, { timeout: 30_000 })
		await expect
			.poll(async () => (await showObject(api, 'case', ids.closed)).title, {
				timeout: 30_000,
			})
			.toBe(renamed)
	})
})
