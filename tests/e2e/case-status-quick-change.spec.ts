/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-05: a handler changes a case's status from its row on the Cases
 * list, without opening the case.
 *
 * The Status cell carries a menu (`case-status-quick`, CaseStatusQuickChange):
 * opening it asks the engine which statuses this case can move to, lists the
 * current status first and ticked, greys a status a guard holds with the
 * guard's own sentence, asks for the result first on a closing move, and
 * posts the transition. Each test drives that menu on one of this run's own
 * cases and asserts the outcome on screen first, then in the store, so a menu
 * that only looked right cannot pass.
 *
 * The throwaway state machine (seedStateMachine) is
 *   Ontvangen -> In behandeling (no guard)
 *   In behandeling -> Afgehandeld (final; guard: requiredField description)
 * and a status of ANOTHER case type is seeded beside it, so a menu that
 * offered every status it could find would show it.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	getTransitionHistory,
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASES_URL = `/apps/${REGISTER}/cases`

let api: APIRequestContext
let token = ''
let sm: StateMachine
let foreign: StateMachine
let granted = ''
let refused = ''
let foreignResult = ''
const names = { received: '', inProgress: '', done: '', foreignInProgress: '' }
/** Cases closed for destruction: their retention holds them until teardown lifts it. */
const closed: string[] = []

const GRANTED = `${RUN_PREFIX} Snel verleend`
const REFUSED = `${RUN_PREFIX} Snel geweigerd`
const FOREIGN_RESULT = `${RUN_PREFIX} Uitslag elders`

/**
 * Open the Cases list narrowed to one title and return that case's row.
 *
 * @param page  The page.
 * @param title The case title.
 */
async function openRow(page: Page, title: string): Promise<Locator> {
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
	await box.fill(title)
	const row = page
		.getByTestId('cn-object-list-table')
		.getByTestId('cn-object-row')
		.filter({ hasText: title })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	return row
}

/**
 * Open the row's status menu and wait until the engine answered.
 *
 * @param page The page.
 * @param row  The case row.
 */
async function openMenu(page: Page, row: Locator): Promise<Locator> {
	await row
		.getByTestId('case-status-quick')
		.getByRole('button', { name: 'Change the status of this case' })
		.click()
	const menu = page.getByRole('menu').last()
	await expect(menu).toBeVisible({ timeout: 15_000 })
	await expect(menu.getByTestId('case-status-quick-loading')).toHaveCount(0, {
		timeout: 30_000,
	})
	return menu
}

/**
 * Seed a case of the machine's type and return its id.
 *
 * @param title  Its title (already run-prefixed).
 * @param fields Extra fields (status, description).
 */
async function seed(
	title: string,
	fields: Record<string, unknown> = {},
): Promise<string> {
	return objectId(
		await seedCase(api, token, { title, caseType: sm.caseTypeId, ...fields }),
	)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
	foreign = await seedStateMachine(api, token)
	names.received = String(
		(await showObject(api, 'statusType', sm.statusReceived)).name,
	)
	names.inProgress = String(
		(await showObject(api, 'statusType', sm.statusInProgress)).name,
	)
	names.done = String((await showObject(api, 'statusType', sm.statusDone)).name)
	// Both machines name their statuses alike; tell the foreign one apart.
	names.foreignInProgress = `${RUN_PREFIX} Elders in behandeling`
	await updateObject(api, token, 'statusType', foreign.statusInProgress, {
		name: names.foreignInProgress,
	})

	granted = objectId(
		await createObject(api, token, 'resultType', {
			name: GRANTED,
			caseType: sm.caseTypeId,
			archivalAction: 'blijvend_bewaren',
			archivalPeriod: 'P20Y',
		}),
	)
	refused = objectId(
		await createObject(api, token, 'resultType', {
			name: REFUSED,
			caseType: sm.caseTypeId,
			archivalAction: 'blijvend_bewaren',
			archivalPeriod: 'P20Y',
		}),
	)
	foreignResult = objectId(
		await createObject(api, token, 'resultType', {
			name: FOREIGN_RESULT,
			caseType: foreign.caseTypeId,
			archivalAction: 'blijvend_bewaren',
			archivalPeriod: 'P20Y',
		}),
	)
})

test.afterAll(async () => {
	for (const id of closed) {
		await updateObject(api, token, 'case', id, {
			archiveActionDate: '2000-01-01',
		}).catch(() => undefined)
	}
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-05: quick status change from the Cases list', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-05a-quick-status-change-via-dropdown
	test("the status menu on a row offers only this case type's statuses, the current one ticked", async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Bouwvergunning Keizersgracht 100`
		await seed(title)
		const row = await openRow(page, title)
		await expect(row.getByTestId('case-status-quick')).toContainText(
			names.received,
		)

		const menu = await openMenu(page, row)
		// THEN the current status is listed first, ticked and not pickable.
		const current = menu.getByTestId('case-status-quick-current')
		await expect(current).toContainText(names.received)
		await expect(current).toHaveAttribute('aria-current', 'true')
		await expect(current.getByRole('menuitem')).toBeDisabled()

		// AND the choices are this case type's own next status, nothing else.
		const choices = menu.getByTestId('case-status-quick-choice')
		await expect(choices).toHaveCount(1)
		await expect(choices.first()).toContainText(names.inProgress)
		await expect(menu).not.toContainText(names.foreignInProgress)
	})

	// @e2e case-management::cm-05b-quick-status-change-succeeds
	test('picking a status moves the case, the row updates in place and the move is recorded', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Zaak 2026-042`
		const id = await seed(title)
		const row = await openRow(page, title)
		// A marker on the window: a full page reload would drop it.
		await page.evaluate(() => {
			;(window as any).__dqNoReload = true
		})

		const menu = await openMenu(page, row)
		await menu
			.getByTestId('case-status-quick-choice')
			.filter({ hasText: names.inProgress })
			.click()

		// THEN the row reads the new status, without a reload.
		await expect(
			page.getByText(`Status changed to ${names.inProgress}.`, {
				exact: true,
			}),
		).toBeVisible({ timeout: 20_000 })
		await expect(row.getByTestId('case-status-quick')).toContainText(
			names.inProgress,
			{ timeout: 20_000 },
		)
		await expect(row.getByTestId('case-status-quick')).not.toContainText(
			names.received,
		)
		expect(
			await page.evaluate(() => (window as any).__dqNoReload === true),
		).toBe(true)

		// AND the store holds it, with the move in the case's history.
		expect((await showObject(api, 'case', id)).status).toBe(sm.statusInProgress)
		const history = await getTransitionHistory(api, token, id)
		expect(history.status).toBe(200)
		expect(JSON.stringify(history.body)).toContain(sm.statusInProgress)

		// AND OpenRegister's audit trail of the case records the status update.
		const trail = await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/case/${id}/audit-trails`,
			{ headers: { requesttoken: token, 'OCS-APIRequest': 'true' } },
		)
		expect(trail.status()).toBe(200)
		const rows = JSON.stringify(await trail.json())
		expect(rows).toContain('update')
		expect(rows).toContain(sm.statusInProgress)
	})

	// @e2e case-management::cm-05c-quick-status-change-blocked-by-missing-properties
	test('a status a required field holds is greyed with the reason, and the case stays put', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Zonder omschrijving`
		const id = await seed(title, { status: sm.statusInProgress })
		const row = await openRow(page, title)
		const menu = await openMenu(page, row)

		// THEN the final status is listed but cannot be picked, and says why.
		const blocked = menu
			.getByTestId('case-status-quick-choice')
			.filter({ hasText: names.done })
		await expect(blocked).toHaveCount(1)
		await expect(blocked.getByRole('menuitem')).toBeDisabled()
		await expect(blocked).toContainText('Required field missing: description')

		// AND nothing moved.
		await page.keyboard.press('Escape')
		await expect(row.getByTestId('case-status-quick')).toContainText(
			names.inProgress,
		)
		expect((await showObject(api, 'case', id)).status).toBe(sm.statusInProgress)
	})

	// @e2e case-management::cm-05d-quick-status-change-to-final-status-prompts-for-result
	test("a move to the final status asks for one of this case type's results first", async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Klaar voor besluit`
		const id = await seed(title, {
			status: sm.statusInProgress,
			description: 'Verbouwing woonhuis',
		})
		const row = await openRow(page, title)
		const menu = await openMenu(page, row)
		await menu
			.getByTestId('case-status-quick-choice')
			.filter({ hasText: names.done })
			.click()

		// THEN the menu asks for the result before it moves anything.
		await expect(menu.getByText('Close with which result?')).toBeVisible()
		const results = menu.getByTestId('case-status-quick-result')
		await expect(results).toHaveCount(2)
		await expect(results.filter({ hasText: GRANTED })).toHaveCount(1)
		await expect(results.filter({ hasText: REFUSED })).toHaveCount(1)
		await expect(menu).not.toContainText(FOREIGN_RESULT)
		expect((await showObject(api, 'case', id)).status).toBe(sm.statusInProgress)

		// AND the picked result closes the case with it.
		await results.filter({ hasText: GRANTED }).click()
		closed.push(id)
		await expect(
			page.getByText(`Status changed to ${names.done}.`, { exact: true }),
		).toBeVisible({ timeout: 20_000 })
		// The list shows open cases, so the closed case leaves it in place.
		await expect(row).toHaveCount(0, { timeout: 20_000 })
		await expect
			.poll(async () => (await showObject(api, 'case', id)).status, {
				timeout: 20_000,
			})
			.toBe(sm.statusDone)
		const stored = await listObjects(api, 'result', { case: id })
		expect(JSON.stringify(stored)).toContain(granted)
		expect(JSON.stringify(stored)).not.toContain(refused)
		expect(JSON.stringify(stored)).not.toContain(foreignResult)
	})
})
