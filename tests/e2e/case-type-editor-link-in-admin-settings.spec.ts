/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Case types pages are the only case type editor (case-types
 * REQ-CT-EDIT-1). An administrator who looks for it in dossiq's admin settings
 * finds a Case type management section that sends them to the Case types page,
 * and following it lands on that page with its list.
 */

import { expect, test } from '@playwright/test'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

/** The dossiq admin settings page. */
const SETTINGS = '/index.php/settings/admin/dossiq'

test.describe('the case type editor from the admin settings', () => {
	test.setTimeout(120_000)

	// @e2e case-types::an-administrator-looks-for-the-case-type-editor-in-admin-settings
	test('the Case type management section links to the Case types page, and the link opens it', async ({
		page,
	}) => {
		await page.goto(SETTINGS, PAGE_LOAD)
		// The section sits on one of the settings tabs; open them in turn until
		// it is drawn.
		const heading = page.getByRole('heading', {
			name: /^(Case type management|Zaaktypebeheer)$/,
		})
		const tabs = page.getByRole('tab')
		await expect(tabs.first()).toBeVisible({ timeout: 30_000 })
		const count = await tabs.count()
		for (let index = 0; index < count; index++) {
			if (await heading.isVisible().catch(() => false)) {
				break
			}
			await tabs.nth(index).click()
			await heading
				.waitFor({ state: 'visible', timeout: 5_000 })
				.catch(() => undefined)
		}
		await expect(heading).toBeVisible()

		const section = page
			.locator('section, .settings-section')
			.filter({ has: heading })
			.last()
		await expect(section).toContainText(
			/managed on the Case types page|beheerd op de pagina Zaaktypen/,
		)
		const link = section.getByRole('link', {
			name: /^(Open the case types|Open de zaaktypen)$/,
		})
		await expect(link).toHaveAttribute(
			'href',
			/\/apps\/dossiq\/settings\/case-types$/,
		)

		await link.click()
		await expect(page).toHaveURL(/\/apps\/dossiq\/settings\/case-types$/, {
			timeout: 30_000,
		})
		await dismissSupportDialog(page)
		await expect(page.getByTestId('cn-object-row').first()).toBeVisible({
			timeout: 60_000,
		})
	})
})
