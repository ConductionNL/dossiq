/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Klacht behandeling case type declares its Overview cards: its Hearing
 * (Hoorgesprek) card reads the hearing date from the case's properties, and
 * the case type's page leaves the priority and locations cards out. A case
 * of Inschrijving eenmanszaak on the same layout is the control: it draws
 * both.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

/** The package's Inschrijving eenmanszaak case type (fixed uuid in its case-type.json). */
const CONTROL_TYPE = 'e024955d-0123-58f9-a34b-c5cfca7bf2fe'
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

/**
 * The priority and locations cards, by their titles.
 *
 * @param page The page.
 * @return The two cards' title locators.
 */
function priorityAndLocations(page: Page): {
	priority: Locator
	locations: Locator
} {
	return {
		priority: page.getByText(
			'The priority follows from the matrix. Override it with a reason.',
		),
		locations: page.getByText('No locations linked to this case yet'),
	}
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

// @e2e case-page::a-complaint
test('a complaint shows its hearing date in the Hearing card, without the priority and locations cards', async ({
	page,
}) => {
	test.setTimeout(180_000)
	const types = await api.get(
		`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?identifier=klacht-behandeling&_limit=2`,
	)
	expect(types.ok()).toBe(true)
	const complaintType = String(((await types.json()).results ?? [])[0]?.id ?? '')
	expect(complaintType, 'the register ships Klacht behandeling').not.toBe('')

	const complaint = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Klacht over de balie`,
			caseType: complaintType,
			properties: [
				{ name: 'hoorgesprekWanneer', value: '2026-12-15' },
				{ name: 'hoorgesprekSoort', value: 'Telefonisch' },
			],
		}),
	)
	const control = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Inschrijving`,
			caseType: CONTROL_TYPE,
		}),
	)

	// The control draws the priority and locations cards on this layout.
	await page.goto(`/apps/${REGISTER}/cases/${control}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const before = priorityAndLocations(page)
	await expect(before.priority.first()).toBeVisible({ timeout: 60_000 })
	await expect(before.locations.first()).toBeVisible()

	await page.goto(`/apps/${REGISTER}/cases/${complaint}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const hearing = page
		.getByTestId('case-overview-section')
		.filter({ has: page.getByRole('heading', { name: 'Hearing' }) })
	await expect(hearing).toBeVisible({ timeout: 60_000 })
	await expect(hearing).toContainText('When')
	await expect(hearing).toContainText('Dec 15, 2026')
	await expect(hearing).toContainText('Telefonisch')

	const after = priorityAndLocations(page)
	for (let second = 0; second < 5; second++) {
		await expect(after.priority).toHaveCount(0)
		await expect(after.locations).toHaveCount(0)
		await page.waitForTimeout(1_000)
	}
})
