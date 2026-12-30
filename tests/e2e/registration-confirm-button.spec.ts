/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type's declared transition button, on the Inschrijving eenmanszaak
 * case type (package handelsregister-inschrijving): its primary action
 * "Inschrijving bevestigen" moves a case in Beoordeling to Ingeschreven. While
 * the move's guard blocks it (the KVK number, the registration date and the
 * identity check date are required), the button is greyed out with the
 * guard's sentence; once the case holds them, the button opens a dialog that
 * asks for the result, and confirming it moves the case.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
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
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

const APP_URL = `/apps/${REGISTER}/`
/** The package's Inschrijving eenmanszaak case type (fixed uuid in its case-type.json). */
const CASE_TYPE = 'e024955d-0123-58f9-a34b-c5cfca7bf2fe'
/** Its status Beoordeling, from which "Inschrijven" leaves for Ingeschreven. */
const BEOORDELING = 'cf759407-4805-540b-8e2d-87fe0ea832e7'
const INGESCHREVEN = '1e2ed2cd-a705-58ce-8679-ada3e97ca9e1'

const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`
const CASE_API = `/index.php/apps/openregister/api/objects/${REGISTER}/case`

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

test.describe("the registration case type's Inschrijving bevestigen button", () => {
	test.setTimeout(180_000)

	// @e2e case-page::confirming-a-registration
	test("is greyed out with the guard's sentence, then asks for the result and moves the case to Ingeschreven", async ({
		page,
	}) => {
		const caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Bakkerij in beoordeling`,
				caseType: CASE_TYPE,
				assignee: 'admin',
				status: BEOORDELING,
			}),
		)

		// The guard blocks the move while the case lacks the KVK number.
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const confirm = page.getByRole('button', { name: 'Inschrijving bevestigen' })
		await expect(confirm).toBeVisible({ timeout: 60_000 })
		await expect(confirm).toBeDisabled()
		await expect(confirm).toHaveAttribute(
			'title',
			'Required field missing: kvkNummer',
		)

		// The handler records what the guard asks for; the button opens.
		const filled = await api.patch(`${CASE_API}/${caseId}`, {
			headers: {
				requesttoken: token,
				'OCS-APIRequest': 'true',
				'Content-Type': 'application/json',
			},
			data: {
				properties: [
					{ name: 'kvkNummer', value: '90001234' },
					{ name: 'datumInschrijving', value: '2026-12-07' },
					{ name: 'datumIdentiteitscontrole', value: '2026-12-06' },
				],
			},
		})
		expect(
			filled.ok(),
			`PATCH case properties -> ${filled.status()}`,
		).toBeTruthy()
		await page.reload(PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(confirm).toBeEnabled({ timeout: 60_000 })
		await expect(confirm).not.toHaveAttribute('title', /missing/)

		// The dialog asks for the result, and refuses to confirm without one.
		// The header settles while the case's rows load; a click on the button
		// as it is redrawn is lost, so press it until the dialog is open.
		const dialog = page.getByRole('dialog', { name: 'Inschrijving bevestigen' })
		await expect(async () => {
			await confirm.click()
			await expect(dialog).toBeVisible({ timeout: 3_000 })
		}).toPass({ timeout: 30_000 })
		await expect(dialog).toContainText('Result')
		const submit = dialog.getByRole('button', {
			name: 'Inschrijving bevestigen',
		})
		await expect(submit).toBeDisabled()
		await dialog.locator('input[type=search]').click()
		await page.getByRole('option').filter({ hasText: 'Ingesc' }).click()
		await expect(submit).toBeEnabled()
		await submit.click()

		// The case moved: the stages read Ingeschreven as the current step.
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		await expect(
			page.getByText(/current step: Ingeschreven/).first(),
		).toBeAttached({ timeout: 30_000 })
		await expect(
			page.getByRole('button', { name: 'Inschrijving bevestigen' }),
		).toHaveCount(0)
		expect((await showObject(api, 'case', caseId)).status).toBe(INGESCHREVEN)
	})
})
