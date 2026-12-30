/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "The Jeugdwet case type is drawn teal", scenario "Jeugdwet type
 * pill is teal": a case of the shipped Melding Jeugdwet case type (package
 * jeugdwet, colour teal) shows a teal type pill above its title.
 *
 * 🔴 Read on the live case page from the installed package: a package that
 * lost its colour draws the neutral pill and fails the tone check, another hue
 * fails it as well.
 *
 * The pill is drawn by the simple structure (menu-layout.simple.json
 * `typePill`), pinned for this file and put back after. The case carries
 * RUN_PREFIX and is removed afterwards; the package is installed through occ
 * when the instance does not hold it yet.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

/** The shipped Melding Jeugdwet case type (lib/Settings/packages/jeugdwet/case-type.json). */
const JEUGDWET_CASE_TYPE = 'ec042744-0941-59d9-96bc-1abac7f36d71'

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'

test.describe('The Jeugdwet case type is drawn teal', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(300_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: process.env.ADMIN_USER ?? 'admin',
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		structureBefore = await pinMenuStructure(api, token, 'simple')
		const install = await occRun(['dossiq:package:install', 'jeugdwet'])
		expect(install.code, `install jeugdwet: ${install.output}`).toBe(0)
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token, ['case'])
		await api.dispose()
	})

	// @e2e case-types::jeugdwet-type-pill-is-teal
	test('a Melding Jeugdwet case has a teal type pill', async ({ page }) => {
		test.setTimeout(180_000)
		const melding = await seedCase(api, token, {
			title: `${RUN_PREFIX} Melding jeugd pil`,
			caseType: JEUGDWET_CASE_TYPE,
			gdprClassification: ['health'],
		})
		await page.goto(`/apps/dossiq/cases/${objectId(melding)}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		// The case holds special categories, so a reader who is not its handler
		// is asked why they open it first; supervision leaves the handler alone.
		const purpose = page.getByRole('dialog').filter({
			hasText: /Why are you opening this case\?|Waarom open je deze zaak\?/,
		})
		await expect(purpose).toBeVisible({ timeout: 30_000 })
		await page
			.getByRole('radio', {
				name: /^(Supervision or a quality check|Toezicht of een kwaliteitscontrole)/,
			})
			.check({ force: true })
		await page.getByRole('button', { name: /^(Open|Openen)$/ }).click()

		const typePill = page.getByTestId('cn-detail-page-pill-type')
		await expect(typePill).toHaveText(/Melding Jeugdwet/, { timeout: 30_000 })
		// Teal is the library badge's own teal tone, not the neutral default.
		await expect(typePill).toHaveClass(/cn-status-badge--teal/)
		await expect(typePill).not.toHaveClass(/cn-status-badge--default/)
	})
})
