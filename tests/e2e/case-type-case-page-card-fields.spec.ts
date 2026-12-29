/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case type's Case page card lists the transition buttons beside the
 * tabs, the side cards, the header actions and the primary action, so an
 * administrator can see and edit every key the case page reads. Opened on the
 * Inschrijving eenmanszaak case type (package handelsregister-inschrijving),
 * which declares three transition buttons and names one as its primary action.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken, REGISTER } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

/** The package's Inschrijving eenmanszaak case type (fixed uuid in its case-type.json). */
const CASE_TYPE = 'e024955d-0123-58f9-a34b-c5cfca7bf2fe'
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

test.beforeAll(async ({ playwright, baseURL }) => {
	const installed = await occRun([
		'dossiq:package:install',
		'handelsregister-inschrijving',
	])
	expect(installed.code, installed.output).toBe(0)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await api.dispose()
})

// @e2e case-page::the-editor-offers-the-field
test('the Case page card lists the transition buttons beside the tabs, side cards, header and primary action', async ({
	page,
}) => {
	test.setTimeout(120_000)
	await page.goto(`/apps/${REGISTER}/settings/case-types/${CASE_TYPE}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 30_000 })

	// The Case page card is an overflow tab of the case type page.
	await page
		.locator('.cn-tabs-widget')
		.first()
		.getByRole('button', { name: /^(Actions|Acties)$/ })
		.click()
	await page.getByRole('menuitem', { name: /^(Case page|Zaakpagina)$/ }).click()

	// The four id lists are edited in place, each with its own Edit button.
	for (const label of [
		'Tabs on the case page',
		'Side cards',
		'Header actions',
		'Primary action',
	]) {
		await expect(
			page.getByRole('button', { name: `Edit ${label}` }),
			`the card offers ${label}`,
		).toBeVisible({ timeout: 15_000 })
	}
	// Beside them, the transition buttons the case type declares, one row
	// each with its id, target status, label and reason.
	// The card: the innermost element that holds both the header actions
	// and the transition buttons.
	const card = page
		.locator('div')
		.filter({ has: page.getByText('Header actions', { exact: true }) })
		.filter({ has: page.getByText('Transition buttons', { exact: true }) })
		.last()
	for (const label of [
		'Header actions',
		'Primary action',
		'Side cards',
		'Tabs on the case page',
		'Transition buttons',
	]) {
		await expect(card).toContainText(label)
	}
	for (const text of [
		'ask-supplement',
		'Aanvulling vragen',
		'refuse',
		'Weigeren (Hrb 5)',
		'Grond voor weigering',
		'Inschrijving bevestigen',
		'1e2ed2cd-a705-58ce-8679-ada3e97ca9e1',
	]) {
		await expect(card).toContainText(text)
	}
})
