/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * On a case type's Overview the Translations card stands beside Privacy, in
 * the same row, with the languages as rows inside it (case-types, scenario
 * DqCaseTypeOverview "Vertalingen sits beside Privacy as a card, its rows
 * Nederlands and English inside it").
 *
 * A run case type (removed afterwards) on the simple menu structure, which
 * draws this Overview (restored afterwards).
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

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseTypeId = ''

test.describe('Translations beside Privacy on the Overview', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: process.env.ADMIN_USER ?? 'admin',
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		structureBefore = await pinMenuStructure(api, token, 'simple')
		caseTypeId = (await seedStateMachine(api, token)).caseTypeId
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::vertalingen-card-beside-privacy
	test("Translations is a card in Privacy's row, right of it, with Dutch and English as rows", async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const privacy = page.getByRole('heading', { name: /^Privacy$/, level: 2 })
		const translations = page.getByRole('heading', {
			name: /^(Translations|Vertalingen)$/,
			level: 2,
		})
		await expect(privacy).toBeVisible({ timeout: 30_000 })
		await expect(translations).toBeVisible()

		const p = await privacy.boundingBox()
		const t = await translations.boundingBox()
		expect(p && t, 'both cards are drawn').toBeTruthy()
		expect(
			Math.abs(t!.y - p!.y),
			'the two titles stand in one row',
		).toBeLessThan(24)
		expect(t!.x, 'Translations stands right of Privacy').toBeGreaterThan(
			p!.x + p!.width,
		)

		const card = page.getByRole('region', {
			name: /^(Translations|Vertalingen)$/,
		})
		await expect(card).toBeVisible()
		await expect(
			card
				.getByRole('listitem')
				.filter({ hasText: /^\s*(Dutch|Nederlands)(?![a-z])/ }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			card
				.getByRole('listitem')
				.filter({ hasText: /^\s*(English|Engels)(?![a-z])/ }),
		).toBeVisible()
	})
})
