/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type that declares no `overviewSections` draws no section card on
 * its cases' Overview tab, while a case type that declares them (Inschrijving
 * eenmanszaak, package handelsregister-inschrijving) does: the same page and
 * layout, so the empty overview is the case type's doing, not a page that
 * failed to draw.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

/** The package's Inschrijving eenmanszaak case type (fixed uuid in its case-type.json). */
const SECTIONED_TYPE = 'e024955d-0123-58f9-a34b-c5cfca7bf2fe'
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
	await cleanupRunObjects(api, token)
	await api.dispose()
})

// @e2e case-page::a-case-type-without-sections
test('a case of a type without overviewSections draws no section card; a sectioned type does', async ({
	page,
}) => {
	test.setTimeout(180_000)
	const machine = await seedStateMachine(api, token)
	const plainCase = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Zonder secties`,
			caseType: machine.caseTypeId,
		}),
	)
	const sectionedCase = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Met secties`,
			caseType: SECTIONED_TYPE,
		}),
	)
	const cards = page.getByTestId('case-overview-section')

	// The control: the sectioned type's case draws its declared cards.
	await page.goto(`/apps/${REGISTER}/cases/${sectionedCase}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(cards.first()).toBeVisible({ timeout: 60_000 })
	await expect(cards.filter({ hasText: 'Address in the BAG' })).toHaveCount(1)

	// The type without sections: the Overview tab is drawn (its other cards
	// load), and no section card is.
	await page.goto(`/apps/${REGISTER}/cases/${plainCase}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(
		page.getByText('Case details', { exact: true }).first(),
	).toBeVisible({ timeout: 60_000 })
	await expect(
		page.getByRole('tab', { name: /^Overview/ }).first(),
	).toHaveAttribute('aria-selected', 'true')
	await expect(
		page.getByText(`${RUN_PREFIX} Zonder secties`).first(),
	).toBeVisible()
	// The sections load after the case type is read, so "none" must hold for
	// a while, not only at the first look.
	for (let second = 0; second < 5; second++) {
		await expect(cards).toHaveCount(0)
		await page.waitForTimeout(1_000)
	}
	await expect(page.getByTestId('case-overview-sections')).toHaveCount(0)
})
