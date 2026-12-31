/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * status-transition-engine REQ-TRD-02, "The status explanation reaches the
 * case": the description an administrator wrote on a status is rendered on
 * the case page while the case is in that status, in the banner row's
 * "What this status asks for" strip (manifest `case-status-declaration`, a
 * status-explainer over /available-transitions).
 *
 * `what-a-transition-declares.spec.ts` asserts the engine publishes
 * `current.statusDescription`; a strip that never read it would leave that
 * green while no handler ever saw the text. This reads the page. The control
 * is a second case in a status nobody described: it shows no explanation, so
 * the text cannot be coming from somewhere other than its own status.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DESCRIPTION = `${RUN_PREFIX} The application has arrived and nobody has looked at it yet.`

let api: APIRequestContext
let token = ''

/**
 * Open a case page.
 *
 * @param page The page.
 * @param caseId The case.
 */
async function openCase(page: Page, caseId: string) {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await dismissSupportDialog(page)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('A status explains itself on the case', () => {
	test.setTimeout(240_000)

	// @e2e status-transition-engine::the-status-explanation-reaches-the-case
	test('the description written on the status is on the case page, and a status without one shows none', async ({
		page,
	}) => {
		const described = await seedStateMachine(api, token)
		await updateObject(api, token, 'statusType', described.statusReceived, {
			description: DESCRIPTION,
		})
		const caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} status explained`,
				caseType: described.caseTypeId,
				status: described.statusReceived,
			}),
		)

		const plain = await seedStateMachine(api, token)
		await updateObject(api, token, 'statusType', plain.statusReceived, {
			description: '',
		})
		const controlId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} status not explained`,
				caseType: plain.caseTypeId,
				status: plain.statusReceived,
			}),
		)

		// THEN the description is rendered on the case.
		await openCase(page, caseId)
		const explanation = page.getByTestId('cn-status-explainer-explanation')
		await expect(explanation).toBeVisible({ timeout: 30_000 })
		await expect(explanation).toContainText(DESCRIPTION)

		// CONTROL: a case whose status carries no description shows none.
		await openCase(page, controlId)
		await expect(
			page.getByRole('heading', {
				name: `${RUN_PREFIX} status not explained`,
			}),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByTestId('cn-status-explainer-explanation'),
		).toHaveCount(0)
		await expect(page.getByText(DESCRIPTION)).toHaveCount(0)
	})
})
