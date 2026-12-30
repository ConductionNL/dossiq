/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who reaches the Dossiq admin settings: a Nextcloud administrator finds the
 * Dossiq entry in the administration navigation and opens the page; a regular
 * account and a group administrator (not a full administrator) get neither the
 * entry nor the page, the direct address answers 403.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser, login } from './helpers/auth.ts'
import { getRequestToken, RUN_PREFIX } from './helpers/fixtures.ts'

const SETTINGS = '/index.php/settings/admin/dossiq'
const ENTRY = 'a[href$="/settings/admin/dossiq"]'
const SUFFIX = RUN_PREFIX.slice(-10)
	.toLowerCase()
	.replace(/[^a-z0-9]/g, '')
const REGULAR = `e2e-gewoon-${SUFFIX}`
const GROUP_ADMIN = `e2e-groepsbeheer-${SUFFIX}`
const GROUP = `e2e-groep-${SUFFIX}`
const PASSWORD = 'Collega-wachtwoord-2026!'
const OCS = { 'OCS-APIRequest': 'true' }

let api: APIRequestContext
let token: string

/**
 * Sign in as a fresh account in its own browser context.
 *
 * @param browser The browser.
 * @param baseURL The instance.
 * @param uid     The account.
 * @return The signed-in page.
 */
async function signInAs(
	browser: Browser,
	baseURL: string | undefined,
	uid: string,
): Promise<Page> {
	const context = await browser.newContext({
		baseURL,
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await login(page, uid, PASSWORD)
	return page
}

test.describe('who reaches the Dossiq admin settings', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		await ensureUser(api, token, REGULAR, PASSWORD)
		await ensureUser(api, token, GROUP_ADMIN, PASSWORD)
		await api.post('/ocs/v2.php/cloud/groups?format=json', {
			headers: { ...OCS, requesttoken: token },
			form: { groupid: GROUP },
		})
		await api.post(`/ocs/v2.php/cloud/users/${GROUP_ADMIN}/groups?format=json`, {
			headers: { ...OCS, requesttoken: token },
			form: { groupid: GROUP },
		})
		const made = await api.post(
			`/ocs/v2.php/cloud/users/${GROUP_ADMIN}/subadmins?format=json`,
			{
				headers: { ...OCS, requesttoken: token },
				form: { groupid: GROUP },
			},
		)
		expect(
			made.status(),
			'the account becomes a group administrator',
		).toBeLessThan(300)
	})

	test.afterAll(async () => {
		for (const uid of [REGULAR, GROUP_ADMIN]) {
			await api.delete(`/ocs/v2.php/cloud/users/${uid}?format=json`, {
				headers: { ...OCS, requesttoken: token },
			})
		}
		await api.delete(`/ocs/v2.php/cloud/groups/${GROUP}?format=json`, {
			headers: { ...OCS, requesttoken: token },
		})
		await api.dispose()
	})

	// @e2e admin-settings::admin-settings-page-is-accessible
	test('an administrator finds Dossiq in the administration navigation and opens its page', async ({
		page,
	}) => {
		await page.goto('/index.php/settings/admin/overview')
		const entry = page.locator(ENTRY).first()
		await expect(entry).toBeVisible({ timeout: 60_000 })
		await entry.click()
		await expect(page).toHaveURL(/settings\/admin\/dossiq/)
		await expect(page.getByRole('tab').first()).toBeVisible({ timeout: 60_000 })
	})

	// @e2e admin-settings::regular-users-cannot-access-admin-settings
	test('a regular account has no Dossiq entry and the direct address answers 403', async ({
		browser,
		baseURL,
	}) => {
		const page = await signInAs(browser, baseURL, REGULAR)
		await page.goto('/index.php/settings/user')
		await expect(page.getByRole('heading').first()).toBeVisible()
		await expect(page.locator(ENTRY)).toHaveCount(0)
		const direct = await page.goto(SETTINGS)
		expect(direct?.status()).toBe(403)
		await expect(page.getByRole('tab')).toHaveCount(0)
	})

	// @e2e admin-settings::group-admin-access
	test('a group administrator who is not a full administrator is refused too', async ({
		browser,
		baseURL,
	}) => {
		const page = await signInAs(browser, baseURL, GROUP_ADMIN)
		const direct = await page.goto(SETTINGS)
		expect(direct?.status()).toBe(403)
		await expect(page.getByRole('tab')).toHaveCount(0)
	})
})
