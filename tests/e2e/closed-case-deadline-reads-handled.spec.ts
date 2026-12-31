/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case page counts no days overdue on a closed case (case-management,
 * "The case page shows words, not raw values"): the Deadline tile of a case at
 * its final status, whose deadline passed 24 days ago, reads "Afgehandeld" to a
 * Dutch handler and never "24 dagen te laat". An open case with the same
 * deadline is the control: its tile does count the days.
 *
 * The admin account reads Dutch for the run and gets its language back after.
 *
 * @e2e case-management::a-closed-case-past-its-deadline
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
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

const USER_API = '/ocs/v2.php/cloud/users'
const TERM_DAYS = 10

let api: APIRequestContext
let token = ''
let sm: StateMachine
let languageBefore = ''
const ids = { open: '', closed: '' }

/** The date `days` days before today, as YYYY-MM-DD. */
function daysAgo(days: number): string {
	const date = new Date(Date.now() - days * 86_400_000)
	return date.toISOString().slice(0, 10)
}

/**
 * Set the signed-in account's language.
 *
 * @param value A Nextcloud language code ('nl', 'en').
 */
async function setLanguage(value: string): Promise<void> {
	const res = await api.put(`${USER_API}/admin?format=json`, {
		headers: { 'OCS-APIRequest': 'true', requesttoken: token },
		form: { key: 'language', value },
	})
	expect(
		res.ok(),
		`PUT ${USER_API}/admin language=${value} -> ${res.status()}`,
	).toBeTruthy()
}

/**
 * PATCH one object of the register.
 *
 * @param schema The schema.
 * @param id     The object.
 * @param data   The fields to change.
 */
async function patch(
	schema: string,
	id: string,
	data: Record<string, unknown>,
): Promise<void> {
	const res = await api.patch(
		`/index.php/apps/openregister/api/objects/${REGISTER}/${schema}/${id}`,
		{
			headers: {
				requesttoken: token,
				'Content-Type': 'application/json',
				'OCS-APIREQUEST': 'true',
			},
			data,
		},
	)
	expect(
		res.ok(),
		`PATCH ${schema} ${id} -> ${res.status()} ${await res.text()}`,
	).toBeTruthy()
}

/**
 * Open a case and return its Deadline tile.
 *
 * @param page The page.
 * @param id   The case.
 */
async function deadlineTile(page: Page, id: string): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const tile = page.getByRole('region', { name: 'Termijn', exact: true }).first()
	await expect(tile).toBeVisible({ timeout: 60_000 })
	return tile
}

test.describe('a closed case past its deadline', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const me = await api.get(`${USER_API}/admin?format=json`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(me.ok()).toBeTruthy()
		languageBefore = String((await me.json())?.ocs?.data?.language ?? '')
		await setLanguage('nl')

		sm = await seedStateMachine(api, token)
		// The deadline is computed: startDate + the case type's processing
		// deadline. Ten days of term and a start 34 days back put it 24 days ago.
		await patch('caseType', sm.caseTypeId, {
			processingDeadline: `P${TERM_DAYS}D`,
		})
		const result = objectId(
			await createObject(api, token, 'resultType', {
				name: `${RUN_PREFIX} Verleend`,
				caseType: sm.caseTypeId,
				archivalAction: 'blijvend_bewaren',
				archivalPeriod: 'P20Y',
			}),
		)
		ids.open = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Termijn verstreken open`,
				caseType: sm.caseTypeId,
				assignee: 'admin',
				startDate: daysAgo(24 + TERM_DAYS),
				status: sm.statusInProgress,
			}),
		)
		ids.closed = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Termijn verstreken gesloten`,
				caseType: sm.caseTypeId,
				assignee: 'admin',
				startDate: daysAgo(24 + TERM_DAYS),
				status: sm.statusDone,
				resultTypeId: result,
			}),
		)
		const deadline = daysAgo(24)

		const closed = await showObject(api, 'case', ids.closed)
		expect(closed.isFinalStatus).toBe(true)
		expect(String(closed.deadline ?? '')).toContain(deadline)
		expect(
			String((await showObject(api, 'case', ids.open)).deadline ?? ''),
		).toContain(deadline)
	})

	test.afterAll(async () => {
		await setLanguage(languageBefore !== '' ? languageBefore : 'en')
		await cleanupRunObjects(api, token)
		await api?.dispose()
	})

	test("the open case's tile counts the days it is late (control)", async ({
		page,
	}) => {
		const tile = await deadlineTile(page, ids.open)
		await expect(tile).toContainText(/te laat/, { timeout: 30_000 })
	})

	// @e2e case-management::a-closed-case-past-its-deadline
	test('the closed case\'s tile reads "Afgehandeld" and counts no days late', async ({
		page,
	}) => {
		const tile = await deadlineTile(page, ids.closed)
		await expect(tile).toContainText('Afgehandeld', { timeout: 30_000 })
		await expect(tile).not.toContainText(/te laat/)
	})
})
