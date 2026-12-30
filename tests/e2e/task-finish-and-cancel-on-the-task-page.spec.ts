/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Task lifecycle on the task page (task-management): finishing an active task,
 * cancelling one, and that a finished task offers no way back to active.
 *
 * Each task is seeded IN THE ENGINE, active and assigned to the signed-in
 * user, so the page offers the engine's verbs.
 */

import type { APIRequestContext, Page } from '@playwright/test'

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
 * A task in execution, assigned to me.
 *
 * @param label What the title ends in.
 * @return The task uuid.
 */
async function activeTask(label: string): Promise<string> {
	// On a case of its own: dossiq's Finish and Cancel routes guard the case
	// a task hangs off, and refuse a task that is on none.
	const onCase = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} ${label} case`,
			caseType: caseTypeId,
		}),
	)
	return seedFlowTask(api, token, {
		title: `${RUN_PREFIX} ${label}`,
		objectUuid: onCase,
		assignee: ME,
		state: 'active',
	} as any)
}

/**
 * Open a task's page and wait for its state pill.
 *
 * @param page The page.
 * @param id   The task uuid.
 * @param title The task title.
 */
async function openTask(page: Page, id: string, title: string): Promise<void> {
	await page.goto(`/apps/dossiq/tasks/${id}`)
	await dismissSupportDialog(page)
	await expect(page.getByRole('heading', { name: title }).first()).toBeVisible({
		timeout: 30_000,
	})
}

test.describe('Finishing and cancelling a task on its page', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(120_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseTypes = await adoptableCaseTypes(api)
		expect(
			caseTypes.length,
			'the instance must ship a published case type',
		).toBeGreaterThan(0)
		caseTypeId = objectId(caseTypes[0])
	})

	test.afterAll(async () => {
		await cleanupFlowTasks(api, token).catch(() => undefined)
		await api?.dispose()
	})

	// @e2e task-management::complete-a-task-active-to-completed
	test('Finish completes an active task, stamps the completion, and leaves no way back', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Controleer bouwtekeningen`
		const id = await activeTask('Controleer bouwtekeningen')
		await openTask(page, id, title)
		await expect(page.getByText('In execution').first()).toBeVisible()

		const before = Date.now()
		await page
			.getByRole('button', { name: /^Finish/ })
			.first()
			.click()
		const confirm = page
			.getByRole('dialog')
			.getByRole('button', { name: /^Finish/ })
		if (await confirm.isVisible({ timeout: 3000 }).catch(() => false)) {
			await confirm.click()
		}

		await expect(page.getByText('Done', { exact: true }).first()).toBeVisible({
			timeout: 20_000,
		})
		const stored = await readTask(id)
		expect(stored.state).toBe('completed')
		const completedAt = Date.parse(
			String(stored.completedAt ?? stored.completedDate ?? ''),
		)
		expect(
			Number.isNaN(completedAt),
			`completion stamp: ${JSON.stringify(stored)}`,
		).toBe(false)
		expect(completedAt).toBeGreaterThanOrEqual(before - 120_000)

		// A finished task offers no verb that would put it back in execution.
		await page.reload()
		await expect(page.getByText('Done', { exact: true }).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			page.getByRole('button', { name: /^(Finish|Pick up|Start)/ }),
		).toHaveCount(0)
		expect((await readTask(id)).state).toBe('completed')
	})

	// @e2e task-management::terminate-a-task
	test('Cancel task stops an active task, and it stays readable', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Locatiebezoek plannen`
		const id = await activeTask('Locatiebezoek plannen')
		await openTask(page, id, title)

		await page.getByRole('button', { name: 'More', exact: true }).first().click()
		await page.getByRole('menuitem', { name: /Cancel task/ }).click()
		const dialog = page.getByRole('dialog')
		if (await dialog.isVisible({ timeout: 3000 }).catch(() => false)) {
			const reason = dialog.getByRole('textbox').first()
			if (await reason.isVisible().catch(() => false)) {
				await reason.fill('Niet meer nodig na telefonisch contact')
			}
			await dialog
				.getByRole('button', { name: /^(Cancel task|Stop|Confirm)/ })
				.last()
				.click()
		}

		await expect(page.getByText('Stopped', { exact: true }).first()).toBeVisible(
			{ timeout: 20_000 },
		)
		expect((await readTask(id)).state).toBe('terminated')

		// Not deleted: the page still opens it.
		await page.reload()
		await expect(page.getByRole('heading', { name: title }).first()).toBeVisible(
			{ timeout: 30_000 },
		)
		await expect(
			page.getByText('Stopped', { exact: true }).first(),
		).toBeVisible()
	})
})
