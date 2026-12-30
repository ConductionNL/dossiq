/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-11 (CM-11a, CM-11c): the Tasks tab of a case with tasks.
 *
 * Five engine tasks hang off one case: two completed, one in progress, two
 * still available. The simple layout's Tasks tab (board DqCaseTasks, card
 * `case-tasks-card`, CnTasksWidget `variant: table`) then shows:
 * - a completion summary under the card title, "3 open, 2 done";
 * - one row per task with its title, its state, its due date where it has
 *   one and its handler where it has one ("Unassigned" otherwise);
 * - the finished rows struck through with a check icon, the active one with
 *   the purple "In progress" state;
 * - New task in the card header.
 * Clicking a task's title opens that task's own page (rowRoute TaskDetail).
 *
 * CM-11b (no tasks) is case-tasks-card-empty.spec.ts.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupFlowTasks,
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	invokeFlowTask,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedFlowTask,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

let api: APIRequestContext
let token = ''
let caseId = ''
let menuBefore = ''
const ids: Record<string, string> = {}
const title = (key: string): string => `${RUN_PREFIX} Taak ${key}`

/** A due date some days out, at noon UTC. */
function dueIn(days: number): string {
	const d = new Date()
	d.setUTCDate(d.getUTCDate() + days)
	d.setUTCHours(12, 0, 0, 0)
	return d.toISOString()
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
 * Open the case's Tasks tab and return the task card.
 *
 * @param page The page.
 */
async function openTasksCard(page: Page): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await openCaseTab(page, /^Tasks\b/)
	const card = page
		.locator('.cn-widget-wrapper')
		.filter({ hasText: 'Tasks on this case' })
		.first()
	await expect(card).toBeVisible({ timeout: 60_000 })
	await expect(card.getByTestId('cn-tasks-widget-table')).toBeVisible({
		timeout: 30_000,
	})
	return card
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(180_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Zaak met taken`,
			caseType: caseTypeId,
			assignee: 'admin',
		}),
	)

	for (const key of ['klaar-1', 'klaar-2']) {
		ids[key] = await seedFlowTask(api, token, {
			title: title(key),
			objectUuid: caseId,
			assignee: 'admin',
		})
		await invokeFlowTask(api, token, ids[key], 'complete')
	}
	ids.bezig = await seedFlowTask(api, token, {
		title: title('bezig'),
		objectUuid: caseId,
		assignee: 'admin',
		state: 'active',
		dueAt: dueIn(10),
	})
	ids['open-1'] = await seedFlowTask(api, token, {
		title: title('open-1'),
		objectUuid: caseId,
		dueAt: dueIn(20),
	})
	ids['open-2'] = await seedFlowTask(api, token, {
		title: title('open-2'),
		objectUuid: caseId,
	})

	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupFlowTasks(api, token)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-11: the Tasks tab of a case with tasks', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-11a-display-tasks-with-completion-count
	// @e2e case-dashboard-view::cdv-03c-quick-task-creation
	test('shows how many are open and done, each task with its state, due date and handler, and New task', async ({
		page,
	}) => {
		const card = await openTasksCard(page)

		// The completion indicator under the title.
		await expect(card).toContainText(/3 open, 2 done/, { timeout: 30_000 })

		const row = (key: string): Locator =>
			card.getByTestId(`cn-tasks-widget-row-${ids[key]}`)
		for (const key of Object.keys(ids)) {
			await expect(row(key)).toBeVisible()
			await expect(row(key)).toContainText(title(key))
		}
		await expect(card.locator('tbody tr')).toHaveCount(5)

		// Completed tasks carry the check and are drawn as done.
		for (const key of ['klaar-1', 'klaar-2']) {
			await expect(row(key)).toHaveAttribute('data-state', 'completed')
			await expect(row(key)).toHaveClass(/cn-tasks-widget__table-row--done/)
			await expect(
				row(key).locator('.cn-tasks-widget__state-icon--done'),
			).toHaveCount(1)
			await expect(row(key)).toContainText('Done')
		}

		// The active one stands apart: its own state, not done, no check.
		await expect(row('bezig')).toHaveAttribute('data-state', 'active')
		await expect(row('bezig')).toContainText('In progress')
		await expect(row('bezig')).not.toHaveClass(
			/cn-tasks-widget__table-row--done/,
		)
		await expect(
			row('bezig').locator('.cn-tasks-widget__state-icon--done'),
		).toHaveCount(0)

		// Handler where set, "Unassigned" where not; a due date where set.
		await expect(
			row('bezig').locator('.cn-tasks-widget__cell-handler'),
		).toContainText('admin')
		await expect(
			row('open-2').locator('.cn-tasks-widget__cell-handler'),
		).toContainText('Unassigned')
		await expect(
			row('bezig').locator('.cn-tasks-widget__cell-due'),
		).not.toHaveText(/^\s*$/)
		await expect(
			row('open-1').locator('.cn-tasks-widget__cell-due'),
		).not.toHaveText(/^\s*$/)
		await expect(row('open-2').locator('.cn-tasks-widget__cell-due')).toHaveText(
			/^\s*(-|—)?\s*$/,
		)

		// New task stays in the card header.
		await expect(
			card.getByRole('button', { name: /^\s*New task\s*$/ }).first(),
		).toBeVisible()
	})

	// @e2e case-management::cm-11c-task-click-navigates-to-task-detail
	test("clicking a task opens that task's own page", async ({ page }) => {
		const card = await openTasksCard(page)
		const row = card.getByTestId(`cn-tasks-widget-row-${ids['open-1']}`)
		await row.locator('.cn-tasks-widget__name').click()
		await expect(page).toHaveURL(new RegExp(`/tasks/${ids['open-1']}`), {
			timeout: 30_000,
		})
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByText(title('open-1')).first()).toBeVisible({
			timeout: 30_000,
		})
	})
})
