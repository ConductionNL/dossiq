/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Setting a due date on a task from the task page (task-management).
 *
 * A task without a deadline is opened, Edit is pressed, a due date is chosen
 * and saved. The engine's stored task then carries that date, and the date is
 * still there when the page is loaded again and Edit is reopened. Cancelling
 * the dialog instead leaves the task without a deadline.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	adoptableCaseTypes,
	cleanupFlowTasks,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedFlowTask,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const ME = process.env.ADMIN_USER ?? 'admin'
const FLOW_TASKS_BASE = '/index.php/apps/openregister/api/flow-tasks'
const DUE_DAY = '2031-02-26'

let api: APIRequestContext
let token = ''
let caseTypeId = ''

/**
 * The task as the engine stores it.
 *
 * @param id The task uuid.
 * @return The stored task.
 */
async function readTask(id: string): Promise<any> {
	const res = await api.get(`${FLOW_TASKS_BASE}/${id}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.ok()).toBeTruthy()
	return res.json()
}

/**
 * An available task, with no due date, on a case of its own.
 *
 * @param label The title suffix.
 * @return The task uuid and title.
 */
async function taskWithoutDeadline(
	label: string,
): Promise<{ id: string; title: string }> {
	const onCase = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} ${label} case`,
			caseType: caseTypeId,
		}),
	)
	const title = `${RUN_PREFIX} ${label}`
	const id = await seedFlowTask(api, token, {
		title,
		objectUuid: onCase,
		assignee: ME,
		state: 'available',
		description: 'Controleer bouwtekeningen',
	} as any)
	return { id, title }
}

test.describe('Setting a due date on a task page', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(120_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseTypes = await adoptableCaseTypes(api)
		expect(caseTypes.length).toBeGreaterThan(0)
		caseTypeId = objectId(caseTypes[0])
	})

	test.afterAll(async () => {
		await cleanupFlowTasks(api, token).catch(() => undefined)
		await api?.dispose()
	})

	// @e2e task-management::set-a-due-date-on-a-task
	test('saving a due date stores it on the task and the form shows it again', async ({
		page,
	}) => {
		const { id, title } = await taskWithoutDeadline('Deadline zetten')
		expect((await readTask(id)).dueAt ?? null).toBeNull()
		await page.goto(`/apps/dossiq/tasks/${id}`)
		await dismissSupportDialog(page)
		await expect(page.getByRole('heading', { name: title }).first()).toBeVisible(
			{
				timeout: 30_000,
			},
		)

		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page.getByRole('dialog')
		await dialog.locator('#cn-form-dueAt').fill(DUE_DAY)
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toHaveCount(0, { timeout: 20_000 })

		await expect
			.poll(async () => String((await readTask(id)).dueAt ?? ''))
			.toContain(DUE_DAY)

		await page.reload()
		await expect(page.getByRole('heading', { name: title }).first()).toBeVisible(
			{
				timeout: 30_000,
			},
		)
		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		await expect(page.getByRole('dialog').locator('#cn-form-dueAt')).toHaveValue(
			DUE_DAY,
			{
				timeout: 20_000,
			},
		)
	})

	// @e2e task-management::set-a-due-date-on-a-task
	test('cancelling the edit leaves the task without a deadline', async ({
		page,
	}) => {
		const { id, title } = await taskWithoutDeadline('Deadline laten')
		await page.goto(`/apps/dossiq/tasks/${id}`)
		await dismissSupportDialog(page)
		await expect(page.getByRole('heading', { name: title }).first()).toBeVisible(
			{
				timeout: 30_000,
			},
		)

		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page.getByRole('dialog')
		await dialog.locator('#cn-form-dueAt').fill(DUE_DAY)
		await dialog.getByRole('button', { name: 'Cancel' }).click()

		await expect(dialog).toHaveCount(0, { timeout: 10_000 })
		expect((await readTask(id)).dueAt ?? null).toBeNull()
	})
})
