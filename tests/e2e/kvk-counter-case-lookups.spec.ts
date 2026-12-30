/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The KVK example set's counter case HR-2026-0412 (Fenna Roelofs, Bakkerij
 * De Gouden Korst) carries its visiting address, and the example set ships
 * the BAG address and the businesses registered there. Its overview reads
 * both lookup cards from those real objects: nothing is routed.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-the-sole-proprietorship-registration-checks-its-visiting-address
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken, REGISTER } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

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
 * The innermost element that holds a section's title and the given text.
 *
 * @param page  The page.
 * @param title The section's title.
 * @param text  A text inside the section.
 * @return The section.
 */
function section(page: Page, title: string, text: string): Locator {
	return page
		.locator('div')
		.filter({ has: page.getByText(title, { exact: true }) })
		.filter({ hasText: text })
		.last()
}

/**
 * Whether the example set installed, or installed everything apart from sub-admin grants it
 * skipped. dossiq itself makes the `controllers` group, so the KVK set may not name a sub-admin
 * of it: OpenRegister skips that one grant, installs the rest and names the grant under
 * "Not on the instance", which makes the run end incomplete (openregister#14125, decided
 * 8 Dec 2026). Any other problem line, or a refusal, still fails the setup.
 *
 * @param result The occ run.
 * @param result.code Its exit code.
 * @param result.output What it printed.
 * @return Whether the set is in place for this spec.
 */
function installedApartFromSkippedGrants(result: {
	code: number
	output: string
}): boolean {
	if (result.code === 0) {
		return true
	}
	// The suite's occ runs with colour on; the colour codes wrap each problem line.
	const colour = new RegExp(`${String.fromCharCode(27)}\\[[0-9;]*m`, 'g')
	const problems = result.output
		.split('\n')
		.map((line) => line.replace(colour, '').trim())
		.filter((line) =>
			/^(Refused|Not written|File refused|Not on the instance|Written but not kept):/.test(
				line,
			),
		)
	const skippedGrant =
		/^Not on the instance: sub-admin \S+ \/ \S+: not granted, the group exists and this set did not create it$/
	return problems.length > 0 && problems.every((line) => skippedGrant.test(line))
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(600_000)
	// The set finds its case types on what these packages ship.
	const packages = await occRun([
		'dossiq:package:install',
		'bezwaar-beroep',
		'handelsregister-inschrijving',
		'handelsregister-mutaties',
		'handelsregister-kwaliteit',
	])
	expect(packages.code, packages.output).toBe(0)
	const set = await occRun(['openregister:example-set:install', 'kvk'])
	expect(installedApartFromSkippedGrants(set), set.output).toBe(true)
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

// @e2e case-page::the-counter-case-shows-the-bakerys-address-and-its-neighbours
test("the counter case shows the bakery's address in the BAG and the three businesses at it", async ({
	page,
}) => {
	test.setTimeout(180_000)
	const found = await api.get(
		`/index.php/apps/openregister/api/objects/${REGISTER}/case?identifier=HR-2026-0412&_limit=2`,
	)
	expect(found.ok()).toBe(true)
	const rows = (await found.json()).results ?? []
	expect(rows, 'the example set installs HR-2026-0412').toHaveLength(1)

	await page.goto(`/apps/${REGISTER}/cases/${rows[0].id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(
		page.getByText('Address in the BAG', { exact: true }).first(),
	).toBeVisible({ timeout: 60_000 })

	const bag = section(
		page,
		'Address in the BAG',
		'Broodmarkt 12, 3811KX Amersfoort',
	)
	await expect(bag).toContainText('Broodmarkt 12, 3811KX Amersfoort', {
		timeout: 30_000,
	})
	await expect(bag).toContainText('Exists')
	await expect(bag).not.toContainText('Not found')

	const neighbours = section(
		page,
		'Other registrations at this address',
		'Eemlicht Fotografie',
	)
	for (const business of [
		'Banketbakkerij Van Leeuwen',
		'Administratiekantoor Eemkwartier',
		'Eemlicht Fotografie',
	]) {
		await expect(neighbours).toContainText(business, { timeout: 30_000 })
	}
	// Three businesses, and not the bakery itself.
	await expect(neighbours.getByText(/^KVK \d+, branch \d+$/)).toHaveCount(3)
	await expect(neighbours).not.toContainText('Bakkerij De Gouden Korst')
})
