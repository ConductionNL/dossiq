/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-12 (CM-12a, CM-12b): the case page's Decisions tab lists the
 * decisions recorded on the case, each with its title, its decision date and
 * who decided, and says so when there are none.
 *
 * The list is the `case-recorded-decisions` section of `case-decisions-panel`
 * (src/manifest.json): the dossiq `decision` objects linked by their `case`,
 * newest first. It has no create button on purpose: a decision is written by
 * the lifecycle step that takes it (the manifest's note), and CM-12a/12b say
 * the section offers no "Add Decision" button of its own.
 *
 * Two cases on one adopted case type: one with a decision, one without. The
 * full menu structure (the suite's baseline, set by ci-seed) draws the tab;
 * the spec pins it and puts the previous structure back afterwards.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

/** The decision CM-12a names. */
const DECISION = {
	title: `${RUN_PREFIX} Vergunning verleend`,
	decisionDate: '2026-02-20',
	governingBody: 'Jan de Vries',
}

let api: APIRequestContext
let token = ''
let menuBefore: 'full' | 'simple' = 'full'
const ids = { decided: '', open: '' }

/**
 * Open a case on its Decisions tab and return the recorded-decisions section.
 *
 * @param page The page.
 * @param id   The case.
 */
async function decisionsSection(page: Page, id: string): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await openCaseTab(page, /^(Decisions|Besluiten)\b/)
	const section = page.getByTestId('cn-section-case-decisions-panel-0').or(
		page
			.locator('.cn-widget-wrapper, section')
			.filter({
				has: page.getByRole('heading', { name: /^(Decision|Besluit)$/ }),
			})
			.first(),
	)
	await expect(section.first()).toBeVisible({ timeout: 60_000 })
	return section.first()
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	menuBefore = await pinMenuStructure(api, token, 'full')

	const caseType = await ensureCaseType(api, token)
	for (const key of ['decided', 'open'] as const) {
		ids[key] = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Besluiten ${key}`,
				caseType: caseType.id,
			}),
		)
	}
	await createObject(api, token, 'decision', { ...DECISION, case: ids.decided })
})

test.afterAll(async () => {
	await saveMenuStructure(api, token, menuBefore)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-12: the Decisions tab of a case', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-12a-display-decisions
	test('a case with one decision shows its title, decision date and who decided', async ({
		page,
	}) => {
		const section = await decisionsSection(page, ids.decided)
		const row = section.getByRole('row').filter({ hasText: DECISION.title })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		const cells = row.getByRole('cell')
		await expect(cells.nth(0)).toHaveText(DECISION.title)
		// The date column is formatted for the reader, without the year when
		// it is this year's: 20 February reads "Feb 20" (or "20 feb").
		await expect(cells.nth(1).locator('time')).toHaveText(
			/^\s*(Feb\s+20|20\s+feb\.?)(,?\s+2026)?\s*$/i,
		)
		await expect(cells.nth(2)).toHaveText(DECISION.governingBody)
		await expect(
			section.getByText(/No decisions taken on this case yet/i),
		).toHaveCount(0)
	})

	// @e2e case-management::cm-12b-no-decisions
	test('a case without decisions says none were taken yet', async ({ page }) => {
		const section = await decisionsSection(page, ids.open)
		await expect(
			section.getByText(
				/No decisions taken on this case yet|Nog geen besluiten/i,
			),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			section.getByRole('row').filter({ hasText: RUN_PREFIX }),
		).toHaveCount(0)
	})
})
