/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Next step links to the decision dialog (board DqVolgendeStap, Ruben's
 * decision on dossiq#5390): the case page's lifecycle menu
 * (`case-lifecycle-menu`, CaseLifecycleMenuDialog) carries the page's
 * `dialogLinks`, here "Record the decision" onto the Woo decision dialog
 * (`assessment-decide`, AssessmentDecisionDialog). A link is shown only where
 * its header action's `visibleWhen` holds for the case, so a Woo request
 * offers it and a case of any other type does not.
 *
 * The Woo case is a fresh request of the Woo case type the app seeds
 * (RequestCaseIntake::CASE_TYPE_ID), not yet decided or published: the state
 * in which the handler records the decision. Pressing the link must close the
 * menu and open the decision dialog in one gesture.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

/** The Woo request case type the app seeds (RequestCaseIntake::CASE_TYPE_ID). */
const WOO_CASE_TYPE = '3c0f5a00-0000-4000-a000-00000000a001'

let api: APIRequestContext
let token = ''
const ids = { woo: '', other: '' }

/**
 * Open a case page and its lifecycle menu, and wait until the menu has read
 * the case (the links are drawn only then).
 *
 * @param page The page.
 * @param id   The case.
 */
async function openLifecycleMenu(page: Page, id: string): Promise<void> {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 60_000 })
	await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
	await expect(page.getByTestId('case-acts-dialog')).toBeVisible({
		timeout: 30_000,
	})
	await expect(page.getByTestId('case-acts-loading')).toHaveCount(0, {
		timeout: 30_000,
	})
	await expect(page.getByTestId('case-acts-list')).toBeVisible({ timeout: 30_000 })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	ids.woo = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Woo-verzoek besluit`,
			caseType: WOO_CASE_TYPE,
			startDate: new Date().toISOString().slice(0, 10),
		}),
	)
	const other = await ensureCaseType(api, token)
	ids.other = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Geen Woo-verzoek`,
			caseType: other.id,
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('Next step links to the decision dialog', () => {
	test.setTimeout(180_000)

	// @e2e case-management::recording-the-decision-from-next-step
	test('a Woo request\'s lifecycle menu offers "Record the decision", which opens the Woo decision dialog', async ({
		page,
	}) => {
		await openLifecycleMenu(page, ids.woo)
		const link = page.getByTestId('case-acts-link-assessment-decide')
		await expect(link).toBeVisible({ timeout: 30_000 })
		await expect(link).toHaveText(/^\s*Record the decision\s*$/)

		await link.click()
		// One gesture: the menu is gone and the decision dialog is open.
		await expect(page.getByTestId('case-acts-dialog')).toHaveCount(0, {
			timeout: 15_000,
		})
		await expect(page.getByTestId('assessment-decision-dialog')).toBeVisible(
			PAGE_LOAD,
		)
	})

	// @e2e case-management::another-case-type
	test('a case of another type offers no "Record the decision" link', async ({
		page,
	}) => {
		await openLifecycleMenu(page, ids.other)
		// The menu has drawn its acts, so an empty or unread menu cannot pass.
		await expect(
			page.getByTestId('case-acts-list').getByText('Finish', { exact: true }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByTestId('case-acts-link-assessment-decide'),
		).toHaveCount(0)
		await expect(
			page.getByTestId('case-acts-dialog').getByText('Record the decision'),
		).toHaveCount(0)
	})
})
