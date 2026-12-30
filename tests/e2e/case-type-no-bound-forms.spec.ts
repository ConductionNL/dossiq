/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types REQ-CTBF-01 "no forms": the Fields tab of a case type that no
 * form of another app opens says so in its "Forms that open this case type"
 * card, rather than drawing an empty list or an error.
 *
 * The card is the manifest's `case-type-bound-forms` record list, fed by
 * GET /api/case-types/{id}/bound-forms. The run seeds its own case type,
 * which no other app has a form for. The tab lives in the simple profile
 * (src/menu-layout.simple.json CaseTypeDetail), pinned for the run and put
 * back after.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	RUN_PREFIX,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { openCaseTypeTab } from './helpers/nav.ts'

const TITLE = `${RUN_PREFIX} Zonder formulieren`

let api: APIRequestContext
let token = ''
let profileBefore: 'full' | 'simple' = 'full'

test.describe('A case type no form of another app opens says so on its Fields tab', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		profileBefore = await pinMenuStructure(api, token, 'simple')

		await createObject(api, token, 'caseType', {
			title: TITLE,
			identifier: `${RUN_PREFIX.toLowerCase()}-no-bound-forms`,
			description: 'Throwaway caseType for case-type-no-bound-forms.',
			isDraft: false,
		})
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::no-forms
	test('the forms card reads "No form of another app opens this case type"', async ({
		page,
	}) => {
		const bound = page.waitForResponse(
			(response) =>
				/\/api\/case-types\/[^/]+\/bound-forms/.test(response.url()),
			{ timeout: 90_000 },
		)
		await openCaseTypeTab(page, TITLE, /^(Fields|Velden)/)
		const answer = await bound
		expect(answer.status(), 'GET bound-forms answers').toBe(200)

		const card = page.locator('.cn-widget-wrapper').filter({
			has: page.getByRole('heading', {
				name: /^(Forms that open this case type|Formulieren die dit zaaktype openen)$/,
			}),
		})
		await card.first().scrollIntoViewIfNeeded()
		await expect(card.first()).toContainText(
			/(No form of another app opens this case type|Geen formulier van een andere app opent dit zaaktype)/,
			{ timeout: 30_000 },
		)
		await expect(card.first()).not.toContainText(
			/(Mapping fits|required-unmapped)/,
		)
	})
})
