/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CT-09: an administrator declares a case type's fields on its Fields tab.
 *
 * The Fields tab is the manifest's `case-type-fields-editor` object list over
 * the `propertyDefinition` schema (helpers/field-form.ts). This spec drives
 * it the way an administrator does:
 *
 * - CT-09a: "Kadastraal nummer" (text, max length 20, required from the status
 *   "In behandeling") and "Bouwkosten" (a number) are added through the Add
 *   field form. Each is stored as a propertyDefinition linked to the case type
 *   with what was entered, and the list shows each by name with its kind.
 * - CT-09b: the spec's "text, number, date, datetime" are, in OpenRegister's
 *   property vocabulary (read from the instance), the kinds string and number
 *   plus the string formats text, date and date-time. The Kind picker offers
 *   string and number; with string picked, the Format picker offers text,
 *   date and date-time.
 * - CT-09f: "Oppervlakte" is deleted with the row's Delete action; it leaves
 *   the list and the store, and the other fields stay.
 *
 * Hermetic: every object carries the run prefix and is removed afterwards.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	create,
	field,
	openAddField,
	openFieldsTab,
	pick,
} from './helpers/field-form.ts'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	trackCreatedObject,
} from './helpers/fixtures.ts'

const CASE_TYPE_TITLE = `${RUN_PREFIX} Omgevingsvergunning`

let api: APIRequestContext
let token = ''
let caseTypeId = ''
let inProgressId = ''

/**
 * The stored definition with this name on the run's case type.
 *
 * @param name The field name.
 * @return The stored definition, or undefined.
 */
async function stored(name: string): Promise<any> {
	return (
		await listObjects(api, 'propertyDefinition', { caseType: caseTypeId })
	).find((row: any) => row.name === name)
}

/**
 * The row of a field in the Fields list.
 *
 * @param list The Fields card.
 * @param name The field name.
 * @return The row.
 */
function rowOf(list: Locator, name: string): Locator {
	return list.getByRole('row').filter({ hasText: name })
}

/**
 * Add a field through the form and wait for its row.
 *
 * @param page The Playwright page.
 * @param name The field name.
 * @param fill What to do with the form before creating.
 * @return The Fields card.
 */
async function addField(
	page: Page,
	name: string,
	fill: (dialog: Locator) => Promise<void>,
): Promise<Locator> {
	const list = await openFieldsTab(page, CASE_TYPE_TITLE)
	const dialog = await openAddField(page, list)
	await field(dialog, 'name').locator('input').first().fill(name)
	await fill(dialog)
	await create(dialog)
	await page.keyboard.press('Escape')
	await expect(rowOf(list, name)).toBeVisible({ timeout: 30_000 })
	// Created through the UI, so the teardown only removes it when told.
	const row = await stored(name)
	if (row) {
		trackCreatedObject('propertyDefinition', objectId(row))
	}
	return list
}

test.describe("REQ-CT-09: a case type's fields are declared on its Fields tab", () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(300_000)

	test.beforeAll(async ({ playwright }) => {
		api = await playwright.request.newContext({
			baseURL: process.env.PLAYWRIGHT_BASE_URL,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from('admin:admin').toString('base64')}`,
				'OCS-APIRequest': 'true',
			},
		})
		token = await getRequestToken(api)
		const caseType = await createObject(api, token, 'caseType', {
			title: CASE_TYPE_TITLE,
			description: 'Property definitions run',
			isDraft: true,
		})
		caseTypeId = objectId(caseType)
		trackCreatedObject('caseType', caseTypeId)
		for (const [name, order] of [
			['Ontvangen', 1],
			['In behandeling', 2],
			['Afgehandeld', 3],
		] as const) {
			const status = await createObject(api, token, 'statusType', {
				name,
				order,
				caseType: caseTypeId,
				isFinal: order === 3,
			})
			trackCreatedObject('statusType', objectId(status))
			if (name === 'In behandeling') {
				inProgressId = objectId(status)
			}
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-09b-property-format-options
	test('the Kind picker offers string and number; a string offers the text, date and date-time formats', async ({
		page,
	}) => {
		const list = await openFieldsTab(page, CASE_TYPE_TITLE)
		const dialog = await openAddField(page, list)

		await field(dialog, 'propertyType').getByRole('combobox').click()
		const options = page.getByRole('option').filter({ visible: true })
		for (const kind of ['string', 'number']) {
			await expect(
				options.filter({
					hasText: new RegExp(`(?:^\\s*|·\\s*)${kind}\\s*$`),
				}),
				`the Kind picker should offer ${kind}`,
			).toHaveCount(1)
		}
		await page.keyboard.press('Escape')

		await pick(page, dialog, 'propertyType', /^string$/)
		await field(dialog, 'format').getByRole('combobox').click()
		for (const format of ['text', 'date', 'date-time']) {
			await expect(
				page.getByRole('option').filter({
					visible: true,
					hasText: new RegExp(`(?:^\\s*|·\\s*)${format}\\s*$`),
				}),
				`the text format picker should offer ${format}`,
			).toHaveCount(1)
		}
		await page.keyboard.press('Escape')
	})

	// @e2e case-types::ct-09a-add-property-definitions
	test('"Kadastraal nummer" and "Bouwkosten" are added and stored on the case type', async ({
		page,
	}) => {
		const kadaster = `${RUN_PREFIX} Kadastraal nummer`
		await addField(page, kadaster, async (dialog) => {
			await pick(page, dialog, 'propertyType', /^string$/)
			await field(dialog, 'maxLength').locator('input').first().fill('20')
			await pick(page, dialog, 'requiredAtStatus', /^In behandeling$/)
		})
		const kosten = `${RUN_PREFIX} Bouwkosten`
		const list = await addField(page, kosten, async (dialog) => {
			await pick(page, dialog, 'propertyType', /^number$/)
		})

		const a = await stored(kadaster)
		expect(a, 'Kadastraal nummer is stored').toBeTruthy()
		expect(a.caseType).toBe(caseTypeId)
		expect(a.propertyType).toBe('string')
		expect(Number(a.maxLength)).toBe(20)
		expect(String(a.requiredAtStatus)).toContain(inProgressId)
		const b = await stored(kosten)
		expect(b, 'Bouwkosten is stored').toBeTruthy()
		expect(b.caseType).toBe(caseTypeId)
		expect(b.propertyType).toBe('number')
		expect(b.requiredAtStatus ?? null).toBeFalsy()

		// The list names each field with its kind.
		await expect(rowOf(list, kadaster)).toContainText(/text|string|tekst/i)
		await expect(rowOf(list, kosten)).toContainText(/number|getal/i)
	})

	// @e2e case-types::ct-09f-delete-a-property-definition
	test('"Oppervlakte" is deleted from the list and the store, the others stay', async ({
		page,
	}) => {
		const opp = `${RUN_PREFIX} Oppervlakte`
		const list = await addField(page, opp, async (dialog) => {
			await pick(page, dialog, 'propertyType', /^number$/)
		})
		expect(await stored(opp)).toBeTruthy()

		const row = rowOf(list, opp)
		await row
			.getByRole('button', { name: /Actions|Acties/ })
			.first()
			.click()
		await page.getByRole('menuitem', { name: /^(Delete|Verwijderen)$/ }).click()
		const confirm = page
			.getByRole('dialog')
			.filter({ hasText: /delete|verwijder/i })
			.last()
		if (await confirm.isVisible({ timeout: 5_000 }).catch(() => false)) {
			await confirm
				.getByRole('button', {
					name: /^(Delete|Verwijderen|Confirm|Bevestigen)$/,
				})
				.last()
				.click()
		}

		await expect(rowOf(list, opp)).toHaveCount(0, { timeout: 30_000 })
		await expect
			.poll(async () => await stored(opp), { timeout: 30_000 })
			.toBeUndefined()
		await expect(rowOf(list, `${RUN_PREFIX} Kadastraal nummer`)).toBeVisible()
		expect(await stored(`${RUN_PREFIX} Bouwkosten`)).toBeTruthy()
	})
})
