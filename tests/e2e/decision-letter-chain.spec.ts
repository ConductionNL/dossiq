/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The decision letters of a case as a chain: the card "Decision letters on
 * this case" on the Decisions tab (board DqZaakBesluiten, "Beschikkingen van
 * deze zaak") lists a beschikking and its two corrections in issue order, the
 * first two replaced by the next one's number and the last in force, and
 * offers Start a correction on the one in force only.
 *
 * Rows are addressed by their run-prefixed number, never by position alone: a
 * shared instance collects other sessions' fixtures while this one runs.
 *
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

let api: APIRequestContext
let token: string
let caseId: string
let menuBefore = ''
const numbers = [`${RUN_PREFIX}-B1`, `${RUN_PREFIX}-B2`, `${RUN_PREFIX}-B3`]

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
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))

	// The chain card is drawn in the simple layout's Decisions tab.
	const current = await api.get(SETTINGS_API, { headers: { 'OCS-APIRequest': 'true' } })
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')

	caseId = objectId(await seedCase(api, token, { title: `${RUN_PREFIX} decision letter chain`, caseType: caseTypeId }))

	// A beschikking and two corrections, issued in this order; each earlier
	// one names its successor, as the successor route writes it.
	const ids: string[] = []
	const kinds = ['toekenning', 'amendment', 'amendment']
	for (const [index, reference] of numbers.entries()) {
		const made = await createObject(api, token, 'beschikking', {
			caseId,
			reference,
			decisionType: kinds[index],
			currentStatus: 'signed',
			supersedes: index > 0 ? ids[index - 1] : '',
			announcementDate: `2026-0${index + 7}-12`,
		})
		ids.push(objectId(made))
	}
	await updateObject(api, token, 'beschikking', ids[0], { supersededBy: ids[1] })
	await updateObject(api, token, 'beschikking', ids[1], { supersededBy: ids[2] })
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token, ['beschikking', 'case'])
	await api.dispose()
})

test.describe('the decision letters of a case', () => {
	test('the route answers the chain in issue order with what holds', async () => {
		const res = await api.get(`/index.php/apps/${REGISTER}/api/cases/${caseId}/decision-letters`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(res.status()).toBe(200)
		const { results } = await res.json()
		expect(results.map((row: any) => row.reference)).toEqual(numbers)
		expect(results.map((row: any) => row.state)).toEqual(['replaced', 'replaced', 'in-force'])
		expect(results.map((row: any) => row.replacedBy)).toEqual([numbers[1], numbers[2], ''])
	})

	test('a case with a beschikking and two corrections lists all three, in force or replaced', async ({ page }) => {
		const errors = trackDossiqErrors(page)
		await page.goto(`${APP_URL}cases/${caseId}#case-decisions-panel`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const card = page.locator('section, article, div').filter({ hasText: /Decision letters on this case|Beschikkingen van deze zaak/ }).last()
		await expect(card).toBeVisible()

		const rows = card.locator('li, [role="listitem"]').filter({ hasText: RUN_PREFIX })
		await expect(rows).toHaveCount(3)
		// Issue order, each with its number.
		for (const [index, reference] of numbers.entries()) {
			await expect(rows.nth(index)).toContainText(reference)
		}
		await expect(rows.nth(0)).toContainText(new RegExp(`(Replaced by|Vervangen door) ${numbers[1]}`))
		await expect(rows.nth(1)).toContainText(new RegExp(`(Replaced by|Vervangen door) ${numbers[2]}`))
		await expect(rows.nth(2)).toContainText(/In force now|Geldt nu/)

		// A correction starts from the one in force only.
		const correct = /Start a correction|Correctie starten/
		await expect(rows.nth(2).getByRole('button', { name: correct })).toBeVisible()
		await expect(rows.nth(0).getByRole('button', { name: correct })).toHaveCount(0)
		await expect(rows.nth(1).getByRole('button', { name: correct })).toHaveCount(0)

		expect(errors).toHaveLength(0)
	})
})
