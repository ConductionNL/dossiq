/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Access card for a colleague the case is not assigned to: the case's
 * links answer only for the people it is assigned to, so the card says so
 * instead of listing them (board DqCaseParties Toegang), on the simple case
 * layout (switched for the run, restored after).
 *
 * The colleague is a fresh account holding a role on the case (an adviser),
 * which is what lets somebody the case is not assigned to open it at all
 * (register.d/99-case-role-binding-grants-read.json); the case is assigned to
 * admin and carries a live link, so a card that listed links to anyone would
 * show it.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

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
const SHARES = `/index.php/apps/${REGISTER}/api/shares`

/** The colleague, unique per run so no earlier run's assignment applies. */
const COLLEAGUE = `e2e-collega-${RUN_PREFIX.slice(-10)
	.toLowerCase()
	.replace(/[^a-z0-9]/g, '')}`
const PASSWORD = 'Collega-wachtwoord-2026!'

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

	await ensureUser(api, token, COLLEAGUE, PASSWORD)

	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Toegang voor een collega`,
			caseType: caseTypeId,
			assignee: 'admin',
		}),
	)
	// A role on the case is how the colleague may open it. The role schema
	// requires a role type; the first one the instance declares is borrowed.
	const roleType = (await listObjects(api, 'roleType'))[0]
	expect(roleType, 'the instance must declare at least one role type').toBeTruthy()
	await createObject(api, token, 'role', {
		name: `${RUN_PREFIX} Adviseur`,
		case: caseId,
		roleType: objectId(roleType),
		participant: COLLEAGUE,
		holderUid: COLLEAGUE,
	})

	const minted = await api.post(SHARES, {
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
	await api.delete(`/ocs/v2.php/cloud/users/${COLLEAGUE}`, {
		headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
	})
	await api.dispose()
})

test.describe('the Access card for a colleague', () => {
	test.setTimeout(180_000)

	// @e2e case-page::a-reader-the-case-is-not-assigned-to
	test('says only the assigned people see the links, and lists none', async ({
		browser,
		baseURL,
	}) => {
		const context = await browser.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		await login(page, COLLEAGUE, PASSWORD)

		await page.goto(`${APP_URL}cases/${caseId}#case-parties-card`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const card = page
			.locator('section, article, .cn-card, [class*="card"]')
			.filter({
				has: page.getByText('Who may open this case, and why', {
					exact: true,
				}),
			})
			.last()
		await expect(card).toBeVisible({ timeout: 60_000 })
		await expect(card).toContainText(
			'Only the people this case is assigned to can see its links',
		)
		await expect(card).not.toContainText('Link for Sanne de Vries')

		await context.close()
	})
})
