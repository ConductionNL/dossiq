/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The shared mailbox card on the System tab, read in Dutch (admin-settings):
 * - the card is "Zaak-e-mail: gedeelde mailbox" with the board's sentence,
 *   and its first fields are the board's, in the board's order;
 * - the folder field reads "Map", not "Kaart": the section translates a
 *   label itself, and a label translated twice became the Dutch word for a
 *   geographic map.
 *
 * The signed-in user's language is set to Dutch through the provisioning API
 * for this file only and put back afterwards, so the rest of the suite reads
 * the instance as it found it.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PAGE_LOAD } from './helpers/nav.ts'

/** The dossiq admin settings page, System tab. */
const SYSTEM = '/index.php/settings/admin/dossiq#system'

let api: APIRequestContext
let uid = ''
let before = ''

/**
 * Set the signed-in user's language.
 *
 * @param value The language code; '' when it was not set.
 */
async function setLanguage(value: string): Promise<void> {
	const answer = await api.put(`/ocs/v2.php/cloud/users/${encodeURIComponent(uid)}?format=json`, {
		form: { key: 'language', value },
		headers: { 'OCS-APIREQUEST': 'true' },
	})
	expect(answer.ok(), `language set to "${value}" (${answer.status()})`).toBeTruthy()
}

test.describe.configure({ mode: 'serial' })

test.describe('the shared mailbox card in Dutch', () => {
	test.setTimeout(120_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({ baseURL, storageState: await context.storageState() })
		await context.close()
		const me = await api.get('/ocs/v2.php/cloud/user?format=json', { headers: { 'OCS-APIREQUEST': 'true' } })
		expect(me.ok()).toBeTruthy()
		const data = (await me.json()).ocs.data
		uid = String(data.id)
		before = String(data.language ?? '')
		await setLanguage('nl')
	})

	test.afterAll(async () => {
		await setLanguage(before === '' ? 'en' : before)
		await api.dispose()
	})

	// @e2e admin-settings::zaak-e-mail
	// @e2e admin-settings::the-shared-mailbox-folder
	test('the card reads Zaak-e-mail with the board\'s sentence and fields, and the folder field reads Map', async ({ page }) => {
		await page.goto(SYSTEM, PAGE_LOAD)
		await expect(page.getByRole('tab', { name: /^Systeem/ })).toHaveAttribute('aria-selected', 'true')

		const section = page.locator('#section-mailbox')
		await expect(async () => {
			await page.locator('[data-section="section-mailbox"]').first().scrollIntoViewIfNeeded({ timeout: 2_000 })
			await expect(section).toBeVisible({ timeout: 2_000 })
		}).toPass({ timeout: 60_000 })
		await section.scrollIntoViewIfNeeded()

		await expect(section.getByRole('heading', { name: 'Zaak-e-mail: gedeelde mailbox' })).toBeVisible({ timeout: 20_000 })
		await expect(section).toContainText('Mail aan de gedeelde mailbox komt binnen als zaak of bij een bestaande zaak.')

		// The folder field: "Map", and no field of the card reads "Kaart".
		await expect(section.getByText('Map', { exact: true }).first()).toBeVisible({ timeout: 20_000 })
		await expect(section.getByText('Kaart', { exact: true })).toHaveCount(0)

		// The board's fields, in its order, ahead of Geavanceerd.
		const text = (await section.innerText()).replace(/\s+/g, ' ')
		const order = [
			'Mailaccount voor intake',
			'Map',
			'Ophalen elke (seconden)',
			'Berichten per keer',
			'Zaaktype voor mail die niemand oppakt',
		].map((label) => text.indexOf(label))
		expect(order.every((at) => at >= 0), `every board field is drawn (${order.join(', ')})`).toBe(true)
		expect([...order].sort((a, b) => a - b), 'the fields stand in the board\'s order').toEqual(order)
	})
})
