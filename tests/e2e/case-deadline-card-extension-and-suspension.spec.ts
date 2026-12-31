/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-06 (CM-06e, CM-06f) and REQ-CM-17 (CM-17a, CM-17b) on the case page's
 * deadline card.
 *
 * - The card says whether the case type allows an extension, and by how much,
 *   and offers Extend only when it does. The case carries its case type's
 *   `extensionAllowed` and `extensionPeriod` from every save, so the card reads
 *   both from the case itself.
 * - The card's Suspend deadline opens the lifecycle dialog on its suspend act.
 *   Once confirmed with a reason, the Terms tab draws the statutory clock as
 *   suspended and the History tab carries the suspension, its reason and who
 *   did it. Resuming from the lifecycle menu takes the suspension off the
 *   clock, keeps the remaining term, and writes its own entry by the handler
 *   that names the days suspended and the handler's resume reason (CM-17b).
 *
 * Two throwaway case types from `seedStateMachine`: one that allows a 28-day
 * extension and suspension, one that allows neither. The simple menu
 * structure draws the deadline card with its Extension fact; the spec pins it
 * for the run and puts the previous structure back afterwards.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseSidebar, openCaseTab } from './helpers/case-panels.ts'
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
	updateObject,
} from './helpers/fixtures.ts'
import {
	caseActOption,
	clickHeaderAction,
	dismissSupportDialog,
	PAGE_LOAD,
} from './helpers/nav.ts'

const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

/** The extension period the allowing case type declares, in days. */
const EXTENSION_DAYS = 28

let api: APIRequestContext
let token = ''
let menuBefore = ''
const ids = { allowed: '', forbidden: '', suspend: '' }
/** The statutory clock's end date, as the Terms tab prints it. */
let clockEnd = ''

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
	// The simple structure draws the deadline as the first card of the side
	// column, a region named by its own heading (board DqCase, Termijn).
	const card = page.getByRole('region', { name: /^(Deadline|Termijn)$/ })
	await expect(card).toBeVisible({ timeout: 60_000 })
	return card
}

/**
 * The value of the deadline card's Extension fact: the definition drawn right
 * after the Extension term.
 *
 * @param card The deadline card.
 */
function extensionFact(card: Locator): Locator {
	return card
		.locator('dt', { hasText: /^\s*(Extension|Verlenging)\s*$/ })
		.locator('xpath=following-sibling::dd[1]')
}

/**
 * Open the case's Terms tab (in the sidebar) and return the statutory row.
 *
 * @param page The page, on the case.
 */
async function statutoryClock(page: Page): Promise<Locator> {
	await (
		await openCaseSidebar(page)
	)
		.getByRole('tab', { name: /^(Terms|Termijnen)$/i })
		.click()
	await expect(page.getByTestId('case-terms-tab')).toBeVisible(PAGE_LOAD)
	const row = page.getByTestId('case-terms-row-statutory')
	await expect(row).toBeVisible(PAGE_LOAD)
	return row
}

/**
 * Open the History tab of a case and return the timeline list.
 *
 * @param page The page.
 * @param id   The case.
 */
async function history(page: Page, id: string): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await openCaseTab(page, /^(History|Historie)\b/)
	const list = page.locator(
		'[data-testid="cn-timeline-manage"]:not(.cn-timeline-manage--composer-only)',
	)
	await expect(list).toBeVisible(PAGE_LOAD)
	return list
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
	await saveMenuStructure('simple')

	const allowing = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', allowing.caseTypeId, {
		processingDeadline: 'P56D',
		extensionAllowed: true,
		extensionPeriod: `P${EXTENSION_DAYS}D`,
		suspensionAllowed: true,
	})
	const forbidding = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', forbidding.caseTypeId, {
		processingDeadline: 'P56D',
		extensionAllowed: false,
		suspensionAllowed: false,
	})

	for (const [key, machine] of [
		['allowed', allowing],
		['forbidden', forbidding],
		['suspend', allowing],
	] as const) {
		const created = await seedCase(api, token, {
			title: `${RUN_PREFIX} Termijnkaart ${key}`,
			caseType: machine.caseTypeId,
			description: 'Seeded for the deadline card e2e.',
			status: machine.statusInProgress,
		})
		ids[key] = objectId(created)
	}

	// The statutory clock the suspension stops. A case type with only a
	// processingDeadline binds no term instance of its own, so the Terms tab
	// would say no clock is running and the suspend act would have nothing to
	// pause; the clock is this spec's fixture.
	const today = new Date()
	const end = new Date(today.getFullYear(), today.getMonth(), today.getDate() + 56)
	const ymd = (d: Date): string =>
		`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
	clockEnd = ymd(end)
	await createObject(api, token, 'deadlineInstance', {
		case: ids.suspend,
		kind: 'statutory',
		status: 'lopend',
		startDate: `${ymd(today)}T09:00:00+00:00`,
		endDateCalculated: ymd(end),
		endDateCurrent: ymd(end),
	})
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-06: the deadline card says whether the term may be extended', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-06e-extension-button-visibility
	test('a case type that allows a 28-day extension: the card says so and offers Extend', async ({
		page,
	}) => {
		const stored = await showObject(api, 'case', ids.allowed)
		expect(
			stored.extensionAllowed,
			"the case carries its case type's extensionAllowed",
		).toBe(true)

		const card = await deadlineCard(page, ids.allowed)
		// P28D in words: the card's termDuration formatter writes a whole
		// number of weeks as weeks, so 28 days reads "4 weeks".
		await expect(extensionFact(card)).toHaveText(
			/^\s*(Allowed|Toegestaan) \(\+(28 days|4 weeks|28 dagen|4 weken)\)\s*$/i,
		)
		const extend = card.getByRole('button', { name: /^(Extend|Verlengen)$/ })
		await expect(extend).toBeVisible()

		// And Extend opens the lifecycle dialog straight on the extend act.
		await extend.click()
		await expect(
			page.getByRole('dialog', { name: /^(Extend term|Termijn verlengen)$/ }),
		).toBeVisible({ timeout: 25_000 })
	})

	// @e2e case-management::cm-06f-extension-button-hidden-when-not-allowed
	test('a case type that allows none: the card says Not allowed and offers no Extend', async ({
		page,
	}) => {
		const card = await deadlineCard(page, ids.forbidden)
		await expect(extensionFact(card)).toHaveText(
			/^\s*(Not allowed|Niet toegestaan)\s*$/i,
		)
		await expect(
			card.getByRole('button', { name: /^(Extend|Verlengen)$/ }),
		).toHaveCount(0)
	})
})

test.describe('REQ-CM-17: suspending and resuming the term from the case page', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	const suspendReason = `${RUN_PREFIX} wachten op aanvullende gegevens`
	const resumeReason = `${RUN_PREFIX} gegevens ontvangen`

	// @e2e case-management::cm-17a-suspend-a-case
	test('Suspend deadline with a reason stops the statutory clock and records who and why', async ({
		page,
	}) => {
		const card = await deadlineCard(page, ids.suspend)
		await card
			.getByRole('button', { name: /^(Suspend deadline|Termijn opschorten)$/ })
			.click()

		const dialog = page.getByTestId('case-acts-dialog')
		await expect(dialog).toBeVisible({ timeout: 25_000 })
		await expect(page.getByTestId('case-acts-confirm')).toBeDisabled()
		await dialog.getByTestId('case-act-reason-input').fill(suspendReason)
		await page.getByTestId('case-acts-confirm').click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		// The clock: suspended.
		await page.reload(PAGE_LOAD)
		await dismissSupportDialog(page)
		const clock = await statutoryClock(page)
		await expect(clock.getByTestId('case-terms-pause-statutory')).toHaveText(
			/Suspended|Opgeschort/i,
		)

		// The record: the suspension, its reason and who suspended.
		const list = await history(page, ids.suspend)
		const entry = list
			.getByTestId('cn-timeline-entry')
			.filter({ hasText: 'wachten op aanvullende gegevens' })
		await expect(entry.first()).toBeVisible(PAGE_LOAD)
		await expect(
			entry.first().locator('.cn-timeline-manage__author'),
		).toHaveText(process.env.ADMIN_USER ?? 'admin')
	})

	// @e2e case-management::cm-17b-resume-a-suspended-case
	test('Resume from the lifecycle menu takes the suspension off the clock and records it', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${ids.suspend}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
		await expect(page.getByTestId('case-acts-list')).toBeVisible({
			timeout: 25_000,
		})
		await expect(caseActOption(page, 'suspend')).toBeDisabled()
		const resume = caseActOption(page, 'resume')
		await expect(resume).toBeEnabled()
		await resume.click()

		const dialog = page.getByTestId('case-acts-dialog')
		await dialog.getByTestId('case-act-reason-input').fill(resumeReason)
		await page.getByTestId('case-acts-confirm').click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		await page.reload(PAGE_LOAD)
		await dismissSupportDialog(page)
		const clock = await statutoryClock(page)
		await expect(clock.getByTestId('case-terms-pause-statutory')).toHaveCount(0)
		// Resumed the same day it was suspended: the remaining term is what it
		// was, so the recalculated end is the end the clock had before.
		await expect(clock.locator('td').nth(1)).toHaveText(clockEnd)

		// The record: the end of the suspension, by whom, newest first and
		// above the suspension it ends.
		const list = await history(page, ids.suspend)
		const entries = list.getByTestId('cn-timeline-entry')
		const resumed = entries.filter({
			hasText:
				/deadline runs again after 0 days suspended|termijn hervat na 0 dagen opschorting/i,
		})
		await expect(resumed).toHaveCount(1, PAGE_LOAD)
		await expect(resumed).toContainText(resumeReason)
		await expect(resumed.locator('.cn-timeline-manage__author')).toHaveText(
			process.env.ADMIN_USER ?? 'admin',
		)
		await expect(entries.first()).toContainText(
			/deadline runs again|termijn hervat/i,
		)
		await expect(entries.nth(1)).toContainText('wachten op aanvullende gegevens')
	})
})
