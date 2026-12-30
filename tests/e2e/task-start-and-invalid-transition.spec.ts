/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Task lifecycle (task-management): picking up an available task, and that an
 * available task cannot be finished without being picked up first.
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
 * An available task nobody holds yet (pooled), on a case of its own.
 *
 * @param label What the title ends in.
 * @return The task uuid.
 */
async function pooledTask(label: string): Promise<string> {
	const onCase = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} ${label} case`,
			caseType: caseTypeId,
		}),
	)
	return seedFlowTask(api, token, {
		title: `${RUN_PREFIX} ${label}`,
		objectUuid: onCase,
		state: 'available',
	} as any)
}

/**
 * Open a task's page and wait for its heading.
 *
 * @param page The page.
 * @param id The task uuid.
 * @param title The task title.
 */
async function openTask(page: Page, id: string, title: string): Promise<void> {
	await page.goto(`/apps/dossiq/tasks/${id}`)
	await dismissSupportDialog(page)
	await expect(page.getByRole('heading', { name: title }).first()).toBeVisible({
		timeout: 30_000,
	})
}

test.describe('Picking up a pooled task', () => {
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

	// @e2e task-management::start-a-task-available-to-active
	test('Pick up moves a pooled task into execution and gives it to me', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Controleer bouwtekeningen`
		const id = await pooledTask('Controleer bouwtekeningen')
		await openTask(page, id, title)
		expect((await readTask(id)).state).toBe('available')

		await page
			.getByRole('button', { name: 'Pick up', exact: true })
			.first()
			.click()

		await expect(page.getByText('In execution').first()).toBeVisible({
			timeout: 20_000,
		})
		const stored = await readTask(id)
		expect(stored.state).toBe('active')
		expect(String(stored.assignee ?? stored.assignedTo ?? '')).toBe(ME)

		// Once picked up there is nothing left to pick up.
		await page.reload()
		await expect(page.getByText('In execution').first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			page.getByRole('button', { name: 'Pick up', exact: true }),
		).toHaveCount(0)
	})
})
