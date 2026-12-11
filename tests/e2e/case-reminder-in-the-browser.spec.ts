/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-TASK-020 in a browser: a handler presses Remind on a case, names a
 * colleague, a day and a line, and saves; the colleague finds it under Mine on
 * Tasks; it is completed on the case's Tasks tab like any task.
 *
 * case-reminder.spec.ts pins the engine half (the kind is stored, the inbox
 * filters on it, a stranger is refused). This spec is the half a person does:
 * the dialog, the colleague's own list and the case pane, which no request
 * from a test proves.
 *
 * THE COLLEAGUE is the suite's non-admin user (E2E_USER_NAME, provisioned by
 * the run), never a real person: a task assigned to somebody is a line on
 * their screen. Every reminder this spec creates is completed or cancelled in
 * afterAll.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON. A Remind that saved nothing
 * still closes its dialog, so the stored task is read back (title, assignee,
 * day, kind) before any screen is believed. A Mine lens that showed every
 * task would list it too, so a control task assigned to the admin is seeded
 * and must stay OFF the colleague's Mine list.
 *
 * @spec openspec/specs/task-management/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import { ensureUser, login, provisioningContext } from './helpers/auth.ts'
import {
	cleanupFlowTasks,
	cleanupRunObjects,
	ensureCaseType,
	FLOW_TASKS_BASE,
	getRequestToken,
	invokeFlowTask,
	listFlowTasks,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedFlowTask,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

/** The colleague: the run's non-admin user. */
const COLLEAGUE = process.env.E2E_USER_NAME || 'e2euser'
const COLLEAGUE_PASS = process.env.E2E_USER_PASS || 'e2e-user-pass'

/** The staff group the app opens for. Joined when it exists; absent is not fatal. */
const STAFF_GROUP = 'dossiq-medewerkers'

/** The kind every reminder carries (src/utils/reminderHelpers.js). */
const REMINDER_KIND = 'reminder'

/** The task pane's Complete button and the success toast (as case-task-pane.spec.ts). */
const COMPLETE_BUTTON = '[data-testid="cn-tasks-widget-work-complete"]'
const SUCCESS_TOAST = '.toast-success, [role="status"][class*="_toast_success_"]'

/**
 * The 3rd of next month, as the dialog stores it. Always in the future, so
 * the dialog's earliest-date rule never refuses it.
 */
function thirdOfNextMonth(): string {
	const now = new Date()
	const at = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + 1, 3))
	return at.toISOString().slice(0, 10)
}

const DUE_DAY = thirdOfNextMonth()

let api: APIRequestContext
let token = ''
let caseId = ''
let controlTitle = ''

/**
 * Open the case page signed in as the colleague.
 *
 * @param browser The browser.
 * @param baseURL The instance.
 * @return A page signed in as the colleague.
 */
async function colleaguePage(browser: Browser, baseURL: string): Promise<Page> {
	const context = await browser.newContext({ baseURL, storageState: { cookies: [], origins: [] } })
	const page = await context.newPage()
	await login(page, COLLEAGUE, COLLEAGUE_PASS)
	return page
}

/**
 * The reminders this run put on the case, read from the engine.
 *
 * @param title The reminder's line.
 * @return The matching engine rows.
 */
async function remindersTitled(title: string): Promise<any[]> {
	const rows = await listFlowTasks(api, { objectUuid: caseId, scope: 'all', kind: REMINDER_KIND })
	return rows.filter((row: any) => String(row?.title ?? '') === title)
}

/**
 * Press Remind on the case page and save a reminder.
 *
 * @param page     The admin's page.
 * @param title    What to remind about.
 * @param assignee The colleague's user id.
 * @param day      The day, YYYY-MM-DD.
 */
async function setReminder(page: Page, title: string, assignee: string, day: string): Promise<void> {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 60_000 })

	await clickHeaderAction(page, 'cn-action-case-remind')
	const dialog = page.getByTestId('case-remind-dialog')
	await expect(dialog).toBeVisible({ timeout: 20_000 })

	await page.getByTestId('case-remind-title').fill(title)

	// The date picker takes a typed date and commits it on Enter.
	const date = dialog.locator('.labelled-date-picker input').first()
	await date.click()
	await date.fill(day)
	await date.press('Enter')
	await expect(date).toHaveValue(new RegExp(day), { timeout: 10_000 })

	await page.getByTestId('case-remind-assignee').fill(assignee)

	await page.getByTestId('case-remind-confirm').click()
	await expect(dialog).toHaveCount(0, { timeout: 30_000 })
}

test.describe('A reminder set from the case', () => {
	test.setTimeout(240_000)
	test.describe.configure({ mode: 'serial' })

	const reminderTitle = `${RUN_PREFIX} Call the applicant`

	test.beforeAll(async ({ playwright, baseURL }) => {
		const admin = await provisioningContext(playwright, String(baseURL))
		await ensureUser(admin, '', COLLEAGUE, COLLEAGUE_PASS)
		await admin.post(`/ocs/v2.php/cloud/users/${encodeURIComponent(COLLEAGUE)}/groups?format=json`, {
			form: { groupid: STAFF_GROUP },
		})
		await admin.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseType = await ensureCaseType(api, token)
		caseId = objectId(await seedCase(api, token, { title: `${RUN_PREFIX} remind`, caseType: caseType.id }))

		// THE CONTROL: work on the same case for somebody else, which the
		// colleague's Mine lens must leave out.
		controlTitle = `${RUN_PREFIX} Assess the request`
		await seedFlowTask(api, token, {
			title: controlTitle,
			objectUuid: caseId,
			assignee: process.env.ADMIN_USER ?? 'admin',
		})
	})

	test.afterAll(async () => {
		// Whatever this spec left open: reminders made in the browser are not
		// in the seeded list cleanupFlowTasks cancels.
		for (const row of await listFlowTasks(api, { objectUuid: caseId, scope: 'all', isTerminal: 'false' })) {
			await api.post(`${FLOW_TASKS_BASE}/${row.uuid ?? row.id}/cancel`, {
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: {},
			}).catch(() => undefined)
		}
		await cleanupFlowTasks(api, token)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e task-management::a-reminder-reaches-a-colleague
	test('Remind, a colleague, the 3rd and a line: the colleague finds it under Mine on Tasks', async ({
		page,
		browser,
		baseURL,
	}) => {
		await setReminder(page, reminderTitle, COLLEAGUE, DUE_DAY)

		// The engine holds exactly one such task: this colleague's, this day, a reminder.
		await expect.poll(async () => (await remindersTitled(reminderTitle)).length, { timeout: 30_000 }).toBe(1)
		const [stored] = await remindersTitled(reminderTitle)
		expect(String(stored.assignee), 'assigned to the colleague').toBe(COLLEAGUE)
		expect(String(stored.dueAt ?? stored.dueDate ?? ''), 'due on the day picked').toContain(DUE_DAY)
		expect(String(stored.kind), 'marked as a reminder').toBe(REMINDER_KIND)

		// The colleague's own Tasks page, Mine lens.
		const theirs = await colleaguePage(browser, String(baseURL))
		await theirs.goto(`/index.php/apps/${REGISTER}/tasks`, PAGE_LOAD)
		await dismissSupportDialog(theirs)
		// The index opens on this month's deadlines; the reminder is due next month.
		const clearAll = theirs.getByRole('button', { name: /^(Clear all|Alles wissen)$/ })
			.or(theirs.getByRole('link', { name: /^(Clear all|Alles wissen)$/ }))
		if (await clearAll.first().isVisible({ timeout: 15_000 }).catch(() => false)) {
			await clearAll.first().click()
		}
		await theirs.getByRole('button', { name: /^(My cases|Mijn zaken|Mine|Mijn)$/ }).first().click()

		await expect(
			theirs.getByRole('row').filter({ hasText: reminderTitle }),
			'the reminder is on the colleague\'s Mine list',
		).toBeVisible({ timeout: 30_000 })
		await expect(
			theirs.getByRole('row').filter({ hasText: controlTitle }),
			'work assigned to somebody else is not',
		).toHaveCount(0)
		await theirs.context().close()
	})

	// @e2e task-management::a-reminder-is-closed-like-a-task
	test('a reminder is completed on the case\'s Tasks tab and leaves the open work', async ({ page }) => {
		const ownTitle = `${RUN_PREFIX} Send the letter`
		// Set for yourself (the dialog's default), so the pane's Complete is yours to press.
		await setReminder(page, ownTitle, process.env.ADMIN_USER ?? 'admin', DUE_DAY)
		await expect.poll(async () => (await remindersTitled(ownTitle)).length, { timeout: 30_000 }).toBe(1)
		const [stored] = await remindersTitled(ownTitle)

		// The other open work is closed first, so the pane's own task is the reminder.
		for (const row of await listFlowTasks(api, { objectUuid: caseId, scope: 'all', isTerminal: 'false' })) {
			if (String(row.uuid ?? row.id) !== String(stored.uuid ?? stored.id)) {
				await invokeFlowTask(api, token, String(row.uuid ?? row.id), 'cancel')
			}
		}

		await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 60_000 })
		await openCaseTab(page, /^(Tasks|Taken)\b/)
		const panel = page.locator('.cn-tabs-widget [role="tabpanel"]:not([hidden])')
		await expect(panel.locator('[data-testid="cn-tasks-widget-work-title"]')).toHaveText(ownTitle, { timeout: 30_000 })

		await panel.locator(COMPLETE_BUTTON).click()
		await expect(page.locator(SUCCESS_TOAST)).toContainText(ownTitle, { timeout: 30_000 })
		await expect(
			panel.locator('[data-testid="cn-tasks-widget-work-title"]'),
			'the pane no longer offers the reminder',
		).not.toHaveText(ownTitle, { timeout: 30_000 })

		// And the engine agrees: completed, not cancelled, and off the open work of the case.
		const read = await api.get(`${FLOW_TASKS_BASE}/${stored.uuid ?? stored.id}`)
		expect(read.ok(), await read.text()).toBeTruthy()
		expect(String((await read.json())?.state)).toBe('completed')
		const open = await listFlowTasks(api, { objectUuid: caseId, scope: 'all', isTerminal: 'false' })
		expect(open.map((row: any) => String(row?.title ?? ''))).not.toContain(ownTitle)
	})
})
