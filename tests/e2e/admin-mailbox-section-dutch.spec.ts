/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin settings page read in Dutch (admin-settings). The shared mailbox
 * card on the System tab:
 * - the card is "Zaak-e-mail: gedeelde mailbox" with the board's sentence,
 *   and its first fields are the board's, in the board's order;
 * - the folder field reads "Map", not "Kaart": the section translates a
 *   label itself, and a label translated twice became the Dutch word for a
 *   geographic map.
 *
 * And on the Geavanceerd tab:
 * - the ZGW mapping row stored under `caseType` reads "Zaaktype";
 * - the decision tables card carries its text as body: 15px in the main ink,
 *   under "Beslistabellen (DMN)".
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

/** The dossiq admin settings page, Geavanceerd tab. */
const ADVANCED = '/index.php/settings/admin/dossiq#advanced'

let api: APIRequestContext
let uid = ''
let before = ''

/**
 * Set the signed-in user's language.
 *
 * @param value The language code; '' when it was not set.
 */
async function setLanguage(value: string): Promise<void> {
	const answer = await api.put(
		`/ocs/v2.php/cloud/users/${encodeURIComponent(uid)}?format=json`,
		{
			form: { key: 'language', value },
			headers: { 'OCS-APIREQUEST': 'true' },
		},
	)
	expect(
		answer.ok(),
		`language set to "${value}" (${answer.status()})`,
	).toBeTruthy()
}

test.describe.configure({ mode: 'serial' })

test.describe('the admin settings page in Dutch', () => {
	test.setTimeout(120_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		const me = await api.get('/ocs/v2.php/cloud/user?format=json', {
			headers: { 'OCS-APIREQUEST': 'true' },
		})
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
	test("the card reads Zaak-e-mail with the board's sentence and fields, and the folder field reads Map", async ({
		page,
	}) => {
		await page.goto(SYSTEM, PAGE_LOAD)
		await expect(page.getByRole('tab', { name: /^Systeem/ })).toHaveAttribute(
			'aria-selected',
			'true',
		)

		const section = page.locator('#section-mailbox')
		await expect(async () => {
			await page
				.locator('[data-section="section-mailbox"]')
				.first()
				.scrollIntoViewIfNeeded({ timeout: 2_000 })
			await expect(section).toBeVisible({ timeout: 2_000 })
		}).toPass({ timeout: 60_000 })
		await section.scrollIntoViewIfNeeded()

		await expect(
			section.getByRole('heading', { name: 'Zaak-e-mail: gedeelde mailbox' }),
		).toBeVisible({ timeout: 20_000 })
		await expect(section).toContainText(
			'Mail aan de gedeelde mailbox komt binnen als zaak of bij een bestaande zaak.',
		)

		// The folder field: "Map", and no field of the card reads "Kaart".
		await expect(section.getByText('Map', { exact: true }).first()).toBeVisible({
			timeout: 20_000,
		})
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
		expect(
			order.every((at) => at >= 0),
			`every board field is drawn (${order.join(', ')})`,
		).toBe(true)
		expect(
			[...order].sort((a, b) => a - b),
			"the fields stand in the board's order",
		).toEqual(order)
	})

	// @e2e admin-settings::case-type
	test('the ZGW mapping row stored under caseType reads Zaaktype', async ({
		page,
	}) => {
		await page.goto(ADVANCED, PAGE_LOAD)
		await expect(
			page.getByRole('tab', { name: /^Geavanceerd/ }),
		).toHaveAttribute('aria-selected', 'true')

		const table = page
			.getByRole('table')
			.filter({ has: page.getByRole('columnheader', { name: 'ZGW-bron' }) })
			.first()
		await expect(table).toBeVisible({ timeout: 30_000 })
		const first = table.locator('tbody tr > :first-child')
		await expect
			.poll(
				async () => (await first.allInnerTexts()).map((cell) => cell.trim()),
				{ timeout: 30_000 },
			)
			.toContain('Zaaktype')
		const names = (await first.allInnerTexts()).map((cell) => cell.trim())
		expect(
			names,
			'no row shows the stored key in place of its name',
		).not.toContain('caseType')
	})

	// @e2e admin-settings::dqadminadvanced
	test('the decision tables card reads its text as 15px body in the main ink', async ({
		page,
	}) => {
		await page.goto(ADVANCED, PAGE_LOAD)
		await expect(
			page.getByRole('tab', { name: /^Geavanceerd/ }),
		).toHaveAttribute('aria-selected', 'true')

		const card = page.locator('#section-dmn')
		await card.scrollIntoViewIfNeeded({ timeout: 30_000 })
		const title = card.getByRole('heading', { name: 'Beslistabellen (DMN)' })
		await expect(title).toBeVisible({ timeout: 30_000 })
		const body = card.getByText(
			/^Beslistabellen staan in het register decision-tables/,
		)
		await expect(body).toBeVisible()

		const look = await body.evaluate((node) => {
			const probe = document.createElement('span')
			probe.style.color = 'var(--color-main-text)'
			node.parentElement?.appendChild(probe)
			const ink = getComputedStyle(probe).color
			probe.remove()
			const style = getComputedStyle(node)
			return {
				size: style.fontSize,
				lineHeight: style.lineHeight,
				color: style.color,
				ink,
			}
		})
		expect(look.size).toBe('15px')
		expect(
			parseFloat(look.lineHeight) / 15,
			`line height ${look.lineHeight}`,
		).toBeCloseTo(1.5, 1)
		expect(
			look.color,
			'the body is in the main ink, not the muted description colour',
		).toBe(look.ink)

		const titleBox = await title.boundingBox()
		const bodyBox = await body.boundingBox()
		expect(
			(bodyBox?.y ?? 0) > (titleBox?.y ?? Number.POSITIVE_INFINITY),
			'the text stands under the title',
		).toBe(true)
	})
})
