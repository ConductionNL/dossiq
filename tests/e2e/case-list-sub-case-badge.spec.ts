/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-04 (CM-04j): the Cases list shows a sub-case count badge.
 *
 * A parent case with three sub-cases and a case without any are seeded. On
 * the Cases list, narrowed to this run, the parent's row carries the badge
 * "3 sub-cases" in its Sub-cases column; the case without sub-cases carries
 * no badge at all, and neither do the three sub-cases themselves.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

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

const PARENT = `${RUN_PREFIX} Omgevingsvergunning Keizersgracht 100`
const LONE = `${RUN_PREFIX} Melding zonder deelzaken`
const CHILDREN = [1, 2, 3].map((i) => `${RUN_PREFIX} Deelzaak ${i}`)

let api: APIRequestContext
let token = ''
let sm: StateMachine
let child: StateMachine

/**
 * The list row of one case.
 *
 * @param page  The page.
 * @param title The case title.
 */
function row(page: Page, title: string): Locator {
	return page
		.getByTestId('cn-object-list-table')
		.getByTestId('cn-object-row')
		.filter({ hasText: title })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
	child = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', sm.caseTypeId, {
		subCaseTypes: [child.caseTypeId],
	})
	const parent = objectId(
		await seedCase(api, token, { title: PARENT, caseType: sm.caseTypeId }),
	)
	await seedCase(api, token, { title: LONE, caseType: sm.caseTypeId })
	for (const title of CHILDREN) {
		await seedCase(api, token, {
			title,
			caseType: child.caseTypeId,
			parentCase: parent,
		})
	}
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-04: the Cases list counts sub-cases', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-04j-case-list-shows-sub-case-count-badge
	test('a case with three sub-cases shows "3 sub-cases"; a case without any shows no badge', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const table = page.getByTestId('cn-object-list-table')
		await expect(table).toBeVisible({ timeout: 30_000 })
		const box = page
			.getByTestId('cn-actions-bar-row-search')
			.getByRole('searchbox')
			.or(page.getByTestId('cn-actions-bar-row-search').getByRole('textbox'))
			.first()
		await box.fill(RUN_PREFIX)
		for (const title of [PARENT, LONE, ...CHILDREN]) {
			await expect(row(page, title)).toHaveCount(1, { timeout: 30_000 })
		}

		// The column is there, and the parent's row counts its three.
		await expect(
			table.getByRole('columnheader', { name: /Sub-cases/ }),
		).toBeVisible()
		await expect(row(page, PARENT)).toContainText(/\b3 sub-cases\b/, {
			timeout: 30_000,
		})

		// No badge on a case without sub-cases, nor on the sub-cases themselves.
		for (const title of [LONE, ...CHILDREN]) {
			await expect(row(page, title)).not.toContainText(/sub-case/)
		}
	})
})
