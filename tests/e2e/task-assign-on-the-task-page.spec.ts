/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Assigning a task to a colleague from its page (REQ-TASK-003).
 *
 * The Assign header action opens TaskAssignDialog, which asks the task
 * engine's `assign` verb. Every outcome is read on screen first and then from
 * the engine's own record of the task, so a dialog that only closed cannot
 * pass:
 * - an available task takes the chosen colleague as its assignee;
 * - a task that is already active and held by one colleague moves to another
 *   one and stays active.
 *
 * The colleagues are accounts of this run, created through basic auth so the
 * spec does not depend on how long the admin session has been open.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser, provisioningContext } from './helpers/auth.ts'
import {
	cleanupFlowTasks,
	FLOW_TASKS_BASE,
	getRequestToken,
	objectId,
	adoptableCaseTypes,
	RUN_PREFIX,
	seedCase,
	seedFlowTask,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const SUFFIX = Date.now().toString(36)
const JAN = `jan${SUFFIX}`
const MARIA = `maria${SUFFIX}`
const PASSWORD = 'Conduction-e2e-4711!'

let api: APIRequestContext
let token = ''
let caseTypeId = ''

/**
 * Read the task back from the engine.
 *
 * @param id The task uuid.
 */
async function readTask(id: string): Promise<{ assignee?: string, state: string }> {
	const res = await api.get(`${FLOW_TASKS_BASE}/${id}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.status()).toBe(200)
	return res.json()
}

test.describe('Assigning a task on its page', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(180_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseTypes = await adoptableCaseTypes(api)
		expect(
			caseTypes.length,
			'the instance must ship a published case type',
		).toBeGreaterThan(0)
		caseTypeId = objectId(caseTypes[0])
		const provisioning = await provisioningContext(playwright, String(baseURL))
		try {
			await ensureUser(provisioning, '', JAN, PASSWORD)
			await ensureUser(provisioning, '', MARIA, PASSWORD)
		} finally {
			await provisioning.dispose()
		}
	})

	test.afterAll(async () => {
		await cleanupFlowTasks(api, token).catch(() => undefined)
		await api?.dispose()
	})

	/**
	 * Open the task page, press Assign and give the dialog a colleague.
	 *
	 * @param page The page.
	 * @param id   The task uuid.
	 * @param title The task title.
	 * @param uid  The colleague to pick.
	 */
	async function assignThroughTheDialog(page: import('@playwright/test').Page, id: string, title: string, uid: string): Promise<void> {
		await page.goto(`/apps/dossiq/tasks/${id}`)
		await dismissSupportDialog(page)
		await expect(
			page.getByRole('heading', { name: title }).first(),
		).toBeVisible({ timeout: 30_000 })
		await page.getByRole('button', { name: 'More', exact: true }).first().click()
		await page.getByRole('menuitem', { name: /^Assign/ }).click()
		const dialog = page.getByTestId('task-assign-dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await dialog.getByLabel('Colleague').fill(uid)
		await dialog.getByTestId('task-assign-result').first().click()
		await dialog.getByTestId('task-assign-confirm').click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
	}

	// @e2e task-management::assign-a-task-to-a-user
	test('an available task takes the chosen colleague as its assignee', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Controleer bouwtekeningen (assign)`
		const onCase = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} assign case`,
				caseType: caseTypeId,
			}),
		)
		const id = await seedFlowTask(api, token, {
			title,
			objectUuid: onCase,
			state: 'available',
		} as any)
		expect((await readTask(id)).assignee ?? '').toBe('')

		await assignThroughTheDialog(page, id, title, JAN)

		await expect
			.poll(async () => (await readTask(id)).assignee, { timeout: 30_000 })
			.toBe(JAN)
	})

	// @e2e task-management::reassign-a-task-to-a-different-user
	test('an active task moves to another colleague and stays active', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Review documenten (reassign)`
		const onCase = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} reassign case`,
				caseType: caseTypeId,
			}),
		)
		const id = await seedFlowTask(api, token, {
			title,
			objectUuid: onCase,
			assignee: JAN,
			state: 'active',
		} as any)
		expect((await readTask(id)).assignee).toBe(JAN)

		await assignThroughTheDialog(page, id, title, MARIA)

		await expect
			.poll(async () => (await readTask(id)).assignee, { timeout: 30_000 })
			.toBe(MARIA)
		expect((await readTask(id)).state).toBe('active')
	})
})
