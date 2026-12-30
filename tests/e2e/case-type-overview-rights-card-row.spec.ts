/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "The Overview shows a case type's rights per role", scenario
 * "Rights card row for the permit case type": a matrix granting
 * Vergunningverlener read, update and delete in Vergunningen and list in
 * Toezicht, without a mandate, reads "Vergunningen, Toezicht · Alle fasen ·
 * Nee · Alles" on the Overview's Rechten card, and Bewerken opens the Rights
 * tab with the matrix.
 *
 * 🔴 The row is read on the live page from the matrix seeded on the case
 * type: a card that dropped the list-only department, limited handling to a
 * phase, or read documents from the case verbs wrongly fails the cells.
 *
 * The admin reads the page in Dutch for this file only (provisioning API,
 * put back after). Seeded names carry RUN_PREFIX.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	patchObject,
	RUN_PREFIX,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const ADMIN = process.env.ADMIN_USER ?? 'admin'
const ROLE = 'Vergunningverlener'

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

test.describe("The Overview shows a case type's rights per role", () => {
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
		await patchObject(api, token, 'caseType', caseTypeId, {
			title: `${RUN_PREFIX} Omgevingsvergunning`,
			rightsMatrix: [
				{
					role: ROLE,
					department: 'Vergunningen',
					confidentiality: 'vertrouwelijk',
					actions: ['read', 'update', 'delete'],
				},
				{
					role: ROLE,
					department: 'Toezicht',
					confidentiality: 'vertrouwelijk',
					actions: ['list'],
				},
			],
		})
	})

	test.afterAll(async () => {
		await setLanguage(languageBefore)
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::rights-card-row-for-the-permit-case-type
	test('the Vergunningverlener row reads Vergunningen, Toezicht · Alle fasen · Nee · Alles, and Bewerken opens the Rights tab', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const card = page
			.locator('.cn-widget-wrapper')
			.filter({
				has: page.getByRole('heading', { name: /^Rechten$/ }),
			})
			.filter({ visible: true })
		await expect(card).toBeVisible({ timeout: 60_000 })
		const row = card.locator('tbody tr').filter({ hasText: ROLE })
		await expect(row).toHaveCount(1, { timeout: 60_000 })
		await expect(row.locator('td')).toHaveText([
			ROLE,
			'Vergunningen, Toezicht',
			'Alle fasen',
			'Nee',
			'Alles',
		])

		await card.getByRole('button', { name: /^Bewerken$/ }).click()
		const rights = page.getByRole('tabpanel', { name: /^Rechten/ })
		await expect(rights).toBeVisible({ timeout: 30_000 })
		// The matrix: a row per department and confidentiality level ("Tot en met").
		const head = rights.locator('thead th')
		await expect(head.nth(1)).toHaveText('Afdeling', { timeout: 30_000 })
		await expect(head.nth(2)).toHaveText('Tot en met')
		const matrix = rights.locator('tbody tr').filter({ hasText: ROLE })
		await expect(matrix).toHaveCount(2)
		await expect(matrix.nth(0).locator('td').nth(1)).toHaveText('Vergunningen')
		await expect(matrix.nth(0).locator('td').nth(2)).toHaveText('Vertrouwelijk')
		await expect(matrix.nth(1).locator('td').nth(1)).toHaveText('Toezicht')
	})
})
