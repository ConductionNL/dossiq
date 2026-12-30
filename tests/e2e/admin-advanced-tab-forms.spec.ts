/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two sections of the admin page's Advanced tab, read in the browser: the
 * Queue urgency form refuses a weight above its bound before anything is sent,
 * and Tenant onboarding says what is empty when no tenant is chosen.
 */

import type { Locator, Page, Request } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PAGE_LOAD } from './helpers/nav.ts'

/** The dossiq admin settings page, on its Advanced tab. */
const ADVANCED = '/index.php/settings/admin/dossiq#advanced'

/** The Advanced tab, in English or Dutch. */
const ADVANCED_TAB = /^(Advanced|Geavanceerd)\b/

/**
 * Open the admin page on its Advanced tab.
 *
 * @param page The page.
 */
async function openAdvanced(page: Page): Promise<void> {
	await page.goto(ADVANCED, PAGE_LOAD)
	const tab = page.getByRole('tab', { name: ADVANCED_TAB })
	await expect(tab).toBeVisible({ timeout: 60_000 })
	if ((await tab.getAttribute('aria-selected')) !== 'true') {
		await tab.click()
	}
}

/**
 * The Queue urgency section, open.
 *
 * @param page The page.
 * @return The section.
 */
async function urgencySection(page: Page): Promise<Locator> {
	await openAdvanced(page)
	const section = page.locator('#section-queue-urgency')
	await expect(section).toBeVisible({ timeout: 60_000 })
	return section
}

test.describe('The Advanced tab forms', () => {
	test.setTimeout(180_000)

	// @e2e admin-settings::an-out-of-bounds-weight-is-refused-in-the-form
	test('a priority weight of 80 is refused in the form, which says 0 to 50, and nothing is sent', async ({
		page,
	}) => {
		const section = await urgencySection(page)
		const field = section.getByTestId('cn-settings-field-queue_priority_weight')
		const input = field.locator('input')
		await expect(input).toBeVisible({ timeout: 30_000 })
		const before = await input.inputValue()
		// The field states its range before anything is typed.
		await expect(field).toContainText(/0 to 50|0 tot 50/)

		const writes: Request[] = []
		page.on('request', (request) => {
			if (
				request.method() !== 'GET'
				&& /\/apps\/dossiq\/(api\/)?settings/.test(request.url())
			) {
				writes.push(request)
			}
		})

		await input.fill('80')
		await section.getByTestId('cn-settings-fields-save').click()

		// The refusal names the ceiling that was crossed.
		await expect(field).toContainText(/at most 50|hoogstens 50|maximaal 50/, {
			timeout: 15_000,
		})
		await expect(section.getByText(/^(Saved|Opgeslagen)\.?$/)).toHaveCount(0)
		expect(
			writes.map((request) => `${request.method()} ${request.url()}`),
			'nothing is sent',
		).toEqual([])

		// And the stored value is the one from before.
		await page.reload(PAGE_LOAD)
		const again = await urgencySection(page)
		await expect(
			again
				.getByTestId('cn-settings-field-queue_priority_weight')
				.locator('input'),
		).toHaveValue(before, {
			timeout: 60_000,
		})
	})

	// @e2e admin-settings::reading-the-credentials-section
	test('the Credentials section of the settings dialog has no em-dash', async ({
		page,
	}) => {
		await page.goto('/apps/dossiq/#user-settings', PAGE_LOAD)
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible(PAGE_LOAD)
		const section = dialog.locator('#settings-section_credentials')
		await dialog
			.getByRole('link', { name: /^(Credentials|Inloggegevens|Referenties)$/ })
			.first()
			.click()
			.catch(() => section.scrollIntoViewIfNeeded())
		await expect(section).toBeVisible(PAGE_LOAD)

		// A control: the section says something, so an empty render cannot pass.
		await expect
			.poll(async () => (await section.innerText()).trim().length, {
				timeout: 30_000,
			})
			.toBeGreaterThan(20)
		expect(await section.innerText()).not.toContain('—')
	})

	// @e2e admin-settings::tenant-onboarding-without-a-tenant
	test('tenant onboarding without a tenant says what to choose', async ({
		page,
	}) => {
		await openAdvanced(page)
		// The section renders its body once it is near the viewport.
		await page
			.getByRole('heading', {
				name: /^(Tenant onboarding|Tenant-onboarding)$/,
			})
			.first()
			.scrollIntoViewIfNeeded({ timeout: 60_000 })
		const empty = page.getByTestId('tenant-onboarding-empty')
		await expect(empty).toBeVisible({ timeout: 60_000 })
		await expect(empty).toContainText(
			/Select a tenant to view onboarding progress\.|Selecteer een tenant/,
		)
	})
})
