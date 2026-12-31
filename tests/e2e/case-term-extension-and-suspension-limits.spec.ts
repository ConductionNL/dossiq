/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-16 and REQ-CM-17 on the case page: what the one lifecycle menu
 * (header action `case-lifecycle-menu`) offers a handler when the case type
 * allows extending or suspending the term, and what it refuses when the case
 * type does not, or when the one extension a case gets is used up.
 *
 * Two throwaway case types from `seedStateMachine`: one that allows one
 * 28-day extension (`maxExtensions: 1`) and suspension, one that allows
 * neither. The cases start with a
 * planned end date on a Wednesday that is not a public holiday, so the
 * Algemene termijnenwet shift (a term ending on a Saturday, Sunday or holiday
 * runs to the next working day) cannot move the expected date.
 *
 * Every locator is a test id or the act's radio value; the only text read is
 * the refusal sentence, matched in English and Dutch. The sentences are
 * matched on their own words, never on "extend" or "suspend": those are in the
 * act's title on the same row and would pass with no refusal drawn at all.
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
	updateObject,
} from './helpers/fixtures.ts'
import {
	caseActOption,
	caseActReason,
	clickHeaderAction,
	dismissSupportDialog,
	PAGE_LOAD,
} from './helpers/nav.ts'

/** A day in milliseconds. */
const DAY = 24 * 60 * 60 * 1000

/** The extension period the allowing case type declares, in days. */
const EXTENSION_DAYS = 28

/** Fixed-date Dutch public holidays (month-day) a Wednesday can fall on. */
const FIXED_HOLIDAYS = ['01-01', '04-27', '05-05', '12-25', '12-26']

let api: APIRequestContext
let token = ''
const ids = { allowed: '', forbidden: '' }
let startEnd = ''

/**
 * A `YYYY-MM-DD` date in UTC.
 *
 * @param ms Milliseconds since the epoch.
 */
function iso(ms: number): string {
	return new Date(ms).toISOString().slice(0, 10)
}

/**
 * The first Wednesday at least 40 days ahead whose date and whose date
 * `EXTENSION_DAYS` later are both off the fixed-date holidays.
 */
function quietWednesday(): string {
	let t =
		Date.UTC(
			new Date().getUTCFullYear(),
			new Date().getUTCMonth(),
			new Date().getUTCDate(),
		)
		+ 40 * DAY
	while (
		new Date(t).getUTCDay() !== 3
		|| FIXED_HOLIDAYS.includes(iso(t).slice(5))
		|| FIXED_HOLIDAYS.includes(iso(t + EXTENSION_DAYS * DAY).slice(5))
	) {
		t += DAY
	}
	return iso(t)
}

/**
 * Open a case and its lifecycle menu.
 *
 * @param page The page.
 * @param id   The case.
 */
async function openMenu(page: Page, id: string): Promise<void> {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
	await expect(page.getByTestId('case-acts-list')).toBeVisible({ timeout: 25_000 })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	startEnd = quietWednesday()

	const allowing = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', allowing.caseTypeId, {
		extensionAllowed: true,
		extensionPeriod: `P${EXTENSION_DAYS}D`,
		// CM-16c's "one extension" is the case type's own number since
		// term-extension-limit: an empty `maxExtensions` bounds the count only
		// by the term's rule, so the type states the single extension here.
		maxExtensions: 1,
		suspensionAllowed: true,
	})
	const forbidding = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', forbidding.caseTypeId, {
		extensionAllowed: false,
		suspensionAllowed: false,
	})

	for (const [key, machine] of [
		['allowed', allowing],
		['forbidden', forbidding],
	] as const) {
		const created = await seedCase(api, token, {
			title: `${RUN_PREFIX} Termijn ${key}`,
			caseType: machine.caseTypeId,
			description: 'Seeded for the term limits e2e.',
		})
		ids[key] = objectId(created)
		await updateObject(api, token, 'case', ids[key], {
			status: machine.statusInProgress,
			plannedEndDate: startEnd,
		})
	}
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-16, REQ-CM-17: extending and suspending the term from the case page', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-16b-reject-extension-when-not-allowed
	// @e2e case-management::cm-17c-reject-suspension-when-not-allowed
	test('a case type that allows neither offers Extend and Suspend disabled, each with its reason', async ({
		page,
	}) => {
		await openMenu(page, ids.forbidden)

		await expect(caseActOption(page, 'extend')).toBeDisabled()
		await expect(caseActReason(page, 'extend')).toContainText(
			/does not allow an extension|staat verlengen niet toe/i,
		)
		await expect(caseActOption(page, 'suspend')).toBeDisabled()
		await expect(caseActReason(page, 'suspend')).toContainText(
			/does not allow suspension|staat opschorten niet toe/i,
		)

		// And nothing moved: the refusal is drawn before the click, not after.
		const stored = await showObject(api, 'case', ids.forbidden)
		expect(String(stored.plannedEndDate ?? '').slice(0, 10)).toBe(startEnd)
		expect(Number(stored.extensionCount ?? 0)).toBe(0)
	})

	// @e2e case-management::cm-16a-extend-deadline-when-allowed
	// @e2e case-management::cm-16c-extension-limit-single-extension
	test('extending moves the end date by the declared period once, and the second extension is refused', async ({
		page,
	}) => {
		await openMenu(page, ids.allowed)
		await expect(caseActOption(page, 'extend')).toBeEnabled()
		await caseActReason(page, 'extend').click()

		const dialog = page.getByTestId('case-acts-dialog')
		await expect(page.getByTestId('case-acts-confirm')).toBeDisabled()
		await dialog
			.getByTestId('case-act-reason-input')
			.fill(`${RUN_PREFIX} wachten op advies`)
		await page.getByTestId('case-acts-confirm').click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		const expected = iso(
			Date.parse(`${startEnd}T00:00:00Z`) + EXTENSION_DAYS * DAY,
		)
		await expect
			.poll(
				async () =>
					String(
						(await showObject(api, 'case', ids.allowed)).plannedEndDate
							?? '',
					).slice(0, 10),
				{
					timeout: 25_000,
					message: `the end date moves from ${startEnd} by ${EXTENSION_DAYS} days`,
				},
			)
			.toBe(expected)
		const after = await showObject(api, 'case', ids.allowed)
		expect(Number(after.extensionCount ?? 0)).toBe(1)

		// The second extension: offered, but disabled with the reason.
		await openMenu(page, ids.allowed)
		await expect(caseActOption(page, 'extend')).toBeDisabled()
		await expect(caseActReason(page, 'extend')).toContainText(
			/already extended as often as its case type allows|al zo vaak verlengd/i,
		)
	})
})
