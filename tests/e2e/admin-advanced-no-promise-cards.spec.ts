/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * No admin card promises what it does not do (admin-settings "Mandate matrix
 * settings"): the Advanced (Geavanceerd) tab draws no "Mandate matrix: system
 * settings" card and no card says a later delivery will fill it.
 *
 * WHAT IS ASSERTED, AND WHY THIS WAY
 * ----------------------------------
 * The absence only means something once the tab has drawn its cards, so the
 * test first waits for the tab's heading and sections (a control that fails
 * on a blank or still-loading tab), checks the mandate matrix keeps its
 * working card but not the retired "system settings" one, then reads the
 * page text, in English and Dutch, for "This panel will" / "Dit paneel
 * zal ... bevatten".
 */

import { expect, test } from '@playwright/test'
import { PAGE_LOAD } from './helpers/nav.ts'

const SETTINGS = '/index.php/settings/admin/dossiq'

test.describe('The Advanced tab promises nothing it does not do', () => {
	// @e2e admin-settings::mandate-matrix-settings
	test('no Mandate matrix system settings card and no card that a later delivery will fill', async ({
		page,
	}) => {
		await page.goto(`${SETTINGS}#advanced`, PAGE_LOAD)

		// Control: the Advanced tab has drawn its sections.
		const sections = page.locator('[id^="section-"]:visible')
		await expect
			.poll(async () => sections.count(), { timeout: 30_000 })
			.toBeGreaterThan(2)
		await expect(page.locator('#section-search-index-rows')).toBeAttached({
			timeout: 30_000,
		})

		await expect(
			page.getByRole('heading', {
				name: /^(Dossiq administration: advanced|Dossiq-beheer: geavanceerd)/,
			}),
		).toBeVisible({ timeout: 30_000 })
		const headings = (await page.getByRole('heading').allInnerTexts()).map(
			(name) => name.trim(),
		)
		expect(
			headings.some((name) => /^(Mandate matrix|Mandaatmatrix)/.test(name)),
			`the mandate matrix has its working card (got ${headings.join(' | ')})`,
		).toBe(true)
		expect(
			headings.filter((name) =>
				/^(Mandate matrix: system settings|Mandaatmatrix: systeeminstellingen)$/i.test(
					name,
				),
			),
		).toEqual([])
		const text = await page.locator('body').innerText()
		expect(text.length, 'the tab has text to read').toBeGreaterThan(200)
		expect(text, 'the text read is the Advanced tab').toMatch(
			/Prerequisites|Voorwaarden/,
		)
		expect(text).not.toMatch(
			/Mandate matrix: system settings|Mandaatmatrix: systeeminstellingen/i,
		)
		expect(text).not.toMatch(/This panel will|Dit paneel zal/i)
		expect(text).not.toMatch(/is being delivered in|wordt geleverd in de/i)
	})
})
