/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Permit procedure deadlines (vth-module REQ-VTH-07): a case's deadline is its
 * start date plus its case type's processing deadline, and the deadline card
 * on the case page shows it. A reguliere procedure is 8 weeks, an uitgebreide
 * 26; both start on 1 March 2026 as the scenario does.
 *
 * The case schema computes `deadline` declaratively (startDate plus
 * `@ref.caseType.processingDeadline`), so the case is seeded with its start
 * date and the page is read; nothing here writes the deadline itself.
 *
 * @spec openspec/specs/vth-module/spec.md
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

let api: APIRequestContext
let token = ''
let menuBefore = ''
const ids = { regulier: '', uitgebreid: '' }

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
	const card = page.getByRole('region', { name: /^(Deadline|Termijn)$/ })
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
	await saveMenuStructure('simple')

	for (const [key, term] of [
		['regulier', 'P8W'],
		['uitgebreid', 'P26W'],
	] as const) {
		const machine = await seedStateMachine(api, token)
		await updateObject(api, token, 'caseType', machine.caseTypeId, {
			processingDeadline: term,
		})
		const created = await seedCase(api, token, {
			title: `${RUN_PREFIX} Omgevingsvergunning ${key}`,
			caseType: machine.caseTypeId,
			status: machine.statusInProgress,
			startDate: '2026-03-01',
		})
		ids[key] = objectId(created)
	}
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-VTH-07: the procedure sets the case deadline', () => {
	test.setTimeout(180_000)

	// @e2e vth-module::reguliere-procedure-deadline
	test('a reguliere procedure started on 1 March 2026 is due 26 April 2026, on the deadline card', async ({
		page,
	}) => {
		const stored = await showObject(api, 'case', ids.regulier)
		expect(String(stored.deadline ?? '')).toMatch(/^2026-04-26/)

		const card = await deadlineCard(page, ids.regulier)
		await expect(card).toContainText(
			/26 (April|april|apr\.?) 2026|April 26, 2026|Apr 26, 2026/,
		)
	})

	// @e2e vth-module::uitgebreide-procedure-deadline
	test('an uitgebreide procedure started on 1 March 2026 is due 26 weeks later, 30 August 2026', async ({
		page,
	}) => {
		const stored = await showObject(api, 'case', ids.uitgebreid)
		expect(String(stored.deadline ?? '')).toMatch(/^2026-08-30/)

		const card = await deadlineCard(page, ids.uitgebreid)
		await expect(card).toContainText(
			/30 (August|augustus|aug\.?) 2026|August 30, 2026|Aug 30, 2026/,
		)
	})
})
