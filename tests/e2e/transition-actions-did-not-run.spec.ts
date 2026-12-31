/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * status-transition-engine REQ-STE-14, "A transition that moved without all
 * of its actions says so": a handler who confirms a transition in the case
 * page's dialog, and whose answer lists failed automatic actions, is warned
 * how many did not run, and the dialog closes on the moved case.
 *
 * WHAT IS STAGED. The scenario's GIVEN is an answer listing two failed
 * actions, which this instance's seeded case type does not produce (it
 * declares no automatic action that can fail on demand). So the move is the
 * REAL transition through the engine, and only its answer gets two
 * `failedActions` entries before the page reads it. The dialog, the warning,
 * the close and the page refresh run as shipped; the case's stored status is
 * read back, because the move itself must have happened.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let caseId = ''
let inProgress = ''
let inProgressName = ''

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(240_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const machine = await seedStateMachine(api, token)
	inProgress = machine.statusInProgress
	inProgressName = String((await showObject(api, 'statusType', inProgress)).name)
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Acties die niet liepen`,
			description: 'Twee acties',
			caseType: machine.caseTypeId,
			assignee: 'admin',
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('A transition that moved without all of its actions says so', () => {
	test.setTimeout(180_000)

	// @e2e status-transition-engine::the-handler-is-told-how-many-actions-did-not-run
	test('two failed actions in the answer: a warning says two did not run, the dialog closes, the page shows the new status', async ({
		page,
	}) => {
		await page.route(
			`**/apps/dossiq/api/case/${caseId}/transition`,
			async (route) => {
				if (route.request().method() !== 'POST') {
					await route.fallback()
					return
				}
				const response = await route.fetch()
				const body = await response.json()
				body.failedActions = [
					{
						action: 'send-confirmation',
						error: 'mail server unreachable',
					},
					{ action: 'create-task', error: 'task engine refused' },
				]
				await route.fulfill({ response, json: body })
			},
		)

		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 60_000,
		})

		// GIVEN the handler confirms a transition in the case-page dialog.
		await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
		const dialog = page.getByTestId('case-acts-dialog')
		await expect(page.getByTestId('case-acts-list')).toBeVisible({
			timeout: 30_000,
		})
		await dialog
			.getByRole('radio', { name: /^Start behandeling/ })
			.check({ force: true })
		await dialog
			.getByRole('textbox', { name: 'Reason' })
			.fill('Aanvraag is compleet')
		const moved = page.waitForResponse(
			(res) =>
				res.url().includes(`/api/case/${caseId}/transition`)
				&& res.request().method() === 'POST',
		)
		await page.getByTestId('case-acts-confirm').click()
		expect((await moved).ok()).toBeTruthy()

		// THEN a warning says two automatic actions did not run ...
		// (the toast; the same sentence is also logged for screen readers as "Warning: ...")
		await expect(
			page.getByText(
				'You moved the case, but 2 automatic actions did not run. Its status record shows which.',
				{ exact: true },
			),
		).toBeVisible(PAGE_LOAD)
		// ... the dialog closes ...
		await expect(dialog).toBeHidden(PAGE_LOAD)
		// ... and the page shows the case where the move put it.
		await expect(page.getByTestId('cn-detail-page')).toContainText(
			inProgressName.replace(`${RUN_PREFIX} `, ''),
			PAGE_LOAD,
		)
		expect(String((await showObject(api, 'case', caseId)).status)).toBe(
			inProgress,
		)
	})
})
