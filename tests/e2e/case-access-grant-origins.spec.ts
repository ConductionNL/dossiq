/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Access card's grant rows for the two origins a single case cannot
 * produce without a whole team set-up: a handling team that may open the case
 * through its case type (an OpenRegister rule matched on caseType), and a
 * person who may open a sub-case because its main case was shared with them
 * (origin inherited). OpenRegister's grants answer is routed with the row
 * shape ObjectGrantsReport returns, so the card's wording is what is checked:
 * the English rows read "via the case type" and "via the main case, shared
 * by Pieter Jansen" (board DqCaseParties Toegang).
 *
 * @spec openspec/specs/case-page/spec.md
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
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`
const GRANTS =
	/\/apps\/openregister\/api\/(v1\/)?objects\/dossiq\/case\/[^/]+\/grants/

let api: APIRequestContext
let token: string
let caseId: string
let menuBefore = ''

/**
 * One grants row as OpenRegister answers it.
 *
 * @param overrides The fields that differ from an empty row.
 * @return The row.
 */
function grantRow(overrides: Record<string, unknown>): Record<string, unknown> {
	return {
		verbs: ['read'],
		level: 'object',
		role: null,
		matchedOn: [],
		relative: false,
		sharedBy: null,
		inheritedFrom: null,
		expiresAt: null,
		sharedAt: null,
		...overrides,
	}
}

const ROWS = [
	grantRow({
		id: 'rule:group:team-woo',
		principal: {
			type: 'group',
			id: 'team-woo',
			displayName: 'Team Woo en informatie',
		},
		origin: 'rule',
		matchedOn: ['caseType'],
	}),
	grantRow({
		id: 'inherited:ocinternal:41',
		principal: { type: 'user', id: 'tvisser', displayName: 'Tom Visser' },
		origin: 'inherited',
		sharedBy: { id: 'pjansen', displayName: 'Pieter Jansen' },
		inheritedFrom: 'main-case',
	}),
]

/**
 * Save the app's menu structure.
 *
 * @param value `simple` or `full`.
 */
async function saveMenuStructure(value: string): Promise<void> {
	const saved = await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: value },
	})
	expect(saved.status(), `POST /api/settings menu_structure=${value}`).toBe(200)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Toegang via zaaktype`,
			caseType: caseTypeId,
			assignee: 'admin',
		}),
	)
	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token)
	await api.dispose()
})

/**
 * The case opened on its Parties tab with the grants routed, and the card.
 *
 * @param page The page.
 * @return The card.
 */
async function accessCard(page: Page) {
	await page.route(GRANTS, (route) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({ results: ROWS, total: ROWS.length }),
		}),
	)
	await page.goto(`${APP_URL}cases/${caseId}#case-parties-card`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const subtitle = page
		.getByText('Who may open this case, and why', { exact: true })
		.first()
	await expect(subtitle).toBeVisible({ timeout: 60_000 })
	return page
		.locator('section, article, .cn-card, [class*="card"]')
		.filter({ has: subtitle })
		.last()
}

test.describe('the Access card names where a grant comes from', () => {
	test.setTimeout(180_000)

	// @e2e case-page::a-handling-team-through-the-case-type
	// @e2e case-page::a-share-on-the-main-case
	// @e2e case-page::english
	test('a team through the case type and a share on the main case, in English', async ({
		page,
	}) => {
		const card = await accessCard(page)
		const text = await card.innerText()

		const team = text.indexOf('Team Woo en informatie')
		const tom = text.indexOf('Tom Visser')
		expect(team, text).toBeGreaterThan(-1)
		expect(tom, text).toBeGreaterThan(team)
		// Each origin is written on its own row.
		expect(text.slice(team, tom)).toContain('Read · via the case type')
		expect(text.slice(tom)).toContain(
			'Read · via the main case, shared by Pieter Jansen',
		)
		await expect(card).not.toContainText('Nobody else has access to this case')
	})
})
