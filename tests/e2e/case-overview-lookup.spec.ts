/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An overview card that looks the case up in another register: the
 * Inschrijving eenmanszaak case type (package handelsregister-inschrijving)
 * declares an "Address in the BAG" section whose lookup matches
 * bag/nummeraanduiding on the case's visiting address postcode and house
 * number. The BAG is an outside register, so its answer is routed; the case,
 * its case type and its properties are real. The section shows the found
 * address with its Exists pill, the Not found pill and text when nothing
 * matches, and its unknown text without reading the BAG when the case lacks
 * a house number.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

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

const APP_URL = `/apps/${REGISTER}/`
/** The package's Inschrijving eenmanszaak case type (fixed uuid in its case-type.json). */
const CASE_TYPE = 'e024955d-0123-58f9-a34b-c5cfca7bf2fe'
const BAG = /\/apps\/openregister\/api\/(v1\/)?objects\/bag\/nummeraanduiding/
const KVK = /\/apps\/openregister\/api\/(v1\/)?objects\/kvk\/vestiging/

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
 * Seed a case of the package's case type with a visiting address.
 *
 * @param title      The case's title.
 * @param properties Its case-type properties, by name.
 * @return The case's id.
 */
async function caseWith(
	title: string,
	properties: Record<string, string>,
): Promise<string> {
	return objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} ${title}`,
			caseType: CASE_TYPE,
			properties: Object.entries(properties).map(([name, value]) => ({
				name,
				value,
			})),
		}),
	)
}

/**
 * Open a case's overview with the BAG answer routed, and return the
 * section's card and the BAG requests the page made.
 *
 * @param page    The page.
 * @param caseId  The case.
 * @param results What the BAG answers.
 * @return The card and the requests.
 */
async function bagSection(
	page: Page,
	caseId: string,
	results: Array<Record<string, unknown>>,
) {
	const asked: URL[] = []
	await page.route(BAG, (route) => {
		asked.push(new URL(route.request().url()))
		return route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({ results, total: results.length }),
		})
	})
	await page.route(KVK, (route) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: '{"results":[],"total":0}',
		}),
	)
	await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const title = page.getByText('Address in the BAG', { exact: true }).first()
	await expect(title).toBeVisible({ timeout: 60_000 })
	const card = page
		.locator('section, article, [class*="section"], [class*="card"]')
		.filter({ has: title })
		.first()
	return { card, asked }
}

test.beforeAll(async ({ playwright, baseURL }) => {
	const installed = await occRun([
		'dossiq:package:install',
		'handelsregister-inschrijving',
	])
	expect(installed.code, installed.output).toBe(0)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	// The overview sections are drawn on the simple layout's Overview tab.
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

test.describe('an overview card that looks the case up in the BAG', () => {
	test.setTimeout(180_000)

	// @e2e case-page::the-address-exists
	test('the address found shows with its Exists pill', async ({ page }) => {
		const caseId = await caseWith('Bakkerij met adres', {
			bezoekadresPostcode: '3811KX',
			bezoekadresHuisnummer: '12',
		})
		const { card, asked } = await bagSection(page, caseId, [
			{
				openbareRuimteNaam: 'Langestraat',
				huisnummer: 12,
				huisletter: '',
				postcode: '3811KX',
				woonplaatsNaam: 'Amersfoort',
			},
		])
		await expect(card).toContainText('Langestraat 12, 3811KX Amersfoort')
		await expect(card).toContainText('Exists')
		await expect(card).not.toContainText('Not found')
		expect(asked.length).toBeGreaterThan(0)
		expect(asked[0].searchParams.get('postcode')).toBe('3811KX')
		expect(asked[0].searchParams.get('huisnummer')).toBe('12')
	})

	// @e2e case-page::nothing-matches
	test('an address in no BAG object shows the Not found pill and text, and no rows', async ({
		page,
	}) => {
		const caseId = await caseWith('Bakkerij zonder BAG-adres', {
			bezoekadresPostcode: '9999ZZ',
			bezoekadresHuisnummer: '1',
		})
		const { card } = await bagSection(page, caseId, [])
		await expect(card).toContainText('Not found')
		await expect(card).toContainText(
			'This address is not in the BAG. Ask the entrepreneur to check the address.',
		)
		await expect(card).not.toContainText('Exists')
	})

	// @e2e case-page::the-case-lacks-the-data
	test('a case without a house number shows the unknown text and does not read the BAG', async ({
		page,
	}) => {
		const caseId = await caseWith('Bakkerij zonder huisnummer', {
			bezoekadresPostcode: '3811KX',
		})
		const { card, asked } = await bagSection(page, caseId, [
			{
				openbareRuimteNaam: 'Langestraat',
				huisnummer: 12,
				huisletter: '',
				postcode: '3811KX',
				woonplaatsNaam: 'Amersfoort',
			},
		])
		await expect(card).toContainText(
			'Fill in the postcode and house number of the visiting address to check it.',
		)
		await expect(card).not.toContainText('Langestraat')
		await expect(card).not.toContainText('Exists')
		expect(asked).toHaveLength(0)
	})
})
