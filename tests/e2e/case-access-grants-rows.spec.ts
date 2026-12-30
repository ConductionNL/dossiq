/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Access card's grant rows on the simple layout's Parties tab, against
 * real grants (board DqCaseParties Toegang): two groups the case is shared
 * with, one of them by a named colleague, listed before the case's access
 * link; a colleague the case is not assigned to reads the refusal in place of
 * the grant rows while the link rows keep their own answer; a failed grants
 * read says so and never draws an empty list.
 *
 * The groups are fresh per run and carry the board's display names. Pieter
 * Jansen is a fresh administrator account, so the share is made in his name
 * and the row can name him. The colleague holds a role on the case, which is
 * what lets somebody the case is not assigned to open it at all
 * (register.d/99-case-role-binding-grants-read.json).
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser, login } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`
const LINKS = `/index.php/apps/${REGISTER}/api/shares`
const GRANTS =
	/\/apps\/openregister\/api\/(v1\/)?objects\/dossiq\/case\/[^/]+\/grants/

const SUFFIX = RUN_PREFIX.slice(-10)
	.toLowerCase()
	.replace(/[^a-z0-9]/g, '')
const COLLEAGUE = `e2e-collega-${SUFFIX}`
const PIETER = `e2e-pieter-${SUFFIX}`
const PASSWORD = 'Collega-wachtwoord-2026!'
const WOO_GROUP = { id: `e2e-woo-${SUFFIX}`, name: 'Team Woo en informatie' }
const LEGAL_GROUP = { id: `e2e-jz-${SUFFIX}`, name: 'Juridische zaken' }

let api: APIRequestContext
let pieterApi: APIRequestContext
let token: string
let caseId: string
let menuBefore = ''

const OCS = { 'OCS-APIRequest': 'true' }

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

/**
 * Create a group with a display name.
 *
 * @param group Its id and display name.
 */
async function ensureGroup(group: { id: string; name: string }): Promise<void> {
	const made = await api.post('/ocs/v2.php/cloud/groups?format=json', {
		headers: { ...OCS, requesttoken: token },
		form: { groupid: group.id, displayname: group.name },
	})
	expect([200, 400], await made.text()).toContain(made.status())
}

/**
 * Share the case with a group through OpenRegister's object sharing.
 *
 * @param ctx   The request context of the person who shares.
 * @param csrf  That context's request token.
 * @param group The group id.
 */
async function shareWithGroup(
	ctx: APIRequestContext,
	csrf: string,
	group: string,
): Promise<void> {
	const shared = await ctx.post(
		`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/shares`,
		{
			headers: { requesttoken: csrf, 'Content-Type': 'application/json' },
			data: { type: 'group', shareWith: group, permissions: 1 },
		},
	)
	expect(shared.status(), await shared.text()).toBeLessThan(300)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	await ensureUser(api, token, COLLEAGUE, PASSWORD)
	await ensureUser(api, token, PIETER, PASSWORD)
	await api.put(`/ocs/v2.php/cloud/users/${PIETER}?format=json`, {
		headers: { ...OCS, requesttoken: token },
		form: { key: 'displayname', value: 'Pieter Jansen' },
	})
	await api.post(`/ocs/v2.php/cloud/users/${PIETER}/groups?format=json`, {
		headers: { ...OCS, requesttoken: token },
		form: { groupid: 'admin' },
	})
	await ensureGroup(WOO_GROUP)
	await ensureGroup(LEGAL_GROUP)

	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Toegang met groepen`,
			caseType: caseTypeId,
			assignee: 'admin',
		}),
	)
	const roleType = (await listObjects(api, 'roleType'))[0]
	expect(roleType, 'the instance must declare at least one role type').toBeTruthy()
	await createObject(api, token, 'role', {
		name: `${RUN_PREFIX} Adviseur`,
		case: caseId,
		roleType: objectId(roleType),
		participant: COLLEAGUE,
		holderUid: COLLEAGUE,
	})

	await shareWithGroup(api, token, WOO_GROUP.id)
	pieterApi = await playwright.request.newContext({
		baseURL,
		// No admin session cookie from the project's storageState: the share
		// must be made in Pieter's name.
		storageState: { cookies: [], origins: [] },
		httpCredentials: { username: PIETER, password: PASSWORD, send: 'always' },
	})
	await shareWithGroup(pieterApi, await getRequestToken(pieterApi), LEGAL_GROUP.id)

	const minted = await api.post(LINKS, {
		headers: { requesttoken: token },
		data: {
			caseId,
			shareType: 'link',
			label: 'Sanne de Vries',
			capabilities: ['read'],
			expiresAt: '2099-11-15',
		},
	})
	expect(minted.status(), await minted.text()).toBe(200)

	const current = await api.get(SETTINGS_API, { headers: OCS })
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token)
	for (const uid of [COLLEAGUE, PIETER]) {
		await api.delete(`/ocs/v2.php/cloud/users/${uid}`, {
			headers: { ...OCS, requesttoken: token },
		})
	}
	for (const group of [WOO_GROUP, LEGAL_GROUP]) {
		await api.delete(`/ocs/v2.php/cloud/groups/${group.id}`, {
			headers: { ...OCS, requesttoken: token },
		})
	}
	await pieterApi?.dispose()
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
	const subtitle = page
		.getByText('Who may open this case, and why', { exact: true })
		.first()
	if (!(await subtitle.isVisible())) {
		await page
			.getByRole('tab', { name: /^(Parties|Parties involved|Betrokkenen)$/ })
			.first()
			.click()
	}
	await expect(subtitle).toBeVisible({ timeout: 60_000 })
	return page
		.locator('section, article, .cn-card, [class*="card"]')
		.filter({ has: subtitle })
		.last()
}

test.describe('the Access card grant rows', () => {
	test.setTimeout(180_000)

	// @e2e case-page::who-can-open-the-case-comes-before-the-links
	// @e2e case-page::a-group-a-colleague-shared-the-case-with
	test('lists the two groups first, the shared one by its sharer, and the link under them', async ({
		page,
	}) => {
		const card = await accessCard(page)
		await expect(card).toContainText('Team Woo en informatie')
		await expect(card).toContainText('Juridische zaken')
		await expect(card).toContainText('Link for Sanne de Vries')
		await expect(card).toContainText('shared by Pieter Jansen')

		const text = await card.innerText()
		const link = text.indexOf('Link for Sanne de Vries')
		expect(text.indexOf('Team Woo en informatie')).toBeLessThan(link)
		expect(text.indexOf('Juridische zaken')).toBeLessThan(link)
		// The sharer is named on the group's own row, not elsewhere in the card.
		const legalRow = text.slice(text.indexOf('Juridische zaken'), link)
		expect(legalRow).toContain('shared by Pieter Jansen')
	})

	// @e2e case-page::the-grants-cannot-be-read
	test('a failed grants read says so, never an empty list, and the links still answer', async ({
		page,
	}) => {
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
		await expect(card).not.toContainText('Team Woo en informatie')
		await expect(card).toContainText('Link for Sanne de Vries')
	})

	// @e2e case-page::a-colleague-the-case-is-not-assigned-to
	test('a colleague the case is not assigned to reads the refusal in place of the grant rows', async ({
		browser,
		baseURL,
	}) => {
		const context = await browser.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		await login(page, COLLEAGUE, PASSWORD)

		const card = await accessCard(page)
		await expect(card).toContainText(
			'Only the people this case is assigned to can see who has access',
		)
		await expect(card).not.toContainText('Team Woo en informatie')
		await expect(card).not.toContainText('Juridische zaken')
		// The link rows keep their own answer.
		await expect(card).toContainText(
			'Only the people this case is assigned to can see its links',
		)
		await expect(card).not.toContainText('Link for Sanne de Vries')

		await context.close()
	})
})
