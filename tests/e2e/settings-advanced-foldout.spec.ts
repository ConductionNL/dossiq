/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Advanced foldout at the foot of the app menu, as an administrator opens
 * it: it starts with Case types, Attributes, Templates and Object types, in
 * that order, and offers no Catalogue entry. In either menu structure, so the
 * test opens it once under `full` and once under `simple`, and puts the
 * instance's own setting back afterwards.
 *
 * @spec openspec/specs/settings-navigation/spec.md#scenario-an-administrator-opens-advanced
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken, REGISTER } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

let api: APIRequestContext
let token: string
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

/**
 * Open the app and unfold Advanced, the way an administrator does.
 *
 * @param page The page.
 * @return The labels of the foldout's menu entries, in order.
 */
async function openAdvanced(page: Page): Promise<string[]> {
	await page.goto(APP_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	const foldout = page.getByTestId('cn-nav-settings')
	const toggle = foldout.getByRole('button', { name: /^(Advanced|Geavanceerd)$/ })
	await expect(toggle).toBeVisible({ timeout: 30_000 })
	await toggle.click()
	await expect(toggle).toHaveAttribute('aria-expanded', 'true')

	// The foldout's own entries; Personal and Admin settings above them are
	// links to Nextcloud's settings, not entries of this menu.
	const entries = foldout.locator('[data-testid^="cn-nav-entry-"]')
	await expect(entries.first()).toBeVisible()
	return (await entries.allInnerTexts()).map((text) => text.split('\n')[0].trim())
}

test.describe('the Advanced foldout for an administrator', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const current = await api.get(SETTINGS_API, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		const body = await current.json()
		menuBefore = String((body.config ?? body).menu_structure ?? '')
	})

	test.afterAll(async () => {
		await saveMenuStructure(menuBefore === 'simple' ? 'simple' : 'full')
		await api.dispose()
	})

	for (const structure of ['full', 'simple']) {
		// @e2e settings-navigation::an-administrator-opens-advanced
		test(`starts with the four configuration entries and has no Catalogue (${structure} menu)`, async ({
			page,
		}) => {
			await saveMenuStructure(structure)
			const labels = await openAdvanced(page)

			expect(
				labels.slice(0, 4),
				`Advanced lists ${labels.join(' | ')}`,
			).toEqual([
				expect.stringMatching(/^(Case types|Zaaktypen)$/),
				expect.stringMatching(/^(Attributes|Attributen)$/),
				expect.stringMatching(/^(Templates|Sjablonen)$/),
				expect.stringMatching(/^(Object types|Objecttypen)$/),
			])
			expect(
				labels.filter((label) => /^(Catalogue|Catalogus)$/.test(label)),
			).toEqual([])
		})
	}
})
