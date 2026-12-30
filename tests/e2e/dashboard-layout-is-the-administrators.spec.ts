/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The Dashboard's layout is the administrator's (dashboard-layout-is-the-administrators
 * task 6, decision 29 Nov 2026 21:45Z): an administrator in buildiq edit mode
 * adds the ready-made "Cases you follow" widget, saves the page, and a second
 * handler opening the Dashboard sees it too.
 *
 * Measured live before the fix: Save page sent no request (dossiq passed no
 * persistManifestDelta to CnAppRoot), so the widget was gone after a reload,
 * for the administrator and for everyone else.
 *
 * Needs the buildiq app enabled (the edit button and the app-override store
 * are buildiq's); without it the test is skipped, not failed.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-layout-is-the-administrators/tasks.md#task-6
 */

import type { Browser, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login } from './helpers/auth.ts'

const OTHER_USER = process.env.E2E_USER_NAME || 'e2euser'
const OTHER_PASS = process.env.E2E_USER_PASS || 'e2e-user-pass'
const OVERRIDE = '/index.php/apps/buildiq/api/app-overrides/dossiq'
const DASHBOARD = '/index.php/apps/dossiq/dashboard'
const WIDGET = 'Cases you follow'

/**
 * Keep the product tour and the setup wizard from covering the page (both are
 * browser-local, so every fresh context needs it).
 *
 * @param page The page.
 */
async function suppressOverlays(page: Page): Promise<void> {
	await page.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-walkthrough-seen:dossiq', '999.0.0')
			for (let v = 0; v <= 20; v++) {
				window.localStorage.setItem(
					`cn-setup-wizard-dismissed:dossiq:${v}`,
					'1',
				)
			}
		} catch {
			// No localStorage: the overlays stay, the clicks below would show it.
		}
	})
}

/**
 * Open the Dashboard and wait for its widgets.
 *
 * @param page The page.
 */
async function openDashboard(page: Page): Promise<void> {
	await page.goto(DASHBOARD, { waitUntil: 'domcontentloaded' })
	await expect(
		page.getByRole('heading', { name: 'Dashboard', exact: true }),
	).toBeVisible({ timeout: 30_000 })
	await expect(
		page.locator('#content').getByText(WIDGET, { exact: true }).first(),
	).toBeVisible({ timeout: 30_000 })
}

/**
 * How many "Cases you follow" widgets the Dashboard shows.
 *
 * @param page The page.
 * @return The count.
 */
function followedWidgets(page: Page) {
	return page.locator('#content').getByText(WIDGET, { exact: true })
}

/**
 * Clear the stored page edits, as the administrator.
 *
 * @param page An administrator's page on the app.
 */
async function clearEdits(page: Page): Promise<void> {
	const token = await page.evaluate(() => (window as any).OC?.requestToken ?? '')
	const res = await page.request.delete(OVERRIDE, {
		headers: { requesttoken: token },
	})
	expect([200, 204, 404]).toContain(res.status())
}

/**
 * A second handler's page, logged in on its own browser context.
 *
 * @param browser The browser.
 * @param baseURL The instance.
 * @return The page.
 */
async function otherHandler(browser: Browser, baseURL: string): Promise<Page> {
	const context = await browser.newContext({
		baseURL,
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await suppressOverlays(page)
	await login(page, OTHER_USER, OTHER_PASS)
	return page
}

test.describe('The administrator arranges the Dashboard in buildiq edit mode', () => {
	test.setTimeout(240_000)

	test('a widget added and saved is there after a reload and for a second handler', async ({
		page,
		browser,
		baseURL,
	}) => {
		await suppressOverlays(page)
		await page.goto('/index.php/apps/dossiq/', { waitUntil: 'domcontentloaded' })
		const buildiqEnabled = (await page.request.get(OVERRIDE)).status() !== 404
		test.skip(!buildiqEnabled, 'buildiq is not enabled on this instance')
		await clearEdits(page)

		await openDashboard(page)
		const before = await followedWidgets(page).count()

		const menu = page.getByRole('button', { name: 'buildiq' })
		await menu.click()
		await page.getByText('Edit page', { exact: true }).click()
		await menu.click()
		await page.getByText('Add widget…', { exact: true }).click()
		const preset = page
			.locator('[data-testid^="cn-add-widget-modal-preset-"]')
			.filter({ hasText: WIDGET })
		await expect(preset).toBeVisible()
		await preset.click()
		await expect(preset).toBeHidden()

		const saved = page.waitForResponse(
			(r) =>
				r.url().includes('/apps/buildiq/api/app-overrides/dossiq')
				&& r.request().method() === 'PUT',
		)
		await menu.click()
		await page.getByText('Save page', { exact: true }).click()
		expect((await saved).status()).toBe(200)
		await expect(followedWidgets(page)).toHaveCount(before + 1)

		try {
			await page.reload({ waitUntil: 'domcontentloaded' })
			await openDashboard(page)
			await expect(followedWidgets(page)).toHaveCount(before + 1)

			const other = await otherHandler(browser, baseURL!)
			await openDashboard(other)
			await expect(followedWidgets(other)).toHaveCount(before + 1)
			await other.context().close()
		} finally {
			await clearEdits(page)
		}
	})
})
