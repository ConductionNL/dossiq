/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * status-transition-engine, "The handler reads the guidance while choosing":
 * the explanation an administrator wrote on a transition stands beside that
 * transition in the case page's lifecycle dialog, where the handler picks it.
 *
 * Nothing is staged: the case type's workflow template declares the
 * transition with its explanation, as an administrator's would, and the
 * engine's available-transitions answer carries it to the page.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const GUIDANCE = 'Check the drawings before you send this out.'

let api: APIRequestContext
let token = ''
let withGuidance = ''
let without = ''

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(240_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	// GIVEN a transition with an explanation written by an administrator.
	const explained = await seedStateMachine(api, token)
	await createObject(api, token, 'workflowTemplate', {
		title: `${RUN_PREFIX} Workflow with an explanation`,
		caseType: explained.caseTypeId,
		isActive: true,
		isDraft: false,
		version: 2,
		transitions: JSON.stringify([
			{
				id: 't1',
				label: 'Start behandeling',
				fromStatus: explained.statusReceived,
				toStatus: explained.statusInProgress,
				guards: [],
				explanation: GUIDANCE,
			},
		]),
	})
	withGuidance = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Met toelichting`,
			caseType: explained.caseTypeId,
			status: explained.statusReceived,
			assignee: 'admin',
		}),
	)

	// And, for contrast, the same move with no explanation of its own.
	const plain = await seedStateMachine(api, token)
	without = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Zonder toelichting`,
			caseType: plain.caseTypeId,
			status: plain.statusReceived,
			assignee: 'admin',
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('A transition declares what the handler should know', () => {
	test.setTimeout(180_000)

	/**
	 * Open the lifecycle dialog on a case and return the move's row.
	 *
	 * @param page The page.
	 * @param id   The case.
	 */
	async function moveRow(page, id: string) {
		await page.goto(`/index.php/apps/dossiq/cases/${id}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 60_000,
		})
		await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
		await expect(page.getByTestId('case-acts-list')).toBeVisible({
			timeout: 30_000,
		})
		return page
			.getByTestId('case-acts-dialog')
			.locator('label')
			.filter({ hasText: 'Start behandeling' })
	}

	// @e2e status-transition-engine::the-handler-reads-the-guidance-while-choosing
	test("the administrator's explanation stands beside the transition in the lifecycle dialog", async ({
		page,
	}) => {
		// WHEN a handler opens the transition list, THEN the explanation is
		// readable beside the transition.
		const row = await moveRow(page, withGuidance)
		await expect(row).toContainText(GUIDANCE)
		await expect(
			page.getByTestId('case-acts-dialog').getByRole('radio', {
				name: new RegExp(`Start behandeling ${GUIDANCE}`),
			}),
		).toBeVisible()

		// A move without its own explanation keeps the general line.
		const plain = await moveRow(page, without)
		await expect(plain).toContainText('The next status of the case type.')
		await expect(plain).not.toContainText(GUIDANCE)
	})
})
