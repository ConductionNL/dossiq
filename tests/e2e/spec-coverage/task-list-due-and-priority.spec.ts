/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 spec-coverage tests for the task list: setting a due date and the
 * priority sort order (openspec/specs/task-management/spec.md).
 *
 * The list is the engine's inbox, so tasks are seeded through the engine and
 * the list is narrowed to this file's own rows by a search on RUN_PREFIX plus
 * a per-file token. Rows are read out of the page, never out of the API.
 */

import type { Page } from '@playwright/test'
import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupFlowTasks,
	FLOW_TASKS_BASE,
	getRequestToken,
	RUN_PREFIX,
	seedFlowTask,
} from '../helpers/fixtures.ts'
import { openHeaderActionsMenu, PAGE_LOAD } from '../helpers/nav.ts'

const TOKEN = `${RUN_PREFIX} dueprio`

/**
 * Open the task list with this file's rows only.
 *
 * The month window the list opens on is lifted, as a reader would, and the
 * search keeps the 25-row page to the rows seeded here.
 *
 * @param page The page.
 */
async function openOwnTasks(page: Page): Promise<void> {
	await page.goto('/index.php/apps/dossiq/tasks', PAGE_LOAD)
	const clearAll = page.getByRole('button', { name: /^(Clear all|Alles wissen)$/ })
	await expect(clearAll.first()).toBeVisible({ timeout: 30_000 })
	await clearAll.first().click()
	await page
		.getByRole('searchbox')
		.or(page.getByPlaceholder(/search|zoek/i))
		.first()
		.fill(TOKEN)
}

test.describe('Task list: due date and priority order', () => {
	test.setTimeout(180_000)
	let api: APIRequestContext
	let csrf = ''

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		csrf = await getRequestToken(api)
	})

	test.afterAll(async () => {
		if (api === undefined) return
		await cleanupFlowTasks(api, csrf)
		await api.dispose()
	})

	// @e2e openspec/specs/task-management/spec.md#priority-affects-sort-order
	test('the list sorted by priority puts urgent before high before normal', async ({
		page,
	}) => {
		// The due dates are chosen so the list's own opening order (latest due
		// first) is high, urgent, normal: neither the expected ranking, nor
		// alphabetical either way. Only a real priority ranking can produce
		// urgent, high, normal.
		const assignee = process.env.ADMIN_USER ?? 'admin'
		for (const [title, priority, dueAt] of [
			['Verzamel info', 'normal', '2099-02-20T09:00:00+00:00'],
			['Draft besluit', 'urgent', '2099-02-24T09:00:00+00:00'],
			['Review documenten', 'high', '2099-02-28T09:00:00+00:00'],
		] as const) {
			await seedFlowTask(api, csrf, {
				title: `${TOKEN} ${title}`,
				assignee,
				state: 'active',
				priority,
				dueAt,
			})
		}

		await openOwnTasks(page)
		const rows = page.locator('tbody tr').filter({ hasText: TOKEN })
		await expect(rows).toHaveCount(3, { timeout: 30_000 })
		const titles = async (): Promise<string> =>
			(await rows.locator('td:nth-child(2)').allInnerTexts())
				.map((t) => t.replace(TOKEN, '').trim())
				.join('|')
		await expect
			.poll(titles, { message: 'the list opens latest due first' })
			.toBe('Review documenten|Draft besluit|Verzamel info')

		// Sort by the Priority column, as a reader does: each click moves to the
		// next direction, so one of the first two lands on the ranking.
		const header = page.getByRole('columnheader', {
			name: /^(Priority|Prioriteit)\b/,
		})
		const urgentFirst = 'Draft besluit|Review documenten|Verzamel info'
		let reached = false
		for (let click = 0; click < 3 && !reached; click++) {
			await header.click()
			reached = await expect
				.poll(titles, { timeout: 8_000 })
				.toBe(urgentFirst)
				.then(
					() => true,
					() => false,
				)
		}
		expect(reached, 'sorted by priority the order is urgent, high, normal').toBe(
			true,
		)
	})

	// @e2e openspec/specs/task-management/spec.md#set-a-due-date-on-a-task
	test('setting a due date on an undated task shows the date on the task', async ({
		page,
	}) => {
		const title = `${TOKEN} Controleer bouwtekeningen`
		const id = await seedFlowTask(api, csrf, {
			title,
			assignee: process.env.ADMIN_USER ?? 'admin',
			state: 'enabled',
			priority: 'normal',
		})
		await page.goto(`/index.php/apps/dossiq/tasks/${id}`, PAGE_LOAD)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible(PAGE_LOAD)

		const verb = page.getByTestId('cn-detail-page-verb-edit')
		if (
			await verb.waitFor({ state: 'visible', timeout: 15_000 }).then(
				() => true,
				() => false,
			)
		) {
			await verb.click()
		} else {
			await openHeaderActionsMenu(page)
			await page.getByRole('menuitem', { name: /^Edit/ }).first().click()
		}
		const dialog = page.getByRole('dialog').filter({
			has: page.locator('[data-testid-modal="cn-form-dialog"]'),
		})
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await dialog
			.locator('[data-cn-field="dueAt"] input')
			.first()
			.fill('2099-02-26')
		await dialog
			.getByRole('button', { name: /^(Save|Opslaan|Update)/ })
			.last()
			.click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		// The date is stored on the task: the engine now answers the due instant.
		await expect
			.poll(
				async () => {
					const res = await api.get(`${FLOW_TASKS_BASE}/${id}`)
					return res.ok() ? String((await res.json()).dueAt ?? '') : ''
				},
				{ timeout: 20_000 },
			)
			.toContain('2099-02-26')

		// And a reader sees it: the list row for the task carries a due label.
		await openOwnTasks(page)
		const row = page.locator('tbody tr').filter({ hasText: title })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText(/Due in \d+ days|Vervalt over \d+ dagen/i)
	})
})
