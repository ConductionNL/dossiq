/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A required document type (case-types CT-10b): on the case type's Statuses
 * tab the admin adds a document type with "Required" switched on, the type is
 * stored with isRequired = true and the card lists it as required. A type added
 * with Required left off is stored with isRequired false and is not listed as
 * required, so the switch is what decides.
 *
 * Everything the admin does goes through the browser; the API only seeds the
 * case type and reads the store back. Hermetic: every object carries the run
 * prefix and is removed afterwards. The suite's baseline menu is the full
 * profile, so the spec pins `simple` (where the card lives) and puts it back.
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

test.describe('A required document type on the case type page', () => {
	test.setTimeout(300_000)

	// @e2e case-types::ct-10b-required-document-type
	test('a document type added with Required switched on is stored as required and listed as required', async ({
		page,
	}) => {
		const { caseTypeId } = await seedStateMachine(api, token)
		const card = await openCard(
			page,
			caseTypeId,
			/^(Document types|Documenttypen)$/,
		)

		const dialog = await openAdd(
			page,
			card,
			/^(Add document type|Documenttype toevoegen)$/,
		)
		await dialog
			.locator('[data-cn-field="name"] input')
			.first()
			.fill(`${RUN_PREFIX} Bouwtekening`)
		await dialog
			.locator('[data-cn-field="category"] input')
			.first()
			.fill('Tekening')
		await switchOn(dialog, 'isRequired')
		await create(dialog)

		const optional = await openAdd(
			page,
			card,
			/^(Add document type|Documenttype toevoegen)$/,
		)
		await optional
			.locator('[data-cn-field="name"] input')
			.first()
			.fill(`${RUN_PREFIX} Welstandsadvies`)
		await optional
			.locator('[data-cn-field="category"] input')
			.first()
			.fill('Advies')
		await create(optional)

		await expect(row(card, 'Bouwtekening')).toHaveCount(1, { timeout: 30_000 })
		await expect(row(card, 'Welstandsadvies')).toHaveCount(1, {
			timeout: 30_000,
		})

		// The card tells the two apart: the Required column shows a tick for the
		// switched-on type and none for the other.
		const tick = '.cn-cell-renderer--boolean .cn-cell-renderer__icon--success'
		await expect(row(card, 'Bouwtekening').locator(tick)).toHaveCount(1)
		await expect(row(card, 'Welstandsadvies').locator(tick)).toHaveCount(0)

		// Stored: isRequired true for the switched-on type, false for the other.
		const stored = await listObjects(api, 'documentType', {
			caseType: caseTypeId,
			_limit: 50,
		})
		for (const item of stored) {
			trackCreatedObject('documentType', objectId(item))
		}
		const byName = (n: string) =>
			stored.find((d: any) => d.name === `${RUN_PREFIX} ${n}`)
		expect(byName('Bouwtekening')?.isRequired).toBe(true)
		expect(byName('Welstandsadvies')?.isRequired).not.toBe(true)

		// And it survives a reload.
		const again = await openCard(
			page,
			caseTypeId,
			/^(Document types|Documenttypen)$/,
		)
		await expect(row(again, 'Bouwtekening').locator(tick)).toHaveCount(1)
	})
})
