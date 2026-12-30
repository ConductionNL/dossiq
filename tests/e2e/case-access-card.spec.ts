/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Access card (DqZaakBetrokkenen Toegang) on the simple layout's Parties
 * tab: the users and groups that can open the case, read from OpenRegister's
 * grants list, before the case's access links.
 *
 * The 29 Nov live pass found the card listing a group once per level and an
 * app principal (`app:portaliq`) as a grantee; both were OpenRegister answers
 * (openregister#11451, #11457). This spec holds the card to one row per
 * principal and origin, no service account and no app, and to its refusal and
 * error texts. The two failure answers are routed, so the texts are checked
 * without a second account or a broken server.
 *
 * @spec openspec/changes/archive/2026-12-04-case-access-card-lists-team-and-group-grants/specs/case-page/spec.md#requirement-the-toegang-card-lists-the-teams-and-groups-that-can-open-the-case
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
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`
const GRANTS =
	/\/apps\/openregister\/api\/(v1\/)?objects\/dossiq\/case\/[^/]+\/grants/

let api: APIRequestContext
let token: string
let caseId: string
let menuBefore = ''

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
			title: `${RUN_PREFIX} access card`,
			caseType: caseTypeId,
		}),
	)

	// The card is drawn in the simple layout's Parties tab only; the suite's
	// baseline is the full layout (ci-seed.sh).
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
 * The case opened on its Parties tab, and the Access card.
 *
 * @param page The page.
 * @return The card.
 */
async function accessCard(page: Page) {
	await page.goto(`${APP_URL}cases/${caseId}#case-parties-card`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const subtitle = page.getByText('Who may open this case, and why').first()
	if (!(await subtitle.isVisible())) {
		await page
			.getByRole('tab', { name: /^(Parties|Parties involved|Betrokkenen)$/ })
			.first()
			.click()
	}
	await expect(subtitle).toBeVisible()
	return subtitle.locator(
		'xpath=ancestor::*[.//*[contains(., "No links on this case yet") or contains(., "Link for")]][1]',
	)
}

test.describe('the Access card lists who can open the case', () => {
	test('one row per principal and origin, before the links, without service account or app', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		const answered = page.waitForResponse((response) =>
			GRANTS.test(response.url()),
		)
		const card = await accessCard(page)
		const grants = await answered
		expect(grants.status(), 'the grants read').toBe(200)

		// What OpenRegister answered is what the card shows: every user and
		// group row but the service account, once each per origin.
		const rows = ((await grants.json()).results ?? []) as Array<any>
		const shown = rows.filter(
			(row) => row.principal?.id !== 'dossiq-background-service',
		)
		const keys = shown.map(
			(row) => `${row.principal?.type}:${row.principal?.id}:${row.origin}`,
		)
		expect(
			new Set(keys).size,
			`one row per principal and origin: ${keys.join(', ')}`,
		).toBe(keys.length)
		expect(
			shown.every((row) => ['user', 'group'].includes(row.principal?.type)),
		).toBe(true)

		// The case's creator owns it.
		await expect(card).toContainText('owner of the case')
		await expect(card).not.toContainText('dossiq-background-service')
		await expect(card).not.toContainText(/app:|portaliq/)

		// Who can open the case comes before the links.
		const text = await card.innerText()
		expect(text.indexOf('owner of the case')).toBeLessThan(
			text.search(/No links on this case yet|Link for/),
		)

		expect(errors).toHaveLength(0)
	})

	test('a reader the grants refuse reads the refusal, not an empty list', async ({
		page,
	}) => {
		await page.route(GRANTS, (route) =>
			route.fulfill({
				status: 403,
				contentType: 'application/json',
				body: '{"message":"Forbidden"}',
			}),
		)
		const card = await accessCard(page)
		await expect(card).toContainText(
			'Only the people this case is assigned to can see who has access',
		)
		await expect(card).not.toContainText('Nobody else has access to this case')
	})

	test('a failed read says so and never shows an empty list', async ({ page }) => {
		await page.route(GRANTS, (route) =>
			route.fulfill({
				status: 500,
				contentType: 'application/json',
				body: '{"message":"error"}',
			}),
		)
		const card = await accessCard(page)
		await expect(card).toContainText('Could not read who has access')
		await expect(card).not.toContainText('Nobody else has access to this case')
	})
})
