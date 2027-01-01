/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Translations card on a case type's Overview counts what each language
 * still lacks (case-types, scenario "Overview counts the English labels still
 * missing").
 *
 * The scenario speaks of two translatable labels. The shipped caseType schema
 * marks N of them (the count comes from the engine's own `languageMeta`
 * envelope, read here, not hard-coded), so the numbers asserted are the real
 * ones for the case type below: Dutch holds the title and the purpose, English
 * holds the title only. The card must say "2 of N labels" with "N-2 missing"
 * for Dutch and "1 of N labels" with "N-1 missing" for English, and neither
 * language may read "Fully translated".
 *
 * A run case type (removed afterwards) on the simple menu structure, which
 * draws this Overview (restored afterwards).
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseTypeId = ''
let labelCount = 0

test.describe('Translation counts on the Overview', () => {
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
		const row = await createObject(api, token, 'caseType', {
			title: { nl: `${RUN_PREFIX} Telling`, en: `${RUN_PREFIX} Count` },
			purpose: { nl: 'Doel van de telling' },
			isDraft: true,
			identifier: `${RUN_PREFIX.toLowerCase()}-tr`,
		})
		caseTypeId = objectId(row)
		// The labels the engine holds as translatable, as the card counts them.
		const res = await api.get(
			`/apps/openregister/api/objects/dossiq/caseType/${caseTypeId}?_translations=all&_translationMeta=true`,
		)
		expect(res.ok()).toBeTruthy()
		const body = await res.json()
		labelCount = Object.keys(body?._meta?.languageMeta ?? {}).length
		expect(
			labelCount,
			'the engine names the translatable labels',
		).toBeGreaterThan(2)
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::overview-counts-the-english-labels-still-missing
	test('Dutch holds two labels and English one: each row counts its labels and names what is missing', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const card = page.getByRole('region', {
			name: /^(Translations|Vertalingen)$/,
		})
		await expect(card).toBeVisible({ timeout: 30_000 })
		const dutch = card
			.getByRole('listitem')
			.filter({ hasText: /^\s*(Dutch|Nederlands)(?![a-z])/ })
		const english = card
			.getByRole('listitem')
			.filter({ hasText: /^\s*(English|Engels)(?![a-z])/ })
		await expect(dutch).toBeVisible({ timeout: 30_000 })
		await expect(english).toBeVisible()

		await expect(english).toContainText(`1 of ${labelCount} labels`)
		await expect(english).toContainText(`${labelCount - 1} missing`)
		await expect(english).not.toContainText('Fully translated')

		await expect(dutch).toContainText(`2 of ${labelCount} labels`)
		await expect(dutch).toContainText(`${labelCount - 2} missing`)
		await expect(dutch).not.toContainText('Fully translated')
	})
})
