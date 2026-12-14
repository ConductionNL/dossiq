/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Remind on the case page (REQ-TASK-020), in the browser: the form creates an
 * engine task for a colleague, the colleague finds it under Mine on Tasks, and
 * the reminder is completed like any task in the case's pane.
 *
 * tests/e2e/case-reminder.spec.ts holds the API side; this file presses the
 * buttons.
 *
 * @e2e task-management::a-reminder-reaches-a-colleague
 * @e2e task-management::a-reminder-is-closed-like-a-task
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
import { chooseLens } from './helpers/lens.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const FLOW_TASKS_BASE = '/index.php/apps/openregister/api/flow-tasks'
const ANNA = 'e2e-remind-anna'
const ANNA_PASS = 'E2e-Remind-Anna-7316'

/** The 3rd of next month, always in the future. */
function third(): string {
	const now = new Date()
	const next = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + 1, 3))
	return next.toISOString().slice(0, 10)
}

let api: APIRequestContext
let token: string
let menuBefore: 'full' | 'simple' = 'full'
let caseId = ''
let reminderTitle = ''
let reminderUuid = ''

/** Anna's own API session: the task list answers each caller with their own tasks. */
let annaApi: APIRequestContext

/**
 * Every task on the case in Anna's task list.
 *
 * @return The rows.
 */
async function annasTasksOnCase(): Promise<Record<string, any>[]> {
	const res = await annaApi.get(`${FLOW_TASKS_BASE}?_limit=200`)
	expect(res.ok(), `list tasks -> ${res.status()}`).toBeTruthy()
	const body = await res.json()
	const rows = Array.isArray(body) ? body : (body?.results ?? body?.data ?? [])
	return rows.filter(
		(row: Record<string, any>) => String(row.objectUuid ?? '') === caseId,
	)
}

test.describe.serial('Remind on the case page', () => {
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
		await ensureUser(admin, '', ANNA, ANNA_PASS)
		await admin.dispose()
		annaApi = await playwright.request.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ANNA}:${ANNA_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
			},
		})

		const types = await adoptableCaseTypes(api)
		expect(
			types.length,
			'the instance must ship a published case type',
		).toBeGreaterThan(0)
		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} Remind a colleague`,
			caseType: objectId(types[0]),
			assignee: 'admin',
		})
		caseId = objectId(seeded)
		reminderTitle = `${RUN_PREFIX} Call the applicant`
	})

	test.afterAll(async () => {
		if (!api) return
		if (reminderUuid !== '') {
			await api
				.post(`${FLOW_TASKS_BASE}/${reminderUuid}/cancel`, {
					headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
				})
				.catch(() => undefined)
		}
		await saveMenuStructure(api, token, menuBefore).catch(() => undefined)
		await annaApi?.dispose()
		await api.dispose()
	})

	// @e2e task-management::a-reminder-reaches-a-colleague
	test('Remind with Anna, the 3rd and a title puts a task for Anna on the case, under her Mine', async ({
		page,
		browser,
		baseURL,
	}) => {
		const due = third()
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})

		await page.getByRole('button', { name: 'More' }).first().click()
		await page.getByRole('menuitem', { name: 'Remind' }).click()
		const dialog = page.getByTestId('case-remind-dialog')
		await expect(dialog).toBeVisible({ timeout: 20_000 })

		// NcTextField hands data-testid to its input; reach the fields by label.
		await dialog.getByLabel('Colleague (optional)').fill(ANNA)
		await dialog.getByLabel('What to remind about').fill(reminderTitle)
		// The date picker opens a calendar; the 3rd is picked in next month's.
		await dialog.locator('[data-test-id="dp-input"]').click()
		const calendar = page.locator('.dp__menu').last()
		await expect(calendar).toBeVisible({ timeout: 10_000 })
		await calendar
			.locator('[aria-label*="Next month" i], .dp__inner_nav')
			.last()
			.click()
		await calendar
			.locator(`[data-test-id="dp-${due}"], #dp-${due}`)
			.first()
			.click()
		const select = calendar.locator('.dp__action_select')
		if (await select.count()) {
			await select.click()
		}
		await expect(dialog.locator('[data-test-id="dp-input"]')).toHaveValue(
			/\b3\b/,
		)
		const confirm = dialog.getByTestId('case-remind-confirm')
		await expect(confirm).toBeEnabled({ timeout: 10_000 })
		await confirm.click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		// THEN the task exists on the case: title, due the 3rd, assigned to Anna.
		let reminder: Record<string, any> | undefined
		await expect
			.poll(
				async () => {
					reminder = (await annasTasksOnCase()).find(
						(row) => row.title === reminderTitle,
					)
					return reminder !== undefined
				},
				{ timeout: 20_000 },
			)
			.toBe(true)
		reminderUuid = String(reminder!.uuid)
		expect(String(reminder!.assignee)).toBe(ANNA)
		expect(String(reminder!.dueAt ?? '').slice(0, 10)).toBe(due)
		expect(String(reminder!.kind ?? '')).toBe('reminder')

		// AND Anna sees it under Mine on Tasks.
		const statePath = storageStatePath(ANNA)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: ANNA,
			password: ANNA_PASS,
			statePath,
		})
		const annaContext = await browser.newContext({
			baseURL,
			storageState: statePath,
		})
		const anna = await annaContext.newPage()
		try {
			await anna.goto(`/apps/${REGISTER}/tasks`, PAGE_LOAD)
			await dismissSupportDialog(anna)
			// Tasks opens with a "Due by" window that ends this year; a reminder
			// on the 3rd of next month can fall outside it, so take it off the
			// way a reader would, as case-list-lenses.spec.ts does.
			const remove = anna.getByRole('button', {
				name: /^Remove filter: Due by/,
			})
			if (
				await remove.waitFor({ timeout: 15_000 }).then(
					() => true,
					() => false,
				)
			) {
				await remove.click()
				await expect(remove).toHaveCount(0, { timeout: 15_000 })
			}
			// The Mine lens: the manifest labels it My cases on this list.
			await chooseLens(anna, /^(My cases|Mine|Mijn zaken|Mijn)\b/)
			await expect(
				anna
					.locator('[data-testid="cn-object-row"]')
					.filter({ hasText: reminderTitle }),
			).toHaveCount(1, { timeout: 30_000 })
		} finally {
			await annaContext.close()
		}
	})

	// @e2e task-management::a-reminder-is-closed-like-a-task
	test('the reminder is completed on the case pane and leaves its open tasks', async ({
		page,
	}) => {
		expect(reminderUuid, 'the reminder from the test above').not.toBe('')
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		await openCaseTab(page, /^(Tasks|Taken)\b/)
		const panel = page.locator('.cn-tabs-widget [role="tabpanel"]:not([hidden])')
		const title = panel.locator('[data-testid="cn-tasks-widget-work-title"]')
		await expect(title).toHaveText(reminderTitle, { timeout: 20_000 })

		await panel.locator('[data-testid="cn-tasks-widget-work-complete"]').click()
		await expect(
			panel.locator('[data-testid="cn-tasks-widget-empty"]'),
		).toBeVisible({ timeout: 30_000 })
		await expect(panel).not.toContainText(reminderTitle)
		await expect
			.poll(
				async () => {
					const res = await api.get(`${FLOW_TASKS_BASE}/${reminderUuid}`, {
						headers: { 'OCS-APIRequest': 'true' },
					})
					return String((await res.json())?.state ?? '')
				},
				{ timeout: 20_000 },
			)
			.toBe('completed')
		reminderUuid = ''
	})
})
