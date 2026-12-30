/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Starting a task on the task page (task-management): an available task, once
 * picked up, is in execution and assigned to the person who picked it up.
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

let api: APIRequestContext
let token = ''
let caseTypeId = ''

test.describe('Starting a task on its page', () => {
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
	test('Pick up moves an available task into execution and assigns it to me', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Controleer bouwtekeningen (start)`
		const onCase = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} start case`,
				caseType: caseTypeId,
			}),
		)
		const id = await seedFlowTask(api, token, {
			title,
			objectUuid: onCase,
			state: 'available',
		} as any)

		await page.goto(`/apps/dossiq/tasks/${id}`)
		await dismissSupportDialog(page)
		await expect(page.getByRole('heading', { name: title }).first()).toBeVisible(
			{ timeout: 30_000 },
		)
		await expect(page.getByText('In execution')).toHaveCount(0)
		const before = await api.get(`${FLOW_TASKS_BASE}/${id}`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect((await before.json()).state).toBe('available')

		await page
			.getByRole('button', { name: /^Pick up/ })
			.first()
			.click()

		await expect(page.getByText('In execution').first()).toBeVisible({
			timeout: 20_000,
		})
		const res = await api.get(`${FLOW_TASKS_BASE}/${id}`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(res.ok()).toBeTruthy()
		const stored = await res.json()
		expect(stored.state).toBe('active')
		expect(String(stored.assignee ?? stored.assignedTo ?? '')).toBe(ME)
	})
})
