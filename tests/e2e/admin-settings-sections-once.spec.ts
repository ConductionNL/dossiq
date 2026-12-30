/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Three admin settings requirements, read from the page itself:
 * - the shared mailbox section is drawn once, on the System tab, and the
 *   delegated EmailSettings form does not draw a second copy of it;
 * - an optional app whose id has not moved with its new product name is
 *   listed under the product name (Filinq, looked up as `docudesk`);
 * - tenant onboarding's Tenant field starts at the card's content edge, the
 *   same edge the section heading starts at.
 *
 * Tabs are opened by their address fragment, so the spec reads the same on an
 * English and a Dutch instance; texts are matched in both languages.
 */

import { expect, test } from '@playwright/test'
import { PAGE_LOAD } from './helpers/nav.ts'

/** The dossiq admin settings page. */
const SETTINGS = '/index.php/settings/admin/dossiq'

/** The shared mailbox section's name, English and Dutch. */
const MAILBOX = /^(Case email: shared mailbox|Zaak-e-mail: gedeelde mailbox)$/

test.describe('admin settings: sections and app names', () => {
	test.setTimeout(120_000)

	// @e2e admin-settings::the-delegated-email-form
	test('the shared mailbox settings appear once, on the System tab', async ({
		page,
	}) => {
		await page.goto(`${SETTINGS}#system`, PAGE_LOAD)
		await expect(page.getByRole('tab').nth(1)).toHaveAttribute(
			'aria-selected',
			'true',
		)

		// The section is below the fold and only reads its settings when the
		// reader scrolls towards it.
		const section = page.locator('#section-mailbox')
		await expect(async () => {
			await page
				.locator('[data-section="section-mailbox"]')
				.first()
				.scrollIntoViewIfNeeded({ timeout: 2_000 })
			await expect(section).toBeVisible({ timeout: 2_000 })
		}).toPass({ timeout: 60_000 })
		await section.scrollIntoViewIfNeeded()

		await expect(section.getByRole('heading', { name: MAILBOX })).toBeVisible({
			timeout: 20_000,
		})
		await expect(
			page.getByRole('heading', { name: MAILBOX }),
			'the mailbox section is drawn once',
		).toHaveCount(1)
		await expect(
			page.locator('#section-mailbox'),
			'one mailbox section in the page',
		).toHaveCount(1)
	})

	// @e2e admin-settings::a-renamed-app-whose-id-has-not-moved
	test('Filinq is listed by its product name while the instance is asked for docudesk', async ({
		page,
	}) => {
		await page.goto(`${SETTINGS}#advanced`, PAGE_LOAD)
		await expect(page.getByTestId('prerequisites-block')).toBeVisible({
			timeout: 30_000,
		})

		const row = page.getByTestId('prerequisite-app-filinq')
		await expect(row).toBeVisible({ timeout: 20_000 })
		await expect(
			row.getByRole('rowheader'),
			'the row carries the product name, not the id it is looked up by',
		).toHaveText('Filinq')
		await expect(row).toContainText(/present|missing|aanwezig|ontbreekt/)
		await expect(
			page.getByTestId('prerequisite-app-docudesk'),
			'the old id is not a row of its own',
		).toHaveCount(0)
	})

	// @e2e admin-settings::tenant-onboarding
	test("the Tenant label of tenant onboarding starts at the card's content edge", async ({
		page,
	}) => {
		await page.goto(`${SETTINGS}#advanced`, PAGE_LOAD)
		await expect(page.getByRole('tab').last()).toHaveAttribute(
			'aria-selected',
			'true',
		)

		const heading = page
			.getByRole('heading', {
				name: /^(Tenant onboarding|Tenant-onboarding)$/,
			})
			.first()
		const block = page.locator('.tenant-onboarding')
		await expect(async () => {
			await heading.scrollIntoViewIfNeeded({ timeout: 2_000 })
			await expect(block).toBeVisible({ timeout: 2_000 })
		}).toPass({ timeout: 60_000 })

		const label = block
			.locator('label')
			.filter({ hasText: /^\s*Tenant\s*$/ })
			.first()
		await expect(label).toBeVisible({ timeout: 20_000 })
		const edge = (await heading.boundingBox())?.x ?? Number.NaN
		const start = (await label.boundingBox())?.x ?? Number.NaN
		expect(
			Number.isFinite(edge) && Number.isFinite(start),
			'both boxes are measured',
		).toBeTruthy()
		expect(
			Math.abs(start - edge),
			`the Tenant label starts at ${start}px, the content edge is at ${edge}px`,
		).toBeLessThanOrEqual(2)
	})
})
