/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * status-transition-engine REQ-SDC-01, "A derived status is not offered as a
 * choice", in the case page's "What you can do with this case" dialog: a
 * status that declares the conditions under which a case is in it is a fact
 * about the file, not a move, so the handler is not offered it; a status of
 * the same case type that declares no conditions is still offered.
 *
 * `what-a-status-declares.spec.ts` asserts the engine's answer leaves the move
 * out. A dialog that built its list from the workflow template instead of from
 * that answer would still offer it; this reads the dialog.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	patchObject,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	updateObject,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const USER = process.env.ADMIN_USER || 'admin'

let api: APIRequestContext
let token = ''

/**
 * Open the case page and its "What you can do" dialog.
 *
 * @param page The page.
 * @param caseId The case.
 * @return The dialog's list of acts.
 */
async function openActs(page: Page, caseId: string) {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await dismissSupportDialog(page)
	await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
	const list = page.getByTestId('case-acts-list')
	await expect(list).toBeVisible({ timeout: 25_000 })
	return list
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('A derived status is a fact, not a choice', () => {
	test.setTimeout(240_000)

	// @e2e status-transition-engine::a-derived-status-is-not-offered-as-a-choice
	test('the dialog does not offer the derived status, and still offers the one without conditions', async ({
		page,
	}) => {
		const machine = await seedStateMachine(api, token)
		// Two moves out of Ontvangen: t1 into the status that will be derived,
		// t3 into one that declares nothing.
		await createObject(api, token, 'workflowTemplate', {
			title: `${RUN_PREFIX} Workflow with a derived status`,
			caseType: machine.caseTypeId,
			isActive: true,
			isDraft: false,
			version: 2,
			transitions: JSON.stringify([
				{
					id: 't1',
					label: `${RUN_PREFIX} Naar behandeling`,
					fromStatus: machine.statusReceived,
					toStatus: machine.statusInProgress,
					guards: [],
				},
				{
					id: 't3',
					label: `${RUN_PREFIX} Direct afhandelen`,
					fromStatus: machine.statusReceived,
					toStatus: machine.statusDone,
					guards: [],
				},
			]),
		})
		// One active definition per route, as what-a-transition-declares does.
		await patchObject(
			api,
			token,
			'workflowTemplate',
			machine.workflowTemplateId,
			{ isActive: false },
		)

		const caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} derived status not a choice`,
				caseType: machine.caseTypeId,
				assignee: USER,
				status: machine.statusReceived,
			}),
		)

		// CONTROL: before the status declares conditions, both moves are offered.
		let list = await openActs(page, caseId)
		await expect(list.locator('input[value="transition:t1"]')).toBeEnabled({
			timeout: 20_000,
		})
		await expect(list.locator('input[value="transition:t3"]')).toBeEnabled()

		// GIVEN the status declares when a case is in it...
		await updateObject(api, token, 'statusType', machine.statusInProgress, {
			derivedWhen: [
				{
					kind: 'fieldPresent',
					field: 'description',
					label: `${RUN_PREFIX} the case summary`,
				},
			],
		})

		// ...THEN it is not offered as a choice...
		list = await openActs(page, caseId)
		await expect(list.locator('input[value="transition:t3"]')).toBeEnabled({
			timeout: 20_000,
		})
		await expect(
			list.locator('input[value="transition:t1"]:enabled'),
		).toHaveCount(0)
		// ...AND the status that declares no conditions is still offered (t3, above).
	})
})
