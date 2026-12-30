/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-14 (CM-14d): a status change that needs a document the case does not
 * have is refused on the case page, and the refusal names the document.
 *
 * The case type's workflow guards the move from Ontvangen to In behandeling
 * with a `requiredDocument` guard. The case has no file of that type, so the
 * Timeline ("Case progress") draws that stage disabled and blocked, with the
 * missing document named under it; clicking it leaves the case where it was.
 * The next status after it, which no move reaches from Ontvangen, stays
 * unreachable as well, and the case's current stage is still the first.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

// The case's own fields: 'Core case data' in the full structure profile,
// 'Case details' in the simple profile a fresh instance starts with
// (tests/e2e/helpers/case-panels.ts, CASE_PANELS.data).
const CASE_DATA_CARD = /^(Core case data|Case details)$/

let api: APIRequestContext
let token = ''
let sm: StateMachine

/** The document type the guarded move asks for and the case lacks. */
const REQUIRED_DOC = `${RUN_PREFIX} Welstandsadvies`

/**
 * Open a case page and wait for its core data.
 *
 * @param page The page.
 * @param id   The case.
 */
async function openCase(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/dossiq/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByText(CASE_DATA_CARD).first()).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * The stages of the case's Timeline, in order.
 *
 * @param page The page.
 */
function stages(page: Page): Locator {
	return page.getByRole('list', { name: 'Case progress' }).getByRole('listitem')
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
	await updateObject(api, token, 'workflowTemplate', sm.workflowTemplateId, {
		transitions: JSON.stringify([
			{
				id: 't1',
				label: 'Start behandeling',
				fromStatus: sm.statusReceived,
				toStatus: sm.statusInProgress,
				guards: [{ type: 'requiredDocument', documentType: REQUIRED_DOC }],
			},
			{
				id: 't2',
				label: 'Afhandelen',
				fromStatus: sm.statusInProgress,
				toStatus: sm.statusDone,
				guards: [],
			},
		]),
	})
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-14: a status change blocked by a missing required document', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-14d-status-change-blocked-by-required-documents-v1
	test('the next stage is refused and names the missing document; clicking it leaves the case where it is', async ({
		page,
	}) => {
		const c = await seedCase(api, token, {
			title: `${RUN_PREFIX} Wacht op welstandsadvies`,
			caseType: sm.caseTypeId,
			description: 'Aanvraag zonder welstandsadvies',
		})
		const id = objectId(c)
		expect((await showObject(api, 'case', id)).status).toBe(sm.statusReceived)

		await openCase(page, id)
		const s = stages(page)
		await expect(s).toHaveCount(3)
		await expect(s.nth(0)).toHaveAttribute('aria-current', 'step')

		const next = s.nth(1)
		await expect(next).toContainText(`${RUN_PREFIX} In behandeling`)
		await expect(next).toHaveAttribute('aria-disabled', 'true', {
			timeout: 20_000,
		})
		await expect(next).toHaveClass(/stage--blocked/)
		await expect(next).toContainText(REQUIRED_DOC)

		// Clicking the refused stage does not move the case.
		await next.click({ force: true })
		await page.waitForTimeout(1_500)
		expect((await showObject(api, 'case', id)).status).toBe(sm.statusReceived)
		await openCase(page, id)
		await expect(stages(page).nth(0)).toHaveAttribute('aria-current', 'step')
		await expect(stages(page).nth(1)).toHaveClass(/stage--blocked/)
	})
})
