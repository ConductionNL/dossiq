/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "The Overview's Regels card lists the case type's own rules":
 * the Overview tab of a case type with three rules reads each of them as
 * "Als … / dan …" with an Aan or Uit pill, without the Rules tab's row menus,
 * Add button or trial, and "Regel toevoegen" in its header opens the Rules
 * tab.
 *
 * 🔴 The rows are read on the live page from rules seeded on the case type,
 * not from a stub: a card that listed the schema's inventory, or the other
 * type's rules, or only the enabled ones, fails the row count, the sentence
 * or the Uit pill.
 *
 * The admin reads the page in Dutch for this file only (provisioning API,
 * put back after). Seeded names carry RUN_PREFIX.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	RUN_PREFIX,
	seedStateMachine,
	updateObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const ADMIN = process.env.ADMIN_USER ?? 'admin'
const TASK_CONSTRUCTEUR = 'Toets door constructeur'
const TASK_INTAKE = `${RUN_PREFIX} Intake nalopen`
const TASK_ARCHIEF = `${RUN_PREFIX} Archief bijwerken`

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

/**
 * The Overview's Regels card: the one visible card holding the rule rows
 * with no Add button of the tab's own.
 *
 * @param page The page.
 * @return The card.
 */
function rulesCard(page: Page): Locator {
	return page
		.locator('.cn-widget-wrapper')
		.filter({
			has: page.getByRole('heading', { name: /^Regels$/ }),
		})
		.filter({ visible: true })
}

test.describe("The Overview's Regels card lists the case type's own rules", () => {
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

		const m = await seedStateMachine(api, token)
		caseTypeId = m.caseTypeId
		await createObject(api, token, 'propertyDefinition', {
			name: 'bouwkosten',
			caseType: caseTypeId,
			propertyType: 'number',
		})
		await updateObject(api, token, 'caseType', caseTypeId, {
			title: `${RUN_PREFIX} Omgevingsvergunning regulier`,
			rules: [
				{
					id: 'constructeur',
					enabled: true,
					when: { event: 'saved' },
					conditions: [
						{
							kind: 'fieldCompare',
							field: 'bouwkosten',
							op: 'gt',
							value: 100000,
						},
					],
					actions: [{ action: 'addTask', title: TASK_CONSTRUCTEUR }],
				},
				{
					id: 'intake',
					enabled: true,
					when: { event: 'saved' },
					conditions: [{ kind: 'fieldPresent', field: 'description' }],
					actions: [{ action: 'addTask', title: TASK_INTAKE }],
				},
				{
					id: 'archief',
					enabled: false,
					when: { event: 'statusEntered', status: m.statusDone },
					conditions: [],
					actions: [{ action: 'addTask', title: TASK_ARCHIEF }],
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

	// @e2e case-types::omgevingsvergunning-regulier-with-three-rules
	test('Overview Regels reads each of the three rules as Als / dan with its pill, and Regel toevoegen opens the Rules tab', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const card = rulesCard(page)
		await expect(card).toBeVisible({ timeout: 60_000 })
		const rows = card.getByTestId('case-rule-row')
		await expect(rows).toHaveCount(3, { timeout: 60_000 })

		const constructeur = rows.filter({ hasText: TASK_CONSTRUCTEUR })
		await expect(constructeur).toHaveCount(1)
		await expect(constructeur).toContainText(
			/Als\s+Bouwkosten\s+groter is dan\s+€\s*100\.000/,
		)
		await expect(constructeur).toContainText(
			`dan taak ${TASK_CONSTRUCTEUR} toevoegen`,
		)
		await expect(constructeur.getByTestId('case-rule-pill')).toHaveText('Aan')

		await expect(
			rows.filter({ hasText: TASK_INTAKE }).getByTestId('case-rule-pill'),
		).toHaveText('Aan')
		// The switched-off rule is listed too, with Uit.
		await expect(
			rows.filter({ hasText: TASK_ARCHIEF }).getByTestId('case-rule-pill'),
		).toHaveText('Uit')

		// A summary: none of the tab's own Add button, inventory or trial.
		await expect(card.getByTestId('rules-add')).toHaveCount(0)
		await expect(card.getByTestId('rules-list')).toHaveCount(0)
		await expect(card.getByText('Nog geen regels voor zaken')).toHaveCount(0)

		// Regel toevoegen in the header opens the Rules tab.
		await card.getByRole('button', { name: /^\s*Regel toevoegen\s*$/ }).click()
		await expect(
			page
				.getByRole('tab', { name: /^Regels\b/, selected: true })
				.or(page.getByRole('tab', { name: /^Meer\b/, selected: true })),
		).toBeVisible({ timeout: 30_000 })
		const panel = page.getByRole('tabpanel', { name: /^Regels/ })
		await expect(
			panel.getByRole('heading', {
				name: 'Regels op de zaak',
				exact: true,
				level: 2,
			}),
		).toBeVisible({ timeout: 30_000 })
	})
})
