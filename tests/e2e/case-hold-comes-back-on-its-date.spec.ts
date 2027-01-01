/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-LIFE-15 from the working list: a hold parks a case until a date, and
 * on that date the case is back. Nobody has to take it off hold.
 *
 * Two cases in one search: one held until yesterday, one held until next
 * week. Both stay in the list (a hold never hides work), the one whose date
 * has passed reads as an ordinary case again, and the one still parked
 * carries the On hold marker. The second row is what proves the marker is
 * drawn at all, so the first row's missing marker means "back", not "never
 * drawn".
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const SEARCH = `${RUN_PREFIX} aangehouden`
const BACK = `${SEARCH} terug`
const PARKED = `${SEARCH} geparkeerd`

let api: APIRequestContext
let token: string

/**
 * A date some days from today, as YYYY-MM-DD.
 *
 * @param days Days from today, negative for the past.
 * @return The date.
 */
function dayFromToday(days: number): string {
	const date = new Date()
	date.setDate(date.getDate() + days)
	return date.toISOString().slice(0, 10)
}

test.describe('a held case comes back on its date', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseTypeId = (await ensureCaseType(api, token)).id
		const held = async (title: string, until: string) => {
			const id = objectId(
				await seedCase(api, token, {
					title,
					caseType: caseTypeId,
					assignee: 'admin',
				}),
			)
			await updateObject(api, token, 'case', id, {
				heldUntil: until,
				holdReason: 'Wacht op de aanvrager',
			})
			expect(
				String((await showObject(api, 'case', id)).heldUntil ?? '').slice(
					0,
					10,
				),
			).toBe(until)
		}
		await held(BACK, dayFromToday(-1))
		await held(PARKED, dayFromToday(7))
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['case'])
		await api.dispose()
	})

	// @e2e case-management::it-comes-back-on-its-date
	test('a case held until yesterday is in the list as an ordinary case again', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const box = page.getByPlaceholder(/^(Search by case|Zoek op zaak)/).first()
		await box.fill(SEARCH)
		await box.press('Enter')

		const back = page.getByRole('row', { name: new RegExp(BACK) })
		const parked = page.getByRole('row', { name: new RegExp(PARKED) })
		await expect(back).toHaveCount(1, PAGE_LOAD)
		await expect(parked).toHaveCount(1, PAGE_LOAD)

		// Still parked: the marker is drawn, with its word.
		await expect(parked.getByTestId('cn-row-indicator-held')).toBeVisible()
		await expect(parked.getByTestId('cn-row-indicator-held')).toContainText(
			/On hold|Aangehouden|In de wacht/i,
		)
		// Its date has passed: the case is back, no marker.
		await expect(back.getByTestId('cn-row-indicator-held')).toHaveCount(0)
	})
})
