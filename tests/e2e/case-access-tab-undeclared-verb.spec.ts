/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case's Access tab (CaseAccessTab) marks a grant whose verb OpenRegister's
 * catalogue does not publish: its row reads "OpenRegister does not publish
 * this right.", and a row with a published verb does not.
 *
 * The grants are the case's real ones. OpenRegister's access set for a fresh
 * case already holds rules with `declared: false` (dossiq's own lifecycle
 * verbs such as request-approval, granted by the register but absent from
 * the catalogue), so the set is read first and the rows it names are then
 * found on screen. Nothing is stubbed.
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

const NOT_PUBLISHED = 'OpenRegister does not publish this right.'

let api: APIRequestContext
let token = ''
let caseId = ''

/** One holder's rule, as OpenRegister answers it. */
interface Held {
	principal: string
	action: string
	declared: boolean
}

/**
 * Every rule of the case's access set, flattened per holder.
 *
 * @return The rules.
 */
async function heldRules(): Promise<Held[]> {
	const answer = await api.get(
		`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/permissions`,
	)
	expect(answer.status(), 'OpenRegister answers the access set').toBe(200)
	const set = await answer.json()
	const rules: Held[] = []
	for (const holder of set.holders || []) {
		for (const rule of holder.rules || []) {
			rules.push({
				principal: holder.principal,
				action: rule.action,
				declared: rule.declared !== false,
			})
		}
	}
	return rules
}

/**
 * The Access tab's rows for one holder and verb.
 *
 * @param page The page.
 * @param held The rule.
 */
function rowsOf(page: Page, held: Held) {
	return page
		.locator('.case-access-tab__row')
		.filter({
			has: page
				.locator('td')
				.first()
				.getByText(held.principal, { exact: true }),
		})
		.filter({
			has: page
				.locator('.case-access-tab__right')
				.getByText(held.action, { exact: true }),
		})
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} access rows`,
			caseType: caseTypeId,
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

// @e2e case-management::a-verb-outside-the-catalogue-is-shown-as-undeclared
test('a grant naming a verb the catalogue does not publish says it is not declared', async ({
	page,
}) => {
	test.setTimeout(120_000)
	const rules = await heldRules()
	const undeclared = rules.find((rule) => rule.declared === false)
	const declared = rules.find(
		(rule) =>
			rule.declared === true
			&& !rules.some(
				(other) =>
					other.declared === false
					&& other.principal === rule.principal
					&& other.action === rule.action,
			),
	)
	expect(
		undeclared,
		'the case holds a grant on a verb the catalogue does not publish',
	).toBeTruthy()
	expect(declared, 'the case holds a grant on a published verb').toBeTruthy()

	await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const sidebar = await openCaseSidebar(page)
	await sidebar.locator('#tab-button-access').click({ timeout: 15_000 })
	await expect(page.locator('.case-access-tab__row').first()).toBeVisible({
		timeout: 30_000,
	})

	const undeclaredRows = rowsOf(page, undeclared!)
	await expect(undeclaredRows.first()).toBeVisible()
	await expect(undeclaredRows.first()).toContainText(NOT_PUBLISHED)

	const declaredRows = rowsOf(page, declared!)
	await expect(declaredRows.first()).toBeVisible()
	for (const one of await declaredRows.all()) {
		await expect(one).not.toContainText(NOT_PUBLISHED)
	}
})
