/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-11 (CM-11b): a case without tasks says so on its Tasks tab, and
 * still offers New task. Drives the simple layout's Tasks tab (board
 * DqCaseTasks, card `case-tasks-card` in src/menu-layout.simple.json): the
 * empty text stands where the task table would be, and New task opens its
 * form in the card.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

let api: APIRequestContext
let token = ''
let caseId = ''
let menuBefore = ''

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

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Zaak zonder taken`,
			caseType: caseTypeId,
			assignee: 'admin',
		}),
	)
	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-11: the Tasks tab of a case without tasks', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-11b-no-tasks
	test('says there are no tasks, and New task still opens its form', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await openCaseTab(page, /^Tasks\b/)

		const card = page
			.locator('.cn-widget-wrapper')
			.filter({ hasText: 'Tasks on this case' })
			.first()
		await expect(card).toBeVisible({ timeout: 60_000 })
		// The table variant draws its empty text as a plain paragraph, without
		// the test id the focus variant gives it.
		await expect(card.locator('.cn-tasks-widget__empty')).toHaveText(
			/No tasks for this case yet/,
			{ timeout: 30_000 },
		)
		await expect(card.getByTestId('cn-tasks-widget-table')).toHaveCount(0)

		// New task stands in the card header (board DqCaseTasks).
		const create = card.getByRole('button', { name: /^\s*New task\s*$/ }).first()
		await expect(create).toBeVisible()
		await create.click()
		await expect(page.getByTestId('cn-tasks-widget-create-title')).toBeVisible({
			timeout: 30_000,
		})
	})
})
