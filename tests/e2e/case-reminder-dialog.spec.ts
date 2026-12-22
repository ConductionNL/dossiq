/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-TASK-020 in a browser: the Remind action on a case, filled in and saved
 * by hand, makes a task the colleague finds under Mine on Tasks, and a
 * reminder is completed on the case like any other task.
 *
 * case-reminder.spec.ts proves the engine half (the kind is stored, the inbox
 * filters on it, a stranger is refused). This file proves the half a person
 * sees: the dialog, the case's task list and the colleague's own Tasks page.
 *
 * The colleague is the seeded unprivileged account (E2E_USER_NAME, `e2euser`
 * in tests/e2e/ci-seed.sh), never a real person.
 *
 * @spec openspec/specs/task-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser, login, provisioningContext } from './helpers/auth.ts'
import { openCasePanel } from './helpers/case-panels.ts'
import {
	cleanupFlowTasks,
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	listFlowTasks,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const COLLEAGUE = process.env.E2E_USER_NAME ?? 'e2euser'
const COLLEAGUE_PASS = process.env.E2E_USER_PASS ?? 'e2e-user-pass'

/** The 3rd of next month, as the scenario names it: YYYY-MM-DD. */
function theThird(): string {
	const now = new Date()
	const due = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + 1, 3))
	return due.toISOString().slice(0, 10)
}

/**
 * Fill and save the Remind dialog on the case page that is open.
 *
 * @param page The case page.
 * @param fields What, when and who.
 * @param fields.title What to remind about.
 * @param fields.date The day, YYYY-MM-DD.
 * @param fields.assignee The colleague's uid.
 */
async function remind(page: Page, fields: { title: string, date: string, assignee: string }): Promise<void> {
	await clickHeaderAction(page, 'cn-action-case-remind')
	const dialog = page.getByTestId('case-remind-dialog')
	await expect(dialog).toBeVisible({ timeout: 20_000 })

	await dialog.getByRole('textbox', { name: /^(What to remind about|Waaraan herinneren)/ }).fill(fields.title)
	// The picker takes a day from its calendar; typed text is not parsed.
	const date = dialog.getByTestId('case-remind-date').locator('input').first()
	await date.click()
	const calendar = page.locator('.dp__menu').first()
	await expect(calendar).toBeVisible({ timeout: 10_000 })
	const [year, month, day] = fields.date.split('-').map(Number)
	const monthName = new Date(Date.UTC(year, month - 1, 1)).toLocaleDateString('en-US', { month: 'short', timeZone: 'UTC' })
	for (let step = 0; step < 12; step++) {
		const showing = await calendar.getByRole('button', { name: /Open months overlay/ }).textContent()
		const showingYear = await calendar.getByRole('button', { name: /Open years overlay/ }).textContent()
		if ((showing ?? '').trim() === monthName && (showingYear ?? '').trim() === String(year)) {
			break
		}
		await calendar.getByRole('button', { name: 'Next month' }).click()
	}
	await calendar.locator(`[data-test-id="dp-${fields.date}"]`).first().click()
	const shown = new Date(Date.UTC(year, month - 1, day)).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' })
	await expect(date, 'the picker holds the day that was picked').toHaveValue(shown)
	await dialog.getByRole('textbox', { name: /^(Colleague|Collega)/ }).fill(fields.assignee)

	await dialog.getByTestId('case-remind-confirm').click()
	await expect(dialog, 'the dialog closes once the reminder is saved').toBeHidden({ timeout: 30_000 })
}

test.describe('REQ-TASK-020 a reminder set from the case', () => {
	test.setTimeout(240_000)

	let caseId = ''
	let closeCaseId = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		const admin = await provisioningContext(playwright, String(baseURL))
		await ensureUser(admin, '', COLLEAGUE, COLLEAGUE_PASS)
		await admin.dispose()

		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		const caseType = await ensureCaseType(api, token)
		caseId = objectId(await seedCase(api, token, {
			title: `${RUN_PREFIX} remind from the case`,
			caseType: caseType.id,
		}))
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		const open = [
			...await listFlowTasks(api, { objectUuid: caseId, scope: 'all' }),
			...(closeCaseId ? await listFlowTasks(api, { objectUuid: closeCaseId, scope: 'all' }) : []),
		]
		for (const row of open) {
			await api.delete(`/index.php/apps/openregister/api/flow-tasks/${row.uuid}`, {
				headers: { requesttoken: token },
			}).catch(() => undefined)
		}
		await cleanupFlowTasks(api, token)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e task-management::a-reminder-reaches-a-colleague
	test('a reminder for a colleague is their task, due that day, under Mine on Tasks', async ({
		page,
		browser,
		baseURL,
	}) => {
		const title = `${RUN_PREFIX} Call the applicant`
		const due = theThird()

		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		await remind(page, { title, date: due, assignee: COLLEAGUE })

		const panel = await openCasePanel(page, 'tasks')
		const onTheCase = panel.getByText(title)
		await expect(onTheCase, 'the reminder is among the case\'s tasks').toBeVisible({ timeout: 30_000 })

		const colleague = await browser.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
		})
		const theirs = await colleague.newPage()
		await login(theirs, COLLEAGUE, COLLEAGUE_PASS)
		await theirs.goto('/index.php/apps/dossiq/tasks', PAGE_LOAD)
		await dismissSupportDialog(theirs)
		// A first sign-in shows Nextcloud's welcome wizard over the page.
		const welcome = theirs.getByRole('dialog').filter({ hasText: /collaboration platform that puts you in control/i })
		if (await welcome.waitFor({ state: 'visible', timeout: 10_000 }).then(() => true).catch(() => false)) {
			await theirs.keyboard.press('Escape')
			await expect(welcome).toBeHidden({ timeout: 10_000 })
		}
		// Tasks opens on this month's deadlines; the 3rd of next month is
		// outside that chip, so it is cleared first.
		const clearAll = theirs.getByRole('button', { name: /^(Clear all|Alles wissen)$/ })
			.or(theirs.getByRole('link', { name: /^(Clear all|Alles wissen)$/ }))
		if (await clearAll.first().isVisible({ timeout: 15_000 }).catch(() => false)) {
			await clearAll.first().click()
		}
		const mine = theirs.getByRole('button', { name: /^(My cases|Mijn zaken)$/ })
		await mine.click()
		await expect(mine, 'the Mine lens is active').toHaveAttribute('aria-pressed', 'true')

		const row = theirs.getByRole('row').filter({ hasText: title })
		await expect(row, 'the colleague sees the reminder under Mine').toBeVisible({ timeout: 30_000 })
		const [year, month, day] = due.split('-').map(Number)
		const dueShown = new Date(Date.UTC(year, month - 1, day))
		await expect(row, 'due the day that was picked').toContainText(
			new RegExp(`\\b${dueShown.getUTCDate()}\\b`),
		)
		await colleague.close()
	})

	// @e2e task-management::a-reminder-is-closed-like-a-task
	test('a reminder completed on the case leaves its open tasks', async ({ page, playwright, baseURL }) => {
		const title = `${RUN_PREFIX} Check the plans`

		// A case of its own, so the reminder is the case's only open task and
		// is the one the pane puts in focus.
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		const caseType = await ensureCaseType(api, token)
		const ownCase = objectId(await seedCase(api, token, {
			title: `${RUN_PREFIX} close a reminder`,
			caseType: caseType.id,
		}))
		closeCaseId = ownCase
		await api.dispose()

		await page.goto(`/index.php/apps/dossiq/cases/${ownCase}`, PAGE_LOAD)
		await remind(page, { title, date: theThird(), assignee: 'admin' })

		const panel = await openCasePanel(page, 'tasks')
		const focus = panel.getByTestId('cn-tasks-widget-work-title')
		await expect(focus, 'the reminder is the open task on the case').toHaveText(title, { timeout: 30_000 })

		await panel.getByTestId('cn-tasks-widget-work-complete').click()

		await expect(panel.getByText(title), 'the completed reminder leaves the open tasks').toHaveCount(0, { timeout: 30_000 })
		await expect(panel.getByTestId('cn-tasks-widget-empty'), 'the case has no open task left').toBeVisible({ timeout: 30_000 })
	})
})
