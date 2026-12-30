/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CTP-ISSUE-04: the Cases index's bulk action "Publish to GitHub" (under
 * More) sends the selected case ids to integriq once, and puts integriq's
 * per-case outcome counts above the list.
 *
 * WHY INTEGRIQ IS STUBBED HERE. dossiq decides nothing about a case's
 * readiness, target or content: integriq answers that per case. What this
 * spec proves is dossiq's half, that a real selection on the real Cases page
 * reaches integriq's endpoint as one call with every id, and that the answer
 * is read back as the notice. integriq's half (the guard, the create, the
 * link) is proven in integriq's own Newman run against a mock of GitHub
 * (integriq tests/postman, section 5 of the issue-tracker-sync collection).
 * Stubbing the endpoint also means no test ever publishes to GitHub.
 */

import type { APIRequestContext, Page, Request } from '@playwright/test'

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
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASES_URL = `/apps/${REGISTER}/cases`

/** integriq's admin-only publish endpoint, the one the action calls. */
const PUBLISH = /\/apps\/integriq\/api\/issue-tracker\/publish$/

const FAMILY = `${RUN_PREFIX} Publiceren`

let api: APIRequestContext
let token = ''
const seeded: string[] = []

/**
 * Open the Cases list narrowed to this run's three cases.
 *
 * @param page The page.
 */
async function openFamily(page: Page): Promise<void> {
	await page.goto(CASES_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})
	const box = page
		.getByTestId('cn-actions-bar-row-search')
		.getByRole('searchbox')
		.or(page.getByTestId('cn-actions-bar-row-search').getByRole('textbox'))
		.first()
	await box.fill(FAMILY)
	await expect(
		page.getByTestId('cn-object-list-table').getByTestId('cn-object-row'),
	).toHaveCount(3, { timeout: 30_000 })
}

test.describe('Publish to GitHub hands the selection to integriq and reports its answer', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseTypeId = (await ensureCaseType(api, token)).id
		for (const kind of ['ready', 'guarded', 'unready']) {
			const row = await seedCase(api, token, {
				title: `${FAMILY} ${kind}`,
				caseType: caseTypeId,
			})
			seeded.push(objectId(row))
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-type-packages::a-mixed-selection-is-published
	test('a mixed selection is one call with every id, and the notice counts each outcome', async ({
		page,
	}) => {
		const calls: Request[] = []
		await page.route(PUBLISH, async (route) => {
			calls.push(route.request())
			const ids: string[] = route.request().postDataJSON()?.caseIds ?? []
			// integriq's answer per case: one published, one held by the guard, one not ready.
			const outcomes = ids.map(
				(caseId, index) =>
					[
						{
							caseId,
							outcome: 'published',
							repository: 'example-org/sandbox',
							number: 1001,
							url: 'https://github.com/example-org/sandbox/issues/1001',
							reference: 'github:example-org/sandbox#1001',
						},
						{ caseId, outcome: 'needs-review' },
						{ caseId, outcome: 'skipped', reason: 'not ready' },
					][index % 3],
			)
			await route.fulfill({ status: 200, json: { outcomes } })
		})

		await openFamily(page)
		const table = page.getByTestId('cn-object-list-table')
		const all = table.locator('thead').getByRole('checkbox').first()
		const id = await all.getAttribute('id')
		await (id ? page.locator(`#${id}-label`) : all).click()
		await expect(
			table
				.getByTestId('cn-object-row')
				.getByRole('checkbox', { checked: true }),
		).toHaveCount(3)

		const band = page.getByTestId('cn-bulk-band')
		await expect(band).toBeVisible({ timeout: 15_000 })
		await band
			.getByTestId('cn-bulk-band-more')
			.getByRole('button')
			.first()
			.click()
		await page.getByRole('menuitem', { name: 'Publish to GitHub' }).click()

		await expect.poll(() => calls.length, { timeout: 30_000 }).toBe(1)
		const sent: string[] = calls[0].postDataJSON()?.caseIds ?? []
		expect([...sent].sort()).toEqual([...seeded].sort())

		await expect(
			page.getByText('1 case published, 1 case needs review, 1 case skipped'),
		).toBeVisible({ timeout: 20_000 })
		expect(calls).toHaveLength(1)
	})
})
