/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Case types list shows each type's validity (case-types CT-03e).
 *
 * Two published types are seeded: one valid from 1 January 2026 until
 * 31 December 2027, and one valid from 1 January 2026 with no end. Their rows
 * on the Case types page show the start of each window, the end of the first,
 * and an empty end for the second, so a reader sees which type runs out and
 * which runs on.
 *
 * Wording: CT-03e words the range as one line ("Valid: Jan 2026 -- Dec 2027");
 * the list draws it as the Valid from and Valid until columns of board
 * DqCaseTypes, each date as the list's short date ("Jan 1", "Dec 31, 2027").
 * The test pins the columns and the dates in them.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const CASE_TYPES_URL = '/apps/dossiq/settings/case-types'

/**
 * 1 January 2026. The list's date formatter leaves out the year of a date in
 * the current year ("Jan 1"), and writes it otherwise ("Jan 1, 2026").
 */
const FIRST_DAY =
	new Date().getFullYear() === 2026
		? /^(Jan 1|1 jan\.?)$/i
		: /^(Jan 1, 2026|1 jan\.? 2026)$/i

/** 31 December 2027, in a year other than this one. */
const LAST_DAY =
	new Date().getFullYear() === 2027
		? /^(Dec 31|31 dec\.?)$/i
		: /^(Dec 31, 2027|31 dec\.? 2027)$/i

let api: APIRequestContext
let token = ''
let seq = 0

/**
 * A published case type with two statuses and the validity window given.
 *
 * @param label      What the title ends in.
 * @param validFrom  The first day.
 * @param validUntil The last day, or null for no end.
 * @return The title.
 */
async function seedType(
	label: string,
	validFrom: string,
	validUntil: string | null,
): Promise<string> {
	seq += 1
	const title = `${RUN_PREFIX} ${label}`
	const row = await createObject(api, token, 'caseType', {
		title,
		identifier: `${RUN_PREFIX.toLowerCase()}-valid-${seq}`,
		processingDeadline: 'P56D',
		validFrom,
		...(validUntil === null ? {} : { validUntil }),
		isDraft: false,
	})
	const id = trackCreatedObject('caseType', objectId(row))
	const statuses: string[] = []
	for (const [index, name] of ['Ontvangen', 'Afgehandeld'].entries()) {
		const made = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} ${name}`,
			caseType: id,
			order: index + 1,
			isFinal: index === 1,
		})
		statuses.push(trackCreatedObject('statusType', objectId(made)))
	}
	await updateObject(api, token, 'caseType', id, { initialStatus: statuses[0] })

	return title
}

/**
 * The text of a row's cell under the column headed by `header`.
 *
 * @param page   The Playwright page.
 * @param row    The row.
 * @param header The column header pattern.
 * @return The cell text, trimmed.
 */
async function cellUnder(page: Page, row: Locator, header: RegExp): Promise<string> {
	const headers = page.getByRole('columnheader')
	const names = await headers.allInnerTexts()
	const index = names.findIndex((name) => header.test(name.trim()))
	expect(index, `a column headed ${header} is drawn`).toBeGreaterThanOrEqual(0)

	return (await row.getByRole('cell').nth(index).innerText()).trim()
}

test.describe('Validity on the Case types list', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-03e-validity-displayed-in-admin-list
	test('each row shows its validity window: a closed one with both dates, an open one with no end', async ({
		page,
	}) => {
		const closed = await seedType(
			'Omgevingsvergunning',
			'2026-01-01',
			'2027-12-31',
		)
		const open = await seedType('Klacht behandeling', '2026-01-01', null)

		await page.goto(CASE_TYPES_URL, { timeout: 60_000 })
		await dismissSupportDialog(page)
		await page
			.getByPlaceholder(
				/^(Search in this list|Zoeken in deze lijst|Search a case type|Zoek een zaaktype)/,
			)
			.first()
			.fill(RUN_PREFIX)
		const closedRow = page
			.getByTestId('cn-object-row')
			.filter({ hasText: closed })
		const openRow = page.getByTestId('cn-object-row').filter({ hasText: open })
		await expect(closedRow).toHaveCount(1, { timeout: 30_000 })
		await expect(openRow).toHaveCount(1)

		const from = /^(Valid from|Geldig vanaf)$/i
		const until = /^(Valid until|Geldig tot)/i
		expect(await cellUnder(page, closedRow, from)).toMatch(FIRST_DAY)
		expect(await cellUnder(page, closedRow, until)).toMatch(LAST_DAY)
		expect(await cellUnder(page, openRow, from)).toMatch(FIRST_DAY)
		// No end: the cell names no date.
		expect(await cellUnder(page, openRow, until)).not.toMatch(/\d{4}/)
	})
})
