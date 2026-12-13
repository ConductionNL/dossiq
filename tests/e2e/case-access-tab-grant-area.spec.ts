/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CGP-07 on screen: a grant confined to one register names that register
 * on its row of the case's Access tab, and a grant that names no area does
 * not carry the sentence.
 *
 * The grant is a real one, written into the case's own authorization block
 * through OpenRegister, read back by the panel from OpenRegister's access set
 * and rendered by CaseAccessTab. Nothing is stubbed.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseSidebar } from './helpers/case-panels.ts'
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

/** The group the delegated grant is written to. */
const DELEGATE = 'dossiq-e2e-delegates'

/** The group holding the same verb with no area, as the control. */
const UNCONFINED = 'dossiq-e2e-everywhere'

let api: APIRequestContext
let token = ''
let caseId = ''

/**
 * The Access tab's rows for one holder and verb.
 *
 * @param page      The page.
 * @param principal The holder.
 * @param action    The verb.
 */
function rowsOf(page: Page, principal: string, action: string) {
	return page.locator('.case-access-tab__row')
		.filter({ has: page.locator('td').first().getByText(principal, { exact: true }) })
		.filter({ has: page.locator('.case-access-tab__right').getByText(action, { exact: true }) })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(await seedCase(api, token, { title: `${RUN_PREFIX} access area`, caseType: caseTypeId }))
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

// @e2e case-management::a-delegated-administrators-area-is-on-the-row
test('a manage grant confined to one register names that register on its row', async ({ page }) => {
	test.setTimeout(120_000)

	const written = await api.put(`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}`, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: {
			'@self': {
				authorization: {
					manage: [
						{ group: DELEGATE, scopedTo: { registers: [REGISTER] } },
						{ group: UNCONFINED },
					],
				},
			},
		},
	})
	expect(written.status(), 'OpenRegister stores the confined grant on the case').toBeLessThan(400)

	await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const sidebar = await openCaseSidebar(page)
	await sidebar.locator('#tab-button-access').click({ timeout: 15_000 })
	await expect(page.locator('.case-access-tab__row').first()).toBeVisible({ timeout: 30_000 })

	const confined = rowsOf(page, DELEGATE, 'manage')
	await expect(confined.first()).toBeVisible()
	await expect(confined.first()).toContainText(`Only in ${REGISTER}`)

	// The control: the same verb written without an area carries no area
	// sentence, so the sentence above cannot come from every row alike.
	const everywhere = rowsOf(page, UNCONFINED, 'manage')
	await expect(everywhere.first()).toBeVisible()
	await expect(everywhere.first()).not.toContainText('Only in')
})
