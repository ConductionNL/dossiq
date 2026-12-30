/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two task-management scenarios the pane and the task page answer on screen:
 *
 * - a completion the engine refuses (the task is assigned to someone else) is
 *   shown as an error with the server's message, and the task keeps its status.
 *   The reader is a NON-admin handler of the case: the engine lets an
 *   administrator act on any task, so as admin nothing would be refused. A
 *   non-admin's pane lists only their own tasks, so the task becomes the
 *   colleague's while the pane is open, the way a team lead reassigns work;
 * - a task that belongs to no case shows no case card and no empty box.
 *
 * The scenario text says "Mark task as completed"; the pane's button for that
 * verb is Complete (`cn-tasks-widget-work-complete`), as case-task-pane.spec.ts
 * records. The tasks are seeded in OpenRegister's flow-task table, which is
 * where the pane reads and writes them.
 *
 * @e2e task-management::a-transition-the-server-refuses-is-reported-not-swallowed
 * @e2e task-management::a-task-without-a-case-shows-no-link
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	captureStorageState,
	ensureUser,
	provisioningContext,
	storageStatePath,
} from './helpers/auth.ts'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	adoptableCaseTypes,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const FLOW_TASKS_BASE = '/index.php/apps/openregister/api/flow-tasks'
const COMPLETE_BUTTON = '[data-testid="cn-tasks-widget-work-complete"]'
const SUCCESS_TOAST = '.toast-success, [role="status"][class*="_toast_success_"]'
const ERROR_TOAST = '.toast-error, [role="alert"][class*="_toast_error_"]'
/** The colleague the refused task is assigned to. */
const OTHER_USER = 'e2e-task-colleague'
const OTHER_PASS = 'e2e-Colleague-Pass-9431'
/** The non-admin handler of the case, who presses Complete. */
const HANDLER = 'e2e-task-handler'
const HANDLER_PASS = 'E2e-Handler-Pass-9431'

let api: APIRequestContext
let token: string
let menuBefore: 'full' | 'simple' = 'full'
let refusedCaseId = ''
let refusedTaskId = ''
let refusedTaskTitle = ''
let caselessTaskId = ''
let caselessTaskTitle = ''
const seeded: string[] = []

/**
 * Seed one engine task.
 *
 * @param data The task fields.
 * @return The task uuid.
 */
async function seedTask(data: Record<string, unknown>): Promise<string> {
	const res = await api.post(FLOW_TASKS_BASE, {
		headers: {
			requesttoken: token,
			'OCS-APIRequest': 'true',
			'Content-Type': 'application/json',
		},
		data: {
			state: 'active',
			dueAt: '2026-09-10T09:00:00+00:00',
			appId: 'dossiq',
			...data,
		},
	})
	expect(res.status(), `seed task -> ${res.status()} ${await res.text()}`).toBe(
		201,
	)
	const uuid = String((await res.json()).uuid ?? '')
	expect(uuid).not.toBe('')
	seeded.push(uuid)
	return uuid
}

/**
 * Read one engine task back.
 *
 * @param uuid The task uuid.
 * @return The row.
 */
async function readTask(uuid: string): Promise<Record<string, unknown>> {
	const res = await api.get(`${FLOW_TASKS_BASE}/${uuid}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.ok(), `read task ${uuid} -> ${res.status()}`).toBeTruthy()
	return res.json()
}

/**
 * Open the case's Tasks tab and return the open panel.
 *
 * @param page The page.
 * @param id The case uuid.
 */
async function openTasksTab(page: Page, id: string) {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 30_000 })
	const strip = page.locator('.cn-tabs-widget')
	await expect(strip).toBeVisible({ timeout: 30_000 })
	await openCaseTab(page, /^(Tasks|Taken)\b/)
	const panel = strip.locator('[role="tabpanel"]:not([hidden])')
	await expect(panel.locator('.cn-tasks-widget')).toBeVisible({ timeout: 20_000 })
	return panel
}

test.describe('Tasks: a refused completion, and a task without a case', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
			extraHTTPHeaders: { 'Accept-Language': 'en-US,en' },
		})
		await context.close()
		token = await getRequestToken(api)
		menuBefore = await pinMenuStructure(api, token, 'full')

		const admin = await provisioningContext(playwright, String(baseURL))
		await ensureUser(admin, '', OTHER_USER, OTHER_PASS)
		await ensureUser(admin, '', HANDLER, HANDLER_PASS)
		await admin.dispose()

		const types = await adoptableCaseTypes(api)
		expect(
			types.length,
			'the instance must ship a published case type',
		).toBeGreaterThan(0)
		const refusedCase = await seedCase(api, token, {
			title: `${RUN_PREFIX} Task refused`,
			caseType: objectId(types[0]),
			assignee: HANDLER,
		})
		refusedCaseId = objectId(refusedCase)

		refusedTaskTitle = `${RUN_PREFIX} colleague's task`
		// The handler's own task at first: a non-admin's pane lists only the
		// tasks they may act on, so a colleague's task never reaches it. It is
		// handed to the colleague while the pane is open (the test below).
		refusedTaskId = await seedTask({
			title: refusedTaskTitle,
			objectUuid: refusedCaseId,
			assignee: HANDLER,
		})

		caselessTaskTitle = `${RUN_PREFIX} task on no case`
		const whoami = await api.get('/ocs/v2.php/cloud/user?format=json', {
			headers: { 'OCS-APIRequest': 'true' },
		})
		const me = String((await whoami.json())?.ocs?.data?.id ?? '')
		caselessTaskId = await seedTask({
			title: caselessTaskTitle,
			assignee: me,
			state: 'available',
		})
	})

	test.afterAll(async () => {
		if (!api) return
		for (const uuid of seeded) {
			await api
				.post(`${FLOW_TASKS_BASE}/${uuid}/cancel`, {
					headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
				})
				.catch(() => undefined)
		}
		await saveMenuStructure(api, token, menuBefore).catch(() => undefined)
		await api.dispose()
	})

	// @e2e task-management::a-transition-the-server-refuses-is-reported-not-swallowed
	test("completing a colleague's task is refused on screen, and the task stays", async ({
		browser,
		baseURL,
	}) => {
		const statePath = storageStatePath(HANDLER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: HANDLER,
			password: HANDLER_PASS,
			statePath,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: statePath,
		})
		const page = await context.newPage()
		try {
			const panel = await openTasksTab(page, refusedCaseId)
			const title = panel.locator('[data-testid="cn-tasks-widget-work-title"]')
			await expect(title).toHaveText(refusedTaskTitle, { timeout: 20_000 })

			// GIVEN the task is now assigned to another user (reassigned by
			// the administrator while the handler has the case open).
			const handed = await api.post(
				`${FLOW_TASKS_BASE}/${refusedTaskId}/reassign`,
				{
					headers: {
						requesttoken: token,
						'OCS-APIRequest': 'true',
						'Content-Type': 'application/json',
					},
					data: {
						assignee: OTHER_USER,
						reason: 'e2e: hand the task to a colleague',
					},
				},
			)
			expect(
				handed.ok(),
				`reassign -> ${handed.status()} ${await handed.text()}`,
			).toBeTruthy()
			expect(String((await readTask(refusedTaskId)).assignee)).toBe(OTHER_USER)

			const answer = page.waitForResponse(
				(res) =>
					/\/api\/case-tasks\/[^/]+\/complete/.test(res.url())
					&& res.request().method() === 'POST',
			)
			await panel.locator(COMPLETE_BUTTON).click()
			const refusal = await answer
			expect(
				refusal.ok(),
				`the engine must refuse: complete -> ${refusal.status()}`,
			).toBe(false)
			const body = await refusal.json().catch(() => ({}))
			// The pane toasts the server's `error` line (written for people),
			// falling back to `message`.
			const message = String(body?.error || body?.message || '')
			expect(message, 'the refusal carries a message').not.toBe('')

			// THEN an error toast with the server's message, and no success.
			const toast = page.locator(ERROR_TOAST).filter({ hasText: message })
			await expect(toast.first()).toBeVisible({ timeout: 20_000 })
			await expect(
				page.locator(SUCCESS_TOAST).filter({ hasText: refusedTaskTitle }),
			).toHaveCount(0)

			// AND the task keeps its status: still active, now the colleague's.
			const stored = await readTask(refusedTaskId)
			expect(String(stored.state)).toBe('active')
			expect(String(stored.assignee)).toBe(OTHER_USER)
			// The pane re-reads after a refusal, so the task that is no longer
			// the handler's leaves it, and it is not shown as finished anywhere.
			await expect(title).toHaveCount(0, { timeout: 20_000 })
			await expect(
				panel.locator('[data-testid="cn-tasks-widget-empty"]'),
			).toBeVisible()
		} finally {
			await context.close()
		}
	})

	// @e2e task-management::a-task-without-a-case-shows-no-link
	test('a task on no case shows no case card and no empty box', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/tasks/${caselessTaskId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const taskPage = page.locator('[data-testid="cn-detail-page"]')
		await expect(taskPage).toBeVisible({ timeout: 30_000 })
		// The task itself rendered (a blank page would pass every count below).
		await expect(taskPage).toContainText(caselessTaskTitle, { timeout: 30_000 })

		// No case title, no "To the case" link, and no Case card standing empty.
		await expect(page.getByTestId('cn-fact-case-title')).toHaveCount(0)
		await expect(page.getByTestId('cn-facts-link')).toHaveCount(0)
		await expect(
			page
				.getByTestId('cn-facts-widget')
				.filter({ has: page.getByText(/^(Case|Zaak)$/) }),
		).toHaveCount(0)
		await expect(taskPage.locator('a[href*="/cases/"]')).toHaveCount(0)
	})
})
