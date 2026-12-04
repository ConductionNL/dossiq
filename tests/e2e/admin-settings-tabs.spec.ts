/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page keeps the open tab in the address fragment (fleet change
 * admin-settings-tabs, hydra ADR-004 Settings). An older `?tab=<id>` address
 * still opens its tab, as `#<id>`.
 *
 * Tabs are found by position and aria-selected, not by label, so the spec
 * reads the same on an English and a Dutch instance. The order is the
 * adminTabs() order: general, system, integrations, mail, ..., advanced last.
 *
 * NOT RUN IN THE LANE THAT WROTE IT. Written so the nightly and the live lane
 * own it (openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md 2.2).
 *
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-keeps-the-open-tab-in-the-address-fragment
 */

import { expect, test } from '@playwright/test'
import { PAGE_LOAD } from './helpers/nav.ts'

/** The dossiq admin settings page. */
const SETTINGS = '/index.php/settings/admin/dossiq'

test.describe('admin settings tabs in the fragment', () => {
	test('#system opens the System tab', async ({ page }) => {
		await page.goto(`${SETTINGS}#system`, PAGE_LOAD)
		const tabs = page.getByRole('tab')
		await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true')
		await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'false')
	})

	// nextcloud-vue's CnAdminSettingsShell writes each picked tab as a new
	// history entry, so Back returns to the tab open before it (nextcloud-vue
	// change admin-settings-tab-in-fragment, settings-board-look spec).
	test('opening another tab writes its id to the fragment, and Back returns to the tab before it', async ({ page }) => {
		await page.goto(`${SETTINGS}#general`, PAGE_LOAD)
		const tabs = page.getByRole('tab')
		await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'true')
		const before = await page.evaluate(() => window.history.length)
		await tabs.nth(3).click()
		await expect(page).toHaveURL(/#mail$/)
		expect(await page.evaluate(() => window.history.length)).toBe(before + 1)
		await page.goBack()
		await expect(page).toHaveURL(/#general$/)
		await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'true')
	})

	test('an older ?tab= address lands on the fragment form', async ({ page }) => {
		await page.goto(`${SETTINGS}?tab=advanced#section-term-definitions-all`, PAGE_LOAD)
		await expect(page).toHaveURL(/\/settings\/admin\/dossiq#advanced$/)
		await expect(page.getByRole('tab').last()).toHaveAttribute('aria-selected', 'true')
		await expect(page.locator('#section-term-definitions-all')).toBeInViewport()
	})
})
