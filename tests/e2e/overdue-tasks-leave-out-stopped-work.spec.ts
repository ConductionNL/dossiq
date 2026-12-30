/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Overdue means open work past its due date, never work somebody stopped.
 *
 * Two of the signed-in user's tasks on one case, both due three days ago:
 * one still open, one stopped (the engine's `cancel`, which terminates it).
 * The Overdue lens on Tasks and the open-tasks list on My work must show the
 * first and leave the second out. The open task is the control: without it,
 * "the stopped task is absent" would also pass on a lens that showed nothing.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupFlowTasks,
	cleanupRunObjects,
	getRequestToken,
	invokeFlowTask,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedFlowTask,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const ME = process.env.ADMIN_USER ?? 'admin'

/** Three days ago, at nine. */
function threeDaysAgo(): string {
	const at = new Date()
	at.setDate(at.getDate() - 3)
	at.setHours(9, 0, 0, 0)
	return at.toISOString()
}

const OPEN = `${RUN_PREFIX} overdue-open`
const STOPPED = `${RUN_PREFIX} overdue-stopped`

test.describe.serial('Overdue leaves out stopped work', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api: APIRequestContext = await playwright.request.newContext({
			baseURL,
		})
		const token = await getRequestToken(api)
		const machine = await seedStateMachine(api, token)
		const caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} overdue-case`,
				caseType: machine.caseTypeId,
				status: machine.statusReceived,
				assignee: ME,
			}),
		)

		await seedFlowTask(api, token, {
			title: OPEN,
			objectUuid: caseId,
			assignee: ME,
			state: 'active',
			dueAt: threeDaysAgo(),
		})
		const stopped = await seedFlowTask(api, token, {
			title: STOPPED,
			objectUuid: caseId,
			assignee: ME,
			state: 'active',
			dueAt: threeDaysAgo(),
		})
		const cancelled = await invokeFlowTask(api, token, stopped, 'cancel')
		expect(String(cancelled?.state ?? ''), 'the engine stopped the task').toBe(
			'terminated',
		)
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api: APIRequestContext = await playwright.request.newContext({
			baseURL,
		})
		const token = await getRequestToken(api)
		await cleanupFlowTasks(api, token)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	/** A task's row in the table, by its title. */
	function row(page: Page, title: string) {
		return page.getByRole('row').filter({ hasText: title })
	}

	// @e2e task-management::terminated-or-disabled-tasks-are-not-shown-as-overdue
	test('the Overdue lens on Tasks lists the open task and not the stopped one', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/dossiq/tasks', PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByRole('table')).toBeVisible({ timeout: 30_000 })
		const clearAll = page
			.getByRole('button', { name: /^(Clear all|Alles wissen)$/ })
			.or(page.getByRole('link', { name: /^(Clear all|Alles wissen)$/ }))
		if (
			await clearAll
				.first()
				.isVisible()
				.catch(() => false)
		) {
			await clearAll.first().click()
		}

		// Under All, both are on the list: the stopped one reads as stopped.
		await page.getByRole('button', { name: /^(All|Alle)$/ }).click()
		await page
			.getByPlaceholder(/^(Search in this list|Zoek in deze lijst)/)
			.fill(RUN_PREFIX)
		await expect(row(page, OPEN)).toBeVisible({ timeout: 30_000 })
		await expect(
			row(page, STOPPED),
			'the stopped task is in the index at all',
		).toBeVisible({ timeout: 30_000 })

		await page.getByRole('button', { name: /^(Overdue|Te laat)$/ }).click()
		await expect(
			row(page, OPEN),
			'the open task past its due date is overdue',
		).toBeVisible({ timeout: 30_000 })
		await expect(
			row(page, STOPPED),
			'the stopped task is not overdue',
		).toHaveCount(0)
	})

	// @e2e task-management::overdue-task-in-my-work-view
	test('My work lists the overdue open task, past due, and leaves the stopped one out', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/dossiq/', PAGE_LOAD)
		await dismissSupportDialog(page)

		const open = page
			.getByRole('link', { name: new RegExp(OPEN) })
			.or(page.getByText(OPEN))
			.first()
		await expect(open, 'the overdue task is on My work').toBeVisible({
			timeout: 30_000,
		})
		const line = page.locator('li, tr').filter({ hasText: OPEN }).first()
		await expect(line, 'it says it is past due').toContainText(
			/(overdue|ago|te laat|geleden)/i,
		)
		await expect(
			page.getByText(STOPPED),
			'the stopped task is not on My work',
		).toHaveCount(0)
	})
})
