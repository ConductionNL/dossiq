/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Adding document types and decision types from a case type's Statuses tab
 * (case-types CT-10a, CT-11a).
 *
 * Both cards are the default (simple) profile's object lists
 * (`case-type-document-types`, `case-type-decision-types` in
 * src/menu-layout.simple.json); the suite's baseline is the full profile
 * (ci-seed.sh sets `menu_structure=full`), so the spec pins `simple` and puts
 * the instance back afterwards.
 *
 * - CT-10a: five document types added through "Add document type" are each
 *   stored as a documentType object linked to the case type, and the card
 *   lists each with its category and whether it is required. The documentType
 *   schema has no direction or required-at-status field (lib/Settings/
 *   dossiq_register.json), so the card shows what the schema carries: name,
 *   category and Required.
 * - CT-11a: "Vergunningsbesluit" added through "Add decision type" with
 *   Publication required switched on is stored as a decisionType object
 *   linked to the case type, and the card lists it.
 *
 * Everything the admin does goes through the browser; the API only seeds the
 * case type and reads the store back. Hermetic: every object carries the run
 * prefix and is removed afterwards.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedStateMachine,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let menuBefore: 'full' | 'simple' = 'simple'

/**
 * Open a case type's Statuses tab and one of its cards.
 *
 * @param page       The page.
 * @param caseTypeId The case type.
 * @param title      The card title.
 * @return The card.
 */
async function openCard(
	page: Page,
	caseTypeId: string,
	title: RegExp,
): Promise<Locator> {
	await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByRole('tab').first()).toBeVisible({ timeout: 30_000 })
	// At a narrow width Statuses sits in the tab row's More menu.
	const tab = page.getByRole('tab', { name: /^(Statuses|Statussen)/ })
	if ((await tab.count()) > 0) {
		await tab.first().click()
	} else {
		await page
			.getByRole('tab', { name: /^\s*(More|Meer)\s*$/ })
			.first()
			.click()
		await page
			.getByRole('menuitem', { name: /^(Statuses|Statussen)/ })
			.first()
			.click()
	}
	const card = page
		.locator('.cn-widget-wrapper')
		.filter({
			has: page.locator('.cn-widget-wrapper__title', { hasText: title }),
		})
		.first()
	await expect(card).toBeVisible({ timeout: 30_000 })

	return card
}

/**
 * One row of a card, by the run-prefixed name.
 *
 * @param card The card.
 * @param name The name without the run prefix.
 * @return The row.
 */
function row(card: Locator, name: string): Locator {
	return card
		.getByTestId('cn-object-row')
		.filter({ hasText: `${RUN_PREFIX} ${name}` })
}

/**
 * Open a card's add dialog.
 *
 * @param page  The page.
 * @param card  The card.
 * @param label The add button's label.
 * @return The dialog.
 */
async function openAdd(page: Page, card: Locator, label: RegExp): Promise<Locator> {
	await card.getByRole('button', { name: label }).first().click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-cn-field="name"]') })
	await expect(dialog).toBeVisible({ timeout: 20_000 })

	return dialog
}

/**
 * Switch a switch field on.
 *
 * @param dialog The dialog.
 * @param field  The field name.
 */
async function switchOn(dialog: Locator, field: string): Promise<void> {
	const control = dialog.locator(`[data-cn-field="${field}"]`).first()
	const input = control.locator('input[type="checkbox"]').first()
	if (!(await input.isChecked())) {
		await control.locator('.checkbox-content').first().click()
	}
	await expect(input).toBeChecked()
}

/**
 * Press Create and wait for the dialog to close.
 *
 * @param dialog The dialog.
 */
async function create(dialog: Locator): Promise<void> {
	await dialog
		.getByRole('button', { name: /^\s*(Create|Aanmaken)\s*$/ })
		.last()
		.click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(180_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	menuBefore = await pinMenuStructure(api, token, 'simple')
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	await saveMenuStructure(api, token, menuBefore)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('Adding document and decision types on the case type page', () => {
	test.setTimeout(300_000)

	// @e2e case-types::ct-10a-add-document-types
	test('five document types added from the card are stored on the case type and listed with category and Required', async ({
		page,
	}) => {
		const { caseTypeId } = await seedStateMachine(api, token)
		const card = await openCard(
			page,
			caseTypeId,
			/^(Document types|Documenttypen)$/,
		)

		const types: Array<[string, string, boolean]> = [
			['Bouwtekening', 'Tekening', true],
			['Constructieberekening', 'Tekening', true],
			['Situatietekening', 'Tekening', true],
			['Welstandsadvies', 'Advies', false],
			['Vergunningsbesluit', 'Besluit', true],
		]
		for (const [name, category, required] of types) {
			const dialog = await openAdd(
				page,
				card,
				/^(Add document type|Documenttype toevoegen)$/,
			)
			await dialog
				.locator('[data-cn-field="name"] input')
				.first()
				.fill(`${RUN_PREFIX} ${name}`)
			await dialog
				.locator('[data-cn-field="category"] input')
				.first()
				.fill(category)
			if (required) {
				await switchOn(dialog, 'isRequired')
			}
			await create(dialog)
			await expect(row(card, name)).toHaveCount(1, { timeout: 30_000 })
			await expect(row(card, name)).toContainText(category)
		}

		// Each is a documentType object linked to this case type.
		const stored = await listObjects(api, 'documentType', {
			caseType: caseTypeId,
			_limit: 50,
		})
		for (const item of stored) {
			trackCreatedObject('documentType', objectId(item))
		}
		expect(
			stored
				.map((d: any) => [
					String(d.name).replace(`${RUN_PREFIX} `, ''),
					d.category,
					d.isRequired === true,
				])
				.sort((a: any[], b: any[]) =>
					String(a[0]).localeCompare(String(b[0])),
				),
		).toEqual([...types].sort((a, b) => a[0].localeCompare(b[0])))
		for (const item of stored) {
			expect(item.caseType).toBe(caseTypeId)
		}

		// After a reload the card still lists all five, in name order.
		const again = await openCard(
			page,
			caseTypeId,
			/^(Document types|Documenttypen)$/,
		)
		for (const [name] of types) {
			await expect(row(again, name)).toHaveCount(1, { timeout: 30_000 })
		}
		const names = (await again.getByTestId('cn-object-row').allInnerTexts())
			.map((text) =>
				types
					.map(([n]) => n)
					.find((n) => text.includes(`${RUN_PREFIX} ${n}`)),
			)
			.filter((n): n is string => n !== undefined)
		expect(names).toEqual(
			types.map(([n]) => n).sort((a, b) => a.localeCompare(b)),
		)
	})

	// @e2e case-types::ct-11a-add-decision-types
	test('"Vergunningsbesluit" added from the Decision types card is stored on the case type with publication required', async ({
		page,
	}) => {
		const { caseTypeId } = await seedStateMachine(api, token)
		const card = await openCard(
			page,
			caseTypeId,
			/^(Decision types|Besluittypen)$/,
		)

		const dialog = await openAdd(
			page,
			card,
			/^(Add decision type|Besluittype toevoegen)$/,
		)
		await dialog
			.locator('[data-cn-field="name"] input')
			.first()
			.fill(`${RUN_PREFIX} Vergunningsbesluit`)
		await dialog
			.locator('[data-cn-field="description"] textarea')
			.first()
			.fill(
				'Besluit op de aanvraag omgevingsvergunning; bezwaartermijn zes weken.',
			)
		await switchOn(dialog, 'publicationRequired')
		await create(dialog)
		await expect(row(card, 'Vergunningsbesluit')).toHaveCount(1, {
			timeout: 30_000,
		})

		const stored = await listObjects(api, 'decisionType', {
			caseType: caseTypeId,
			_limit: 50,
		})
		for (const item of stored) {
			trackCreatedObject('decisionType', objectId(item))
		}
		expect(stored).toHaveLength(1)
		expect(stored[0].name).toBe(`${RUN_PREFIX} Vergunningsbesluit`)
		expect(stored[0].caseType).toBe(caseTypeId)
		expect(stored[0].publicationRequired).toBe(true)

		// A second case type does not see it: the link is to this case type only.
		const other = await seedStateMachine(api, token)
		const otherCard = await openCard(
			page,
			other.caseTypeId,
			/^(Decision types|Besluittypen)$/,
		)
		await expect(
			otherCard.getByText(/no decision types yet|nog geen besluittypen/i),
		).toBeVisible({ timeout: 30_000 })
		await expect(row(otherCard, 'Vergunningsbesluit')).toHaveCount(0)
	})
})
