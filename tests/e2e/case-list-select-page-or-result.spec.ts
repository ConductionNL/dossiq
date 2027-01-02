/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A handler who ticks "select all" on the Cases list knows whether that is the
 * page or the whole result (case-management, REQ-BLK "a handler knows whether
 * they have 25 or 400").
 *
 * Twenty-four cases carry a title word nothing else on the instance carries,
 * so the search box narrows the list to exactly them, shown as twenty on the
 * first page. The header checkbox selects the twenty on the page. The bulk
 * Reassign dialog then says twenty on this page, and offers the twenty-four
 * as a separate act; taking it says all twenty-four, and the way back says
 * twenty again. The rehearsal posts what the sentence said: twenty ids for the
 * page, the search itself for the whole result.
 *
 * The scenario's numbers are 25 and 400; the list's page size is 20, and the
 * behaviour does not depend on the size of either number.
 */

import type { APIRequestContext, Locator, Page, Request } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASES_URL = `/apps/${REGISTER}/cases`

/** More than one page of 20. */
const TOTAL = 24
const PAGE_SIZE = 20

/** The word every case of this spec carries in its title, and only those. */
const FAMILY = `${RUN_PREFIX} Selectiebereik`

let api: APIRequestContext
let token = ''

/**
 * The Cases list, searched down to this spec's cases, with page 1 settled.
 *
 * @param page The page.
 */
async function openSearchedList(page: Page): Promise<void> {
	await page.goto(CASES_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})
	const box = page
		.getByTestId('cn-actions-bar-row-search')
		.getByRole('searchbox')
		.or(page.getByTestId('cn-actions-bar-row-search').getByRole('textbox'))
		.first()
	await box.fill(FAMILY)
	await expect(
		page.getByTestId('cn-pagination').getByTestId('cn-pagination-board-count'),
	).toHaveText(new RegExp(`^\\s*${PAGE_SIZE} of ${TOTAL}\\s*$`), {
		timeout: 30_000,
	})
}

/**
 * Tick the header checkbox and open the bulk Reassign dialog.
 *
 * @param page The page.
 */
async function selectPageAndReassign(page: Page): Promise<Locator> {
	const table = page.getByTestId('cn-object-list-table')
	const all = table.locator('thead').getByRole('checkbox').first()
	const id = await all.getAttribute('id')
	await (id ? page.locator(`#${id}-label`) : all).click()
	await expect(all).toBeChecked({ timeout: 10_000 })
	await expect(
		table.getByTestId('cn-object-row').getByRole('checkbox', { checked: true }),
	).toHaveCount(PAGE_SIZE)

	const band = page.getByTestId('cn-bulk-band')
	await expect(band).toBeVisible({ timeout: 15_000 })
	await band.getByTestId('cn-bulk-action-reassign').click()

	const dialog = page.getByTestId('reassign-selection-dialog')
	await expect(dialog).toBeVisible({ timeout: 20_000 })
	return dialog
}

/**
 * Fill the dialog and rehearse, returning the selection the rehearsal posted.
 *
 * @param page   The page.
 * @param dialog The open dialog.
 */
async function rehearsedSelection(
	page: Page,
	dialog: Locator,
): Promise<{ ids?: string[]; query?: Record<string, unknown> }> {
	await dialog.getByLabel('Give the cases to').fill('admin')
	await dialog
		.getByLabel('Why these cases are moving')
		.fill(`${RUN_PREFIX} scope check`)
	const posted: Promise<Request> = page.waitForRequest(
		(request) =>
			request.method() === 'POST'
			&& /bulk-jobs/.test(new URL(request.url()).pathname),
		{ timeout: 30_000 },
	)
	await dialog.getByTestId('reassign-selection-submit').click()
	const body = (await posted).postDataJSON() ?? {}
	return body.selection ?? {}
}

test.describe('Select all on the Cases list says whether it is the page or the result', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(300_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const machine = await seedStateMachine(api, token)
		for (let i = 1; i <= TOTAL; i++) {
			await seedCase(api, token, {
				title: `${FAMILY} ${String(i).padStart(2, '0')}`,
				caseType: machine.caseTypeId,
			})
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-management::a-handler-knows-whether-they-have-25-or-400
	test('select all says twenty on this page and offers the twenty-four as a separate act', async ({
		page,
	}) => {
		await openSearchedList(page)
		const dialog = await selectPageAndReassign(page)

		const sentence = dialog.getByTestId('bulk-selection-sentence')
		await expect(sentence).toHaveText(
			`${PAGE_SIZE} cases on this page are selected.`,
		)
		const widen = dialog.getByTestId('bulk-selection-widen')
		await expect(widen).toHaveText(
			`Select all ${TOTAL} cases matching this search`,
		)
		await expect(dialog.getByTestId('bulk-selection-narrow')).toHaveCount(0)

		await widen.click()
		await expect(sentence).toHaveText(
			`All ${TOTAL} cases matching this search are selected.`,
		)
		await expect(widen).toHaveCount(0)
		const narrow = dialog.getByTestId('bulk-selection-narrow')
		await expect(narrow).toHaveText(`Go back to the ${PAGE_SIZE} on this page`)

		await narrow.click()
		await expect(sentence).toHaveText(
			`${PAGE_SIZE} cases on this page are selected.`,
		)
		await expect(widen).toBeVisible()
	})

	test('without taking the offer the rehearsal acts on the twenty on the page', async ({
		page,
	}) => {
		await openSearchedList(page)
		const dialog = await selectPageAndReassign(page)
		const selection = await rehearsedSelection(page, dialog)
		expect(selection.query, 'a page selection carries no search').toBeUndefined()
		expect(selection.ids ?? []).toHaveLength(PAGE_SIZE)
	})

	test('taking the offer hands the search, not the ticked rows, to the job', async ({
		page,
	}) => {
		await openSearchedList(page)
		const dialog = await selectPageAndReassign(page)
		await dialog.getByTestId('bulk-selection-widen').click()
		const selection = await rehearsedSelection(page, dialog)
		expect(
			selection.ids,
			'a whole-result selection carries no id list',
		).toBeUndefined()
		expect(JSON.stringify(selection.query ?? {})).toContain('Selectiebereik')
	})

	// @e2e case-management::a-coordinator-explains-a-mass-reassignment
	test('a mass reassignment without a written reason cannot be submitted', async ({
		page,
	}) => {
		await openSearchedList(page)
		const dialog = await selectPageAndReassign(page)
		await dialog.getByTestId('bulk-selection-widen').click()
		const submit = dialog.getByTestId('reassign-selection-submit')
		let rehearsed = false
		page.on('request', (request) => {
			if (
				request.method() === 'POST'
				&& /bulk-jobs/.test(new URL(request.url()).pathname)
			) {
				rehearsed = true
			}
		})

		await dialog.getByLabel('Give the cases to').fill('admin')
		await expect(submit).toBeDisabled()
		await dialog.getByLabel('Why these cases are moving').fill('   ')
		await expect(submit, 'blanks are no reason').toBeDisabled()
		await submit.click({ force: true })
		expect(rehearsed, 'nothing reaches the job without a reason').toBe(false)

		await dialog
			.getByLabel('Why these cases are moving')
			.fill(`${RUN_PREFIX} team opgeheven`)
		await expect(submit).toBeEnabled()
	})
})
