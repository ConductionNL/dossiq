/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Updating a task's description from the task page (task-management).
 *
 * An available task is opened, Edit is pressed, the description is changed and
 * saved. The page then shows the new description, the engine's stored task
 * carries it, and cancelling the dialog instead leaves the stored text alone.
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
const NEW_TEXT = 'Controleer bouwtekeningen inclusief constructieberekening'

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
 * An available task on a case of its own.
 *
 * @param label The title suffix.
 * @return The task uuid and title.
 */
async function availableTask(label: string): Promise<{ id: string; title: string }> {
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

test.describe("Updating a task's description on its page", () => {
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

	// @e2e task-management::update-a-task-s-description
	test('saving a new description stores it and the page shows it', async ({
		page,
	}) => {
		const { id, title } = await availableTask('Beschrijving wijzigen')
		await page.goto(`/apps/dossiq/tasks/${id}`)
		await dismissSupportDialog(page)
		await expect(page.getByRole('heading', { name: title }).first()).toBeVisible(
			{
				timeout: 30_000,
			},
		)

		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page.getByRole('dialog')
		await dialog.locator('#cn-form-description').fill(NEW_TEXT)
		await dialog.getByRole('button', { name: 'Save' }).click()

		await expect(page.getByText(NEW_TEXT).first()).toBeVisible({
			timeout: 20_000,
		})
		expect((await readTask(id)).description).toBe(NEW_TEXT)
		await page.reload()
		await expect(page.getByText(NEW_TEXT).first()).toBeVisible({
			timeout: 30_000,
		})
	})

	// @e2e task-management::update-a-task-s-description
	test('cancelling the edit leaves the stored description alone', async ({
		page,
	}) => {
		const { id, title } = await availableTask('Beschrijving behouden')
		await page.goto(`/apps/dossiq/tasks/${id}`)
		await dismissSupportDialog(page)
		await expect(page.getByRole('heading', { name: title }).first()).toBeVisible(
			{
				timeout: 30_000,
			},
		)

		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page.getByRole('dialog')
		await dialog.locator('#cn-form-description').fill(NEW_TEXT)
		await dialog.getByRole('button', { name: 'Cancel' }).click()

		await expect(dialog).toHaveCount(0, { timeout: 10_000 })
		expect((await readTask(id)).description).toBe('Controleer bouwtekeningen')
		await expect(page.getByText(NEW_TEXT)).toHaveCount(0)
	})
})
