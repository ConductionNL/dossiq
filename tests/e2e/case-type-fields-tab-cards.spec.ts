/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "Opening the Fields tab": on a case type page the Fields tab shows
 * the Fields card and the "who sees and fills what" card, with the choice list
 * and the parent type beside them (src/menu-layout.simple.json CaseTypeDetail:
 * the tab's `case-type-fields-editor` and `case-type-field-rules`, the side
 * column's `side-case-type-choice-list` and `side-case-type-parent`, both
 * declared for the fields tab only).
 *
 * The run seeds a parent case type and a child that inherits from it, with one
 * choice-list field of its own, so the side cards have something to show: the
 * pick list reads the field's options and the parent card names the parent.
 * The simple profile is pinned for the run and put back after. Labels are
 * matched in English and Dutch; seeded names carry RUN_PREFIX.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openFieldsTab } from './helpers/field-form.ts'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'

const PARENT = `${RUN_PREFIX} Omgevingsvergunning`
const CHILD = `${RUN_PREFIX} Omgevingsvergunning regulier`
const CHOICE_FIELD = 'soortBouwwerk'

let api: APIRequestContext
let token = ''
let profileBefore: 'full' | 'simple' = 'full'

/**
 * A card on the page, by its title.
 *
 * @param page  The Playwright page.
 * @param title The card's title.
 * @return The card.
 */
function card(page: Page, title: RegExp): Locator {
	return page
		.locator('.cn-widget-wrapper')
		.filter({ has: page.getByRole('heading', { name: title }) })
}

test.describe('The Fields tab shows the fields, their rights, the pick list and the parent', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		profileBefore = await pinMenuStructure(api, token, 'simple')

		const parent = objectId(
			await createObject(api, token, 'caseType', {
				title: PARENT,
				identifier: `${RUN_PREFIX.toLowerCase()}-fields-tab-parent`,
				description:
					'Throwaway parent caseType for case-type-fields-tab-cards.',
				isDraft: false,
			}),
		)
		await createObject(api, token, 'propertyDefinition', {
			name: 'locatie',
			caseType: parent,
			propertyType: 'string',
		})
		const child = objectId(
			await createObject(api, token, 'caseType', {
				title: CHILD,
				identifier: `${RUN_PREFIX.toLowerCase()}-fields-tab-child`,
				description: 'Throwaway caseType for case-type-fields-tab-cards.',
				isDraft: false,
				parentCaseType: parent,
			}),
		)
		await createObject(api, token, 'propertyDefinition', {
			name: CHOICE_FIELD,
			caseType: child,
			propertyType: 'enum',
			enumValues: ['Woning', 'Bedrijfspand'],
		})
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::opening-the-fields-tab
	test('the Fields tab draws Fields and who sees what, with the pick list and the parent type beside them', async ({
		page,
	}) => {
		const fields = await openFieldsTab(page, CHILD)
		await expect(
			fields.getByText(CHOICE_FIELD, { exact: false }).first(),
		).toBeVisible({ timeout: 30_000 })

		await expect(
			card(
				page,
				/^(Who sees and fills what, per role and status|Wie wat ziet en invult, per rol en status)$/,
			),
		).toBeVisible({ timeout: 30_000 })

		// Beside them: the pick list of the choice-list field, with its options.
		const pickList = card(page, /^(Pick list|Keuzelijst)\b/)
		await expect(pickList).toBeVisible({ timeout: 30_000 })
		await expect(pickList).toContainText('Woning')
		await expect(pickList).toContainText('Bedrijfspand')

		// And the parent type, named.
		const parentCard = card(page, /^(Parent type|Bovenliggend type|Oudertype)$/)
		await expect(parentCard).toBeVisible()
		await expect(
			parentCard
				.locator('.cn-facts-widget__row')
				.filter({
					has: page.locator('.cn-facts-widget__label', {
						hasText: /^(Inherits from|Erft van)$/,
					}),
				})
				.locator('.cn-facts-widget__value'),
		).toHaveText(PARENT, { timeout: 30_000 })

		// The Overview's side cards do not follow onto this tab.
		await expect(card(page, /^(Check|Controle)$/)).toHaveCount(0)
	})
})

test.describe('The parent type card counts inherited and overridden fields', () => {
	test.setTimeout(240_000)
	const PARENT_14 = `${RUN_PREFIX} Omgevingsvergunning (14)`
	const CHILD_14 = `${RUN_PREFIX} Omgevingsvergunning regulier (14)`
	const PARENT_FIELDS = [
		'locatie',
		'bouwkosten',
		'perceel',
		'gemeente',
		'aanvrager',
		'gebruiksfunctie',
	]
	const OWN_FIELDS = [
		'welstandsgebied',
		'soortBouwwerk',
		'bouwlagen',
		'nokhoogte',
		'oppervlakte',
		'monument',
		'sloop',
		'kap',
	]

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		profileBefore = await pinMenuStructure(api, token, 'simple')

		const parent = objectId(
			await createObject(api, token, 'caseType', {
				title: PARENT_14,
				identifier: `${RUN_PREFIX.toLowerCase()}-fields-count-parent`,
				description:
					'Throwaway parent caseType for the inherited field counts.',
				isDraft: false,
			}),
		)
		for (const name of PARENT_FIELDS) {
			await createObject(api, token, 'propertyDefinition', {
				name,
				caseType: parent,
				propertyType: 'string',
			})
		}
		const child = objectId(
			await createObject(api, token, 'caseType', {
				title: CHILD_14,
				identifier: `${RUN_PREFIX.toLowerCase()}-fields-count-child`,
				description: 'Throwaway caseType for the inherited field counts.',
				isDraft: false,
				parentCaseType: parent,
			}),
		)
		for (const name of OWN_FIELDS) {
			await createObject(api, token, 'propertyDefinition', {
				name,
				caseType: child,
				propertyType: 'string',
			})
		}
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::fields-tab-counts-inherited-and-overridden-fields
	test('a child with 14 fields of which 6 come from its parent reads Inherits from, 6 of 14, and none overridden', async ({
		page,
	}) => {
		await openFieldsTab(page, CHILD_14)
		const parentCard = card(page, /^(Parent type|Bovenliggend type|Oudertype)$/)
		await expect(parentCard).toBeVisible({ timeout: 30_000 })
		const value = (label: RegExp): Locator =>
			parentCard
				.locator('.cn-facts-widget__row')
				.filter({
					has: page.locator('.cn-facts-widget__label', { hasText: label }),
				})
				.locator('.cn-facts-widget__value')
		await expect(value(/^(Inherits from|Erft van)$/)).toHaveText(PARENT_14, {
			timeout: 30_000,
		})
		await expect(value(/^(Inherited fields|Geërfde velden)$/)).toHaveText(
			/^6 (of|van) 14$/,
			{ timeout: 30_000 },
		)
		// No own field shares a parent's name: nothing is overridden.
		await expect(value(/^(Overridden|Overschreven)$/)).toHaveText(
			/^(0|None|Geen)$/,
		)
	})
})
