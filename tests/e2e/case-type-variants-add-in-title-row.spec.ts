/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * "Add a variant" sits in the Variants card's title row on a case type's
 * Phases and tasks tab, and pressing it opens the name and description fields
 * above the variants (case-types "Variant toevoegen sits in the Varianten
 * title row", scenario "Adding a variant").
 *
 * Only the browser acts: the API seeds one run case type (removed afterwards)
 * and pins the simple menu structure, which carries the tab, restored after.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { cleanupRunObjects, getRequestToken, seedStateMachine } from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseTypeId = ''

test.describe('Adding a variant from the Variants title row', () => {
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

	// @e2e case-types::adding-a-variant
	test('the button stands beside the title, and opens the name and description above the variants', async ({ page }) => {
		test.setTimeout(120_000)
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const more = page.getByRole('tab', { name: /^(More|Meer)$/ })
		await expect(more).toBeVisible({ timeout: 30_000 })
		await more.click()
		await page.getByRole('menuitem', { name: /^(Phases and tasks|Fasen en taken)\b/ }).click()

		const card = page.locator('.cn-widget-wrapper')
			.filter({ has: page.getByRole('heading', { name: /^(Variants|Varianten)$/, level: 2 }) })
		const title = card.getByRole('heading', { name: /^(Variants|Varianten)$/, level: 2 })
		await expect(title).toBeVisible({ timeout: 30_000 })
		const empty = card.getByText(/^(This case type has one route, no variants|Dit zaaktype heeft één route, geen varianten)$/)
		await expect(empty).toBeVisible()

		// The add button shares the title's row: their vertical extents overlap.
		const add = card.getByRole('button', { name: /^(Add a variant|Variant toevoegen)$/ }).first()
		await expect(add).toBeVisible()
		const titleBox = await title.boundingBox()
		const addBox = await add.boundingBox()
		expect(titleBox && addBox, 'both are drawn').toBeTruthy()
		expect(addBox!.y, 'the button starts above the title\'s bottom').toBeLessThan(titleBox!.y + titleBox!.height)
		expect(addBox!.y + addBox!.height, 'the button ends below the title\'s top').toBeGreaterThan(titleBox!.y)
		expect(addBox!.x, 'the button stands beside the title').toBeGreaterThan(titleBox!.x + titleBox!.width)

		// No fields before the press; the press opens them above the variants.
		const name = card.getByRole('textbox', { name: /^(Name|Naam)$/ })
		const description = card.getByRole('textbox', { name: /^(Description|Omschrijving|Beschrijving)$/ })
		await expect(name).toHaveCount(0)
		await add.click()
		await expect(name).toBeVisible()
		await expect(description).toBeVisible()
		const nameBox = await name.boundingBox()
		const emptyBox = await empty.boundingBox()
		expect(nameBox!.y, 'the fields open above the variants').toBeLessThan(emptyBox!.y)
		expect(nameBox!.y, 'and below the title row').toBeGreaterThan(titleBox!.y)
	})
})
