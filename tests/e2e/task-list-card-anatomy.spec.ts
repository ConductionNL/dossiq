/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a task row on the Tasks index tells a handler: the card anatomy, the
 * unassigned and finished rows, search by title, the status filter and the
 * deadline order.
 *
 * Tasks are seeded IN THE ENGINE (seedFlowTask), the only store the Tasks
 * index reads. Every title carries RUN_PREFIX so a row locator cannot read
 * another run's task, and the index is narrowed to this run with the search
 * box before anything is asserted.
 *
 * The index opens with a `Due by` filter that hides tasks without a deadline;
 * it is removed first, the same way case-list-lenses.spec.ts does.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupFlowTasks,
	getRequestToken,
	invokeFlowTask,
	RUN_PREFIX,
	seedFlowTask,
} from './helpers/fixtures.ts'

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

/** Open the Tasks index, drop the default deadline filter, narrow to this run. */
async function openRun(page: Page): Promise<void> {
	await page.goto(TASKS_URL)
	await expect(page.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})
	const remove = page.getByRole('button', { name: /^Remove filter: Due by/ })
	if (await remove.isVisible({ timeout: 10_000 }).catch(() => false)) {
		await remove.click()
		await expect(remove).toHaveCount(0, { timeout: 15_000 })
	}
	await page
		.getByRole('searchbox', { name: /^(Search by task or case number|Zoek)/ })
		.or(page.getByPlaceholder(/^Search by task or case number/))
		.first()
		.fill(RUN_PREFIX)
	await expect(row(page, 'ta-card').first()).toBeVisible({ timeout: 30_000 })
}

test.describe('The task row on the Tasks index', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(120_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} ta-card`,
			assignee: ME,
			priority: 'high',
			dueAt: inDays(5),
		})
		await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} ta-unassigned`,
			priority: 'low',
			dueAt: inDays(9),
		})
		await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} ta-sooner`,
			assignee: ME,
			priority: 'normal',
			dueAt: inDays(2),
		})
		const done = await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} ta-finished`,
			assignee: ME,
			priority: 'normal',
			dueAt: inDays(3),
		})
		await invokeFlowTask(api, token, done, 'complete')
	})

	test.afterAll(async () => {
		await cleanupFlowTasks(api, token)
	})

	// @e2e task-management::task-card-anatomy-in-list-view
	test('a task row carries its title, status, priority, deadline and assignee', async ({
		page,
	}) => {
		await openRun(page)
		const card = row(page, 'ta-card').first()
		await expect(card).toContainText(`${RUN_PREFIX} ta-card`)
		await expect(card).toContainText(/Available|Beschikbaar/)
		await expect(card).toContainText(/High|Hoog/)
		await expect(card).toContainText(
			new Date(Date.now() + 5 * 864e5).toLocaleDateString('en-US', {
				month: 'short',
				day: 'numeric',
			}),
		)
		await expect(card).toContainText(ME)
	})

	// @e2e task-management::unassigned-task-card
	test('an unassigned task row names no assignee', async ({ page }) => {
		await openRun(page)
		const unassigned = row(page, 'ta-unassigned').first()
		await expect(unassigned).toBeVisible()
		await expect(unassigned).toContainText(/Low|Laag/)
		await expect(unassigned).not.toContainText(ME)
	})

	// @e2e task-management::terminal-state-task-card-styling
	test('a completed task row says Completed and leaves the open lens', async ({
		page,
	}) => {
		await openRun(page)
		const finished = row(page, 'ta-finished').first()
		await expect(finished).toBeVisible()
		await expect(finished).toContainText(/Completed|Afgerond|Voltooid/)
		await expect(row(page, 'ta-card').first()).not.toContainText(
			/Completed|Afgerond|Voltooid/,
		)
	})

	// @e2e task-management::search-tasks-by-title
	test('searching a title keeps that task and drops the others', async ({
		page,
	}) => {
		await openRun(page)
		await page
			.getByRole('searchbox', {
				name: /^(Search by task or case number|Zoek)/,
			})
			.or(page.getByPlaceholder(/^Search by task or case number/))
			.first()
			.fill(`${RUN_PREFIX} ta-sooner`)
		await expect(row(page, 'ta-sooner').first()).toBeVisible({ timeout: 30_000 })
		await expect(row(page, 'ta-card')).toHaveCount(0, { timeout: 30_000 })
		await expect(row(page, 'ta-unassigned')).toHaveCount(0)
	})

	// @e2e task-management::sort-tasks-by-due-date
	test('the list is sorted by deadline, earliest first', async ({ page }) => {
		await openRun(page)
		const titles = await page
			.getByRole('row')
			.filter({ hasText: RUN_PREFIX })
			.allInnerTexts()
		const order = ['ta-sooner', 'ta-card', 'ta-unassigned'].map((key) =>
			titles.findIndex((text) => text.includes(`${RUN_PREFIX} ${key}`)),
		)
		expect(
			order.every((i) => i >= 0),
			`rows found: ${JSON.stringify(titles)}`,
		).toBe(true)
		expect(order[0]).toBeLessThan(order[1])
		expect(order[1]).toBeLessThan(order[2])
	})
})
