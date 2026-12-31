/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-06 (CM-06c, CM-06d): the deadline card on the case page counts
 * down to the deadline in the neutral colour while the case is on track, and
 * counts the days past it in the error colour once it is overdue, with the
 * deadline's date under the count.
 *
 * Two cases of one throwaway case type with a 30-day processing time; the
 * start date places one deadline 18 days ahead and the other 5 days behind.
 * The full menu structure (the one ci-seed sets) draws the card as the
 * countdown widget with its own "Deadline" title; the spec pins it for the
 * run and puts the previous structure back afterwards.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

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
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

/** The case type's processing time, so `startDate` places the deadline. */
const PROCESSING_DAYS = 30

let api: APIRequestContext
let token = ''
let menuBefore = ''
const ids = { ahead: '', overdue: '' }

/**
 * A `YYYY-MM-DD` date `offset` days from today, in local time.
 *
 * @param offset Days ahead; negative for the past.
 */
function day(offset: number): string {
	const now = new Date()
	const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() + offset)
	return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

/**
 * The same date as the card writes it under the count ("December 28, 2026").
 *
 * @param page   The page, for the browser's own date formatting.
 * @param offset Days from today.
 */
async function longDate(page: Page, offset: number): Promise<string> {
	return page.evaluate((o) => {
		const now = new Date()
		return new Date(
			now.getFullYear(),
			now.getMonth(),
			now.getDate() + o,
		).toLocaleDateString(undefined, {
			day: 'numeric',
			month: 'long',
			year: 'numeric',
		})
	}, offset)
}

/**
 * Save the app's menu structure.
 *
 * @param value `simple` or `full`.
 */
async function saveMenuStructure(value: string): Promise<void> {
	const saved = await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: value },
	})
	expect(saved.status(), `POST /api/settings menu_structure=${value}`).toBe(200)
}

/**
 * Open a case and return its deadline card.
 *
 * @param page The page.
 * @param id   The case.
 */
async function deadlineCard(page: Page, id: string): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const card = page
		.locator('.cn-countdown-widget')
		.filter({ hasText: /^\s*Deadline/ })
		.first()
	await expect(card).toBeVisible({ timeout: 60_000 })
	return card
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('full')

	const machine = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', machine.caseTypeId, {
		processingDeadline: `P${PROCESSING_DAYS}D`,
	})
	for (const [key, due] of [
		['ahead', 18],
		['overdue', -5],
	] as const) {
		const created = await seedCase(api, token, {
			title: `${RUN_PREFIX} Termijn ${key}`,
			caseType: machine.caseTypeId,
			startDate: day(due - PROCESSING_DAYS),
		})
		ids[key] = objectId(created)
		const stored = await showObject(api, 'case', ids[key])
		expect(
			String(stored.deadline ?? ''),
			`${key}: deadline derived on save`,
		).toBe(day(due))
	}
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'simple' ? 'simple' : 'full')
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-06: the deadline card on the case page', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-06d-deadline-countdown-on-track
	test('a case 18 days from its deadline counts them down in the neutral colour', async ({
		page,
	}) => {
		const card = await deadlineCard(page, ids.ahead)
		await expect(card.locator('.cn-countdown-widget__value')).toHaveText(
			/^\s*18 days (left|remaining)\s*$/,
			{ timeout: 30_000 },
		)
		await expect(card).toHaveClass(/cn-countdown-widget--default/)
		await expect(card).not.toHaveClass(/cn-countdown-widget--(error|warning)/)
		await expect(card.getByTestId('cn-countdown-sub')).toHaveText(
			await longDate(page, 18),
		)
	})

	// @e2e case-management::cm-06c-deadline-countdown-overdue
	test('a case 5 days past its deadline reads "5 days overdue" in the error colour', async ({
		page,
	}) => {
		const card = await deadlineCard(page, ids.overdue)
		await expect(card.locator('.cn-countdown-widget__value')).toHaveText(
			/^\s*5 days overdue\s*$/i,
			{ timeout: 30_000 },
		)
		await expect(card).toHaveClass(/cn-countdown-widget--error/)
		await expect(card.locator('.cn-countdown-widget__value')).toHaveAttribute(
			'style',
			/--color-error/,
		)
		await expect(card.getByTestId('cn-countdown-sub')).toHaveText(
			await longDate(page, -5),
		)
	})
})
