/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the Tasks index tells a handler about time and state: the overdue
 * label, the due-today label, a future task that carries neither, and the
 * State filter in the sidebar.
 *
 * Tasks are seeded IN THE ENGINE (seedFlowTask), the only store the Tasks
 * index reads. Every title carries RUN_PREFIX, and every row is addressed by
 * it: the index is a shared inbox and another run's rows land in it.
 *
 * The scenario text says "5 days overdue"; the list renders the relative
 * label "Overdue by 5 days" (taskDueLabel in @conduction/nextcloud-vue), so
 * the assertions read what the screen says.
 *
 * NOT COVERED HERE: "Completed task is not marked overdue". A completed task
 * whose deadline has passed still renders "Overdue by 10 days" in the Due
 * column on this build, which the scenario forbids. That is an app defect,
 * not something a test may assert around; it is noted in the lane log.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupFlowTasks,
	getRequestToken,
	RUN_PREFIX,
	seedFlowTask,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const TASKS_URL = '/apps/dossiq/tasks'
const ME = process.env.ADMIN_USER ?? 'admin'

let api: APIRequestContext
let token = ''

/** An ISO instant `days` from now. */
function inDays(days: number): string {
	return new Date(Date.now() + days * 864e5).toISOString()
}

/** The row of one seeded task. */
function row(page: Page, key: string): Locator {
	return page.getByRole('row').filter({ hasText: `${RUN_PREFIX} ${key}` })
}

/** Open the Tasks index, clear the default filters, narrow the list to this run. */
async function openRun(page: Page): Promise<void> {
	await page.goto(TASKS_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})
	const remove = page.getByRole('button', { name: /^Remove filter: Due by/ })
	if (await remove.isVisible({ timeout: 10_000 }).catch(() => false)) {
		await remove.click()
		await expect(remove).toHaveCount(0, { timeout: 15_000 })
	}
	await page
		.getByRole('searchbox', { name: /^(Search in this list|Zoek)/ })
		.fill(RUN_PREFIX)
	await expect(row(page, 'tl-overdue')).toBeVisible({ timeout: 30_000 })
}

test.describe('Task due labels and the State filter on the Tasks index', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(120_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} tl-overdue`,
			assignee: ME,
			state: 'active',
			dueAt: inDays(-5),
		})
		await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} tl-today`,
			assignee: ME,
			state: 'active',
			dueAt: (() => {
				const at = new Date()
				at.setHours(23, 0, 0, 0)
				return at.toISOString()
			})(),
		})
		await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} tl-future`,
			assignee: ME,
			state: 'available',
			dueAt: inDays(4.5),
		})
	})

	test.afterAll(async () => {
		await cleanupFlowTasks(api, token)
	})

	// @e2e task-management::overdue-task-highlighting
	test('a task past its deadline says how long it is overdue; a future task does not', async ({
		page,
	}) => {
		await openRun(page)
		await expect(row(page, 'tl-overdue')).toContainText(
			/Overdue by 5 days|5 dagen te laat/,
		)
		await expect(row(page, 'tl-future')).toBeVisible()
		await expect(row(page, 'tl-future')).not.toContainText(/Overdue|te laat/)
		await expect(row(page, 'tl-future')).toContainText(
			/Due in 4 days|Over 4 dagen/,
		)
	})

	// @e2e task-management::task-due-today-indicator
	test('an open task due today reads Due today and is not called overdue', async ({
		page,
	}) => {
		await openRun(page)
		const today = row(page, 'tl-today')
		await expect(today).toContainText(/Due today|Vandaag/)
		await expect(today).not.toContainText(/Overdue|te laat/)
	})

	// @e2e task-management::filter-tasks-by-status
	test('filtering by State keeps the tasks in that state and drops the others', async ({
		page,
	}) => {
		await openRun(page)
		await page
			.getByRole('button', {
				name: /^(Filter|Filters|Open sidebar|Zijbalk)\b/,
			})
			.first()
			.click()
		const sidebar = page.locator('.app-sidebar')
		await expect(sidebar).toBeVisible({ timeout: 15_000 })

		// Both states are in the list before the filter, so the "gone" below
		// is the filter and not a row that was never there.
		await expect(row(page, 'tl-overdue')).toBeVisible()
		await expect(row(page, 'tl-future')).toBeVisible()

		// The State field is a checkbox group; tick In progress.
		await sidebar
			.getByText(/^(State|Staat)$/)
			.first()
			.scrollIntoViewIfNeeded()
		await sidebar
			.getByRole('checkbox', { name: /^(In progress|Bezig|In behandeling)$/ })
			.check({ force: true })

		await expect(row(page, 'tl-overdue')).toBeVisible({ timeout: 20_000 })
		await expect(row(page, 'tl-today')).toBeVisible()
		await expect(row(page, 'tl-future')).toHaveCount(0, { timeout: 20_000 })
	})
})
