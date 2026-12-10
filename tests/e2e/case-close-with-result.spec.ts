/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-14 and REQ-CM-15: a handler closes a case by clicking its final
 * stage, picks the result there, and the case comes back closed.
 *
 * The gesture is the case page's own: the Timeline (`cn-stages-widget`) draws
 * every status of the case type, and a click on the final one opens the
 * shared transition dialog, which asks for the result as a required input
 * before it posts. The picker is filled from the case type's own result types
 * (CaseResultWriter::resultTypeChoices), so a result type of ANOTHER case type
 * must not be offered; this file seeds one to prove that.
 *
 * Every outcome is read on screen first and then over the API, so a page that
 * only looked closed cannot pass:
 * - the case is on the final stage and every other stage is disabled (no move
 *   out of a terminal status without reopening it);
 * - `endDate` is today;
 * - a Result row exists, linked to the case, pointing at the picked result
 *   type;
 * - the case carries the archival nomination the result type prescribes.
 *
 * The status-transition-engine scenarios for the same dialog live in
 * case-lifecycle-on-the-page.spec.ts; this file is the case-management view
 * of it (end date, closed, the archival rule recorded).
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let sm: StateMachine
let granted = ''
let refused = ''
let foreign = ''

const GRANTED = `${RUN_PREFIX} Vergunning verleend`
const REFUSED = `${RUN_PREFIX} Vergunning geweigerd`
const FOREIGN = `${RUN_PREFIX} Uitslag van een ander zaaktype`

/** Today as the case stores it (Y-m-d), in the server's day. */
function today(): string {
	return new Date().toISOString().slice(0, 10)
}

/**
 * Seed a case of the machine's type in "In behandeling", with the description
 * the closing move's guard asks for, and open it.
 *
 * @param page  The page.
 * @param title The case title, run-prefixed.
 */
async function openCaseInProgress(page: Page, title: string): Promise<string> {
	const id = objectId(await seedCase(api, token, {
		title: `${RUN_PREFIX} ${title}`,
		caseType: sm.caseTypeId,
		status: sm.statusInProgress,
		description: 'Verbouwing woonhuis',
	}))
	await page.goto(`/apps/dossiq/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-stages-widget')).toBeVisible({ timeout: 30_000 })
	return id
}

/**
 * The Timeline row of one status (it carries the state class, aria-current
 * and aria-disabled, and takes the click).
 *
 * @param page     The page.
 * @param statusId The statusType id.
 */
function stageRow(page: Page, statusId: string): Locator {
	return page
		.getByTestId('cn-stages-widget')
		.locator('.cn-timeline-stages__stage')
		.filter({ has: page.getByTestId(`cn-stages-widget-stage-${statusId}`) })
}

/**
 * The shared transition dialog for the final stage: a dialog named
 * `Move to <final status>`.
 *
 * @param page The page.
 */
function transitionDialog(page: Page): Locator {
	return page.getByRole('dialog', { name: `Move to ${RUN_PREFIX} Afgehandeld` })
}

/**
 * The dialog's confirm button, named like the dialog.
 *
 * @param dialog The open dialog.
 */
function confirmButton(dialog: Locator): Locator {
	return dialog.getByRole('button', { name: /^Move to / })
}

/**
 * Open the result picker in the transition dialog and return its options.
 *
 * @param page   The page.
 * @param dialog The open dialog.
 */
async function openResultPicker(page: Page, dialog: Locator): Promise<Locator> {
	await dialog.getByRole('combobox', { name: /^Result/ }).click()
	const options = page.locator('[role="option"]')
	await expect(options.first()).toBeVisible({ timeout: 15_000 })
	return options
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)

	granted = objectId(await createObject(api, token, 'resultType', {
		name: GRANTED,
		caseType: sm.caseTypeId,
		archivalAction: 'blijvend_bewaren',
		archivalPeriod: 'P20Y',
	}))
	refused = objectId(await createObject(api, token, 'resultType', {
		name: REFUSED,
		caseType: sm.caseTypeId,
		archivalAction: 'vernietigen',
		archivalPeriod: 'P10Y',
	}))

	// A result type of a different case type: the picker must not offer it.
	const other = await seedStateMachine(api, token)
	foreign = objectId(await createObject(api, token, 'resultType', {
		name: FOREIGN,
		caseType: other.caseTypeId,
		archivalAction: 'vernietigen',
		archivalPeriod: 'P1Y',
	}))
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-14 / REQ-CM-15: closing a case at its final status', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-15b-result-required-at-final-status
	test('the final stage asks for a result, offers only this case type\'s results and will not close without one', async ({ page }) => {
		const id = await openCaseInProgress(page, 'Sluiten zonder resultaat')
		await stageRow(page, sm.statusDone).click()

		// THEN the system prompts for a result selection.
		const dialog = transitionDialog(page)
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await expect(dialog.getByRole('combobox', { name: /^Result/ })).toBeVisible()
		await expect(confirmButton(dialog)).toBeDisabled()

		// AND the dropdown shows only the result types of this case type.
		const options = await openResultPicker(page, dialog)
		await expect(options.filter({ hasText: GRANTED })).toHaveCount(1)
		await expect(options.filter({ hasText: REFUSED })).toHaveCount(1)
		await expect(options.filter({ hasText: FOREIGN })).toHaveCount(0)
		await page.keyboard.press('Escape')

		// Without a result nothing was posted: the case is still in progress.
		await expect(confirmButton(dialog)).toBeDisabled()
		const still = await showObject(api, 'case', id)
		expect(still.status).toBe(sm.statusInProgress)
		expect(still.endDate ?? null).toBeFalsy()
		expect(still.result ?? null).toBeFalsy()
	})

	// @e2e case-management::cm-14f-status-change-to-final-status-sets-enddate
	// @e2e case-management::cm-15a-record-result-from-case-types-allowed-results-v1
	test('picking a result closes the case today, links the result and records its archival rule', async ({ page }) => {
		const id = await openCaseInProgress(page, 'Sluiten met resultaat')
		await stageRow(page, sm.statusDone).click()

		const dialog = transitionDialog(page)
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		const options = await openResultPicker(page, dialog)
		await options.filter({ hasText: GRANTED }).first().click()
		await expect(confirmButton(dialog)).toBeEnabled()
		await confirmButton(dialog).click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		// THEN, on screen: the case sits on its final stage and no other stage
		// can be chosen (no further status change without reopening).
		await expect(stageRow(page, sm.statusDone)).toHaveAttribute('aria-current', 'step', { timeout: 20_000 })
		for (const target of [sm.statusReceived, sm.statusInProgress]) {
			await expect(stageRow(page, target)).toHaveAttribute('aria-disabled', 'true')
		}

		// A reload draws the same closed case from the server.
		await page.reload(PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(stageRow(page, sm.statusDone)).toHaveAttribute('aria-current', 'step', { timeout: 30_000 })
		await expect(stageRow(page, sm.statusInProgress)).toHaveAttribute('aria-disabled', 'true')

		// AND the case: final status, end date today, a result.
		const closed = await showObject(api, 'case', id)
		expect(closed.status).toBe(sm.statusDone)
		expect(String(closed.endDate ?? '').slice(0, 10)).toBe(today())
		expect(closed.result, 'a closed case carries a result').toBeTruthy()

		// AND the Result object is linked to the case and names the picked type.
		const result = await showObject(api, 'result', String(closed.result))
		expect(String(result.case ?? '')).toBe(id)
		expect(String(result.resultType ?? '')).toBe(granted)
		expect(String(result.resultType ?? '')).not.toBe(refused)
		expect(String(result.resultType ?? '')).not.toBe(foreign)

		// AND the result type's archival rule is recorded on the case:
		// keep permanently, so no destruction date.
		expect(closed.archiveNomination).toBe('blijvend_bewaren')
	})
})
