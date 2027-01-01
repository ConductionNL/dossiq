/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 spec-coverage tests for the related-case-linking UI surface
 * (the "Related cases" panel on the case detail).
 *
 * These tests drive a real browser against the case detail of a case this
 * file seeds itself. They used to open the FIRST row of All cases and skip
 * when the tab did not attach; on an instance where that row is a case the
 * administrator does not handle, the case page opens behind the "Why are you
 * opening this case?" purpose gate, no tab strip renders, and the file
 * reported a skip while running nothing (live 30 Nov 2026). A seeded case
 * created by the administrator opens straight to its tabs, so a missing tab
 * is now a red, not a skip.
 *
 * Backend behaviour (typed storage, bidirectional consistency, guards, ZGW
 * mapping) is proven by PHPUnit (CaseRelationService/Controller) and Newman
 * (relevante-andere-zaken collection); those scenarios carry `@e2e exclude`
 * in the spec.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCasePanel } from '../helpers/case-panels.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from '../helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from '../helpers/nav.ts'

let api: APIRequestContext
let token = ''
let caseId = ''

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const machine = await seedStateMachine(api, token)
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Gerelateerde zaken`,
			caseType: machine.caseTypeId,
			description: 'Seeded by the related-case-linking layer.',
		}),
	)
	expect(caseId, 'the seeded case has an id').not.toBe('')
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

/**
 * Open the seeded case on its detail page.
 *
 * @param page The Playwright page.
 */
async function openSeededCase(page: Page) {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page).catch(() => {})
	await expect(page.locator('.cn-tabs-widget')).toBeVisible({ timeout: 30_000 })
}

test.describe('Related cases section (related-case-linking)', () => {
	// 120s, not the 30s default: seeding, the page load and the related
	// section's asynchronous read (about 6 s measured on 2026-09-03) together
	// do not fit the default budget on a php -S instance.
	test.describe.configure({ timeout: 120_000 })
	// @e2e exclude The scenario this used to cite, "Section lists relations
	// with navigation", is not met by the running app: a relation stored on
	// `relatedCases` never reaches the generic `case-related` widget, which
	// lists what OpenRegister resolves through /uses and /used. Measured
	// 2026-09-11 by seeding two cases, relating them through the dossiq API
	// and reading the tab: it listed the case TYPE and no related case. The
	// scenario carries the same reason on the spec side. What is left here is
	// a mount-and-resolve guard for the section, and it claims nothing more.
	test('the Related cases panel mounts and resolves', async ({ page }) => {
		await openSeededCase(page)

		// Related is one of the tabs the strip folds into its overflow menu
		// (manifest case-related-panel); openCasePanel reaches it either way and
		// returns the related-cases SECTION, not the whole panel: the tab also
		// holds the sub-cases and objects lists, and `not.toContainText(/Loading/)`
		// over the whole panel would be met by whichever half resolved first.
		// On a case the administrator created there is no purpose gate in front
		// of the strip, so a tab or section that does not render is a red.
		const panel = await openCasePanel(page, 'relatedCases')
		await expect(panel).toBeVisible({ timeout: 20000 })
		await expect(panel).not.toContainText(/Loading/i, { timeout: 30000 })
		await expect(page.locator('body')).not.toContainText('Internal Server Error')
	})
})
