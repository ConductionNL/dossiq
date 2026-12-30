/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "The Rules tab lists rules as rows", scenario "Rules tab deadline
 * calculation row": on the Rules tab the case's deadline calculation reads as
 * one row with the first sentence of the field's description ("Uiterste datum
 * voor de beslissing.") and the pill "Berekend", and the tab draws rows, no
 * table wider than its card.
 *
 * 🔴 The row is read from the live rule inventory of the case schema. A row
 * that printed the description's whole paragraph fails on the Algemene
 * termijnenwet sentence; a tab that went back to a table, or drew anything
 * past the card's right edge, fails the width check.
 *
 * The admin reads the page in Dutch for this file only (provisioning API,
 * given back after) on the simple menu structure (put back after). Seeded
 * names carry RUN_PREFIX.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const ADMIN = process.env.ADMIN_USER ?? 'admin'

let api: APIRequestContext
let token = ''
let languageBefore = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseTypeId = ''

/**
 * Set the admin's language through the provisioning API.
 *
 * @param language The language code, '' for the instance default.
 */
async function setLanguage(language: string): Promise<void> {
	const res = await api.put(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
		headers: { ...OCS, requesttoken: token },
		form: { key: 'language', value: language },
	})
	expect(res.ok(), `set language ${language} -> ${res.status()}`).toBeTruthy()
}

test.describe('The Rules tab draws the deadline calculation as a row', () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: ADMIN,
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		const me = await api.get(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
			headers: OCS,
		})
		languageBefore = (await me.json())?.ocs?.data?.language ?? ''
		await setLanguage('nl')
		structureBefore = await pinMenuStructure(api, token, 'simple')
		caseTypeId = (await seedStateMachine(api, token)).caseTypeId
	})

	test.afterAll(async () => {
		await setLanguage(languageBefore)
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::rules-tab-deadline-calculation-row
	test('the deadline calculation reads its first sentence with Berekend, and nothing is wider than the card', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const more = page.getByRole('tab', { name: /^Meer$/ })
		await expect(more).toBeVisible({ timeout: 60_000 })
		await more.click()
		await page.getByRole('menuitem', { name: /^Regels\b/ }).click()

		const panel = page.getByRole('tabpanel', { name: /^Regels/ })
		const deadline = panel
			.getByTestId('rules-row')
			.filter({ hasText: 'Uiterste datum voor de beslissing.' })
		await expect(deadline).toHaveCount(1, { timeout: 60_000 })
		// Only the first sentence of the field's description, not the paragraph.
		await expect(deadline).not.toContainText('Algemene termijnenwet')
		await expect(deadline.getByTestId('rules-pill')).toHaveText('Berekend')

		// Rows, not a table: nothing in the panel reaches past its card.
		await expect(panel.locator('table')).toHaveCount(0)
		const overflow = await panel.evaluate((el) => {
			const right = el.getBoundingClientRect().right
			return Array.from(el.querySelectorAll('*')).filter(
				(child) => child.getBoundingClientRect().right > right + 1,
			).length
		})
		expect(overflow, 'elements reaching past the Regels card').toBe(0)
	})
})
