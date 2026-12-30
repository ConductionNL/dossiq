/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Access card on the case's Parties tab lists the case's access links
 * (board DqCaseParties Toegang), on the simple case layout (switched for the
 * run, restored after).
 *
 * The link is minted the way the Sharing tab mints one, through dossiq's
 * share endpoint, so OpenRegister holds a real link and the card reads it
 * back from dossiq's own link list.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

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
const SHARES = `/index.php/apps/${REGISTER}/api/shares`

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
	// The handler the case is assigned to is the signed-in admin.
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Toegang via link`,
			caseType: caseTypeId,
			assignee: 'admin',
		}),
	)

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
	await api.dispose()
})

test.describe('the Access card', () => {
	test.setTimeout(180_000)

	// @e2e case-page::a-live-link-with-an-end-date
	test('lists a live link with its holder, what it allows and when it ends', async ({
		page,
	}) => {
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

		const row = card
			.locator('li, [role="listitem"], [role="row"], [class*="row"]')
			.filter({ hasText: 'Link for Sanne de Vries' })
			.last()
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText(
			'Read only, without an account · the link can end',
		)
		// The end date as a pill: 15 November, in the reader's date format.
		await expect(row).toContainText(/Expires\s+(Nov(ember)?\s+15|15\s+Nov)/i)
		// The holder's initials in a 32px circle.
		const initials = row.getByText('SV', { exact: true }).first()
		await expect(initials).toBeVisible()
		const box = await initials
			.locator('xpath=ancestor-or-self::*[contains(@class,"avatar")][1]')
			.boundingBox()
		expect(box?.width ?? 0).toBeCloseTo(32, 0)
		// A live link ends in the button that revokes it.
		await expect(row.getByRole('button', { name: 'Revoke link' })).toBeVisible()
	})
})
