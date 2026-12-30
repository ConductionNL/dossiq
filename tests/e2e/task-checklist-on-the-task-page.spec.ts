/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Three task-management scenarios, on the task page's Checklist card:
 * ticking an item, the progress it shows, and that a fully ticked checklist
 * does not finish the task.
 *
 * The task is seeded IN THE ENGINE with a three-item checklist, active and
 * assigned to the signed-in user, so the card is writable.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupFlowTasks,
	getRequestToken,
	RUN_PREFIX,
	seedFlowTask,
} from './helpers/fixtures.ts'

const ME = process.env.ADMIN_USER ?? 'admin'
const FLOW_TASKS_BASE = '/index.php/apps/openregister/api/flow-tasks'
const ITEMS = [
	{ id: 'cl-a', label: 'Controleer volledigheid formulier', checked: false },
	{ id: 'cl-b', label: 'Verifieer bijlagen', checked: false },
	{ id: 'cl-c', label: 'Check regelgeving', checked: false },
]

let api: APIRequestContext
let token = ''
let taskId = ''

/** The task as the engine stores it. */
async function readTask(): Promise<any> {
	const res = await api.get(`${FLOW_TASKS_BASE}/${taskId}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.ok()).toBeTruthy()
	return res.json()
}

test.describe('The checklist on the task page', () => {
	test.setTimeout(180_000)
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(120_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		taskId = await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} checklist-task`,
			assignee: ME,
			state: 'active',
			checklist: ITEMS,
		} as any)
	})

	test.afterAll(async () => {
		await cleanupFlowTasks(api, token).catch(() => undefined)
		await api?.dispose()
	})

	// @e2e task-management::check-off-a-checklist-item
	test('ticking an item stores it and shows the progress', async ({ page }) => {
		await page.goto(`/apps/dossiq/tasks/${taskId}`)
		const first = page.getByRole('checkbox', { name: ITEMS[0].label })
		await expect(first).toBeVisible({ timeout: 30_000 })
		await expect(first).not.toBeChecked()
		await expect(page.getByText('0 of 3 done')).toBeVisible()

		await page.getByText(ITEMS[0].label, { exact: true }).click()

		await expect(page.getByText('1 of 3 done')).toBeVisible({ timeout: 15_000 })
		await expect(first).toBeChecked()
		const stored = (await readTask()).checklist as Array<{
			id: string
			checked: boolean
		}>
		expect(stored.find((i) => i.id === 'cl-a')?.checked).toBe(true)
		expect(stored.find((i) => i.id === 'cl-b')?.checked).toBe(false)
	})

	// @e2e task-management::checklist-completion-does-not-auto-complete-the-task
	test('a fully ticked checklist leaves the task active', async ({ page }) => {
		await page.goto(`/apps/dossiq/tasks/${taskId}`)
		const box = (id: string) =>
			page.getByRole('checkbox', {
				name: ITEMS.find((i) => i.id === id)!.label,
			})
		await expect(box('cl-b')).toBeVisible({ timeout: 30_000 })
		await page.getByText(ITEMS[1].label, { exact: true }).click()
		await expect(page.getByText('2 of 3 done')).toBeVisible({ timeout: 15_000 })
		await page.getByText(ITEMS[2].label, { exact: true }).click()
		await expect(page.getByText('3 of 3 done')).toBeVisible({ timeout: 15_000 })

		expect(
			(await readTask()).state,
			'ticking every item must not complete the task',
		).toBe('active')
		await page.reload()
		await expect(page.getByText('3 of 3 done')).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByRole('button', { name: /^Finish/ }).first(),
		).toBeVisible()
	})
})
