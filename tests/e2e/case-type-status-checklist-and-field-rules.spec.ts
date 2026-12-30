/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "edit a status's checklist": the Statuses tab of a case type
 * offers, inside a status's Edit form, both the status's checklist and its
 * field rules, and what the administrator adds there is what the status
 * stores.
 *
 * The list is the manifest's `case-type-statuses-editor` object list; the
 * checklist and the field rules are `sub-objects` widgets inside its form,
 * each item added in its own small form. The field rule's Field picker offers
 * the case type's own fields (`propertyDefinition` filtered on the case type),
 * so the run seeds one field and picks it by name.
 *
 * Controls are found by `data-cn-field`, by text this spec seeded (every name
 * carries RUN_PREFIX), or by an accessible name matched in English and Dutch.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { openCaseTypeTab } from './helpers/nav.ts'

const TITLE = `${RUN_PREFIX} Statuschecklist`
const FIELD_NAME = `${RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]/g, '')}bouwkosten`
const ITEM_TITLE = 'Toets door constructeur'

let api: APIRequestContext
let token = ''
const ids = { caseType: '', intake: '', progress: '', closed: '' }

/**
 * One field of a form dialog, by its schema key.
 *
 * @param dialog The form dialog.
 * @param key    The property key.
 * @return The field.
 */
function field(dialog: Locator, key: string): Locator {
	return dialog.locator(`[data-cn-field="${key}"]`)
}

/**
 * Open the Statuses tab and the Edit form of one status.
 *
 * @param page The Playwright page.
 * @param name The status name, without the run prefix.
 * @return The open status form.
 */
async function editStatus(page: Page, name: string): Promise<Locator> {
	await openCaseTypeTab(page, TITLE, /^(Statuses|Statussen)/)
	const list = page.locator('.cn-widget-wrapper').filter({
		has: page.getByRole('button', { name: /^(Add status|Status toevoegen)$/ }),
	})
	await expect(list.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})
	const row = list
		.getByTestId('cn-object-row')
		.filter({ hasText: `${RUN_PREFIX} ${name}` })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await row.getByRole('button', { name: /^(Actions|Acties)$/ }).click()
	await page.getByRole('menuitem', { name: /^(Edit|Bewerken)$/ }).click()

	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-cn-field="publicLabel"]') })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await expect(field(dialog, 'name').getByRole('textbox')).toHaveValue(
		`${RUN_PREFIX} ${name}`,
	)
	return dialog
}

/**
 * The small item form that opens over the status form, found by its own keys.
 *
 * @param page The Playwright page.
 * @param keys Field keys only that item form carries.
 * @return The item dialog.
 */
function itemForm(page: Page, keys: string[]): Locator {
	let dialog = page.getByRole('dialog')
	for (const key of keys) {
		dialog = dialog.filter({ has: page.locator(`[data-cn-field="${key}"]`) })
	}
	// The status form also carries publicLabel; the item form never does.
	return dialog.filter({ hasNot: page.locator('[data-cn-field="publicLabel"]') })
}

/**
 * Pick one option in an NcSelect field.
 *
 * @param page   The Playwright page.
 * @param holder The field.
 * @param option The option's text.
 */
async function choose(page: Page, holder: Locator, option: RegExp): Promise<void> {
	const box = holder.getByRole('combobox')
	await box.click()
	// Inside the item form, stacked over the status form, a click can leave
	// the listbox shut; the keyboard opens it the way a reader would.
	if ((await box.getAttribute('aria-expanded')) !== 'true') {
		await box.press('ArrowDown')
	}
	const offered = page.getByRole('option').filter({ hasText: option }).first()
	await expect(offered, `the picker offers ${option}`).toBeVisible({
		timeout: 15_000,
	})
	await offered.click()
}

test.describe("A status's checklist and field rules are edited on the Statuses tab", () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		ids.caseType = objectId(
			await createObject(api, token, 'caseType', {
				title: TITLE,
				identifier: `${RUN_PREFIX.toLowerCase()}-status-checklist`,
				description:
					'Throwaway caseType for case-type-status-checklist-and-field-rules.',
				isDraft: false,
			}),
		)
		const status = async (
			name: string,
			order: number,
			isFinal = false,
		): Promise<string> =>
			objectId(
				await createObject(api, token, 'statusType', {
					name: `${RUN_PREFIX} ${name}`,
					caseType: ids.caseType,
					order,
					isFinal,
				}),
			)
		ids.intake = await status('Ontvangen', 1)
		ids.progress = await status('In behandeling', 2)
		ids.closed = await status('Afgehandeld', 3, true)
		await updateObject(api, token, 'caseType', ids.caseType, {
			initialStatus: ids.intake,
		})
		await createObject(api, token, 'propertyDefinition', {
			name: FIELD_NAME,
			caseType: ids.caseType,
			propertyType: 'number',
		})
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::edit-a-statuss-checklist
	test('the Edit form offers the checklist and the field rules, and stores what is added', async ({
		page,
	}) => {
		const before = await showObject(api, 'statusType', ids.progress)
		expect(
			before.checklist ?? [],
			'no seeded checklist: a form that saves nothing must not pass',
		).toEqual([])
		expect(before.fieldRules ?? [], 'no seeded field rules').toEqual([])

		const dialog = await editStatus(page, 'In behandeling')

		// THEN the editor offers the status's checklist and its field rules,
		// each as its own list with its own Add button, both still empty.
		const checklist = field(dialog, 'checklist')
		const rules = field(dialog, 'fieldRules')
		const addItem = checklist.getByRole('button', {
			name: /^(Add a checklist item|Checklistpunt toevoegen)$/,
		})
		const addRule = rules.getByRole('button', {
			name: /^(Add a field rule|Veldregel toevoegen)$/,
		})
		await expect(addItem).toBeVisible()
		await expect(addRule).toBeVisible()
		await expect(checklist.getByTestId('cn-object-row')).toHaveCount(0)
		await expect(rules.getByTestId('cn-object-row')).toHaveCount(0)

		// A checklist item, in its own small form.
		await addItem.click()
		const item = itemForm(page, ['title', 'required'])
		await expect(item).toBeVisible({ timeout: 15_000 })
		await field(item, 'title').getByRole('textbox').fill(ITEM_TITLE)
		await item.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
		await expect(item).toBeHidden({ timeout: 15_000 })
		await expect(checklist.getByTestId('cn-object-row')).toHaveCount(1)
		await expect(checklist.getByTestId('cn-object-row')).toContainText(
			ITEM_TITLE,
		)

		// A field rule: this case type's own field, locked in this status.
		await addRule.click()
		const rule = itemForm(page, ['rule', 'field'])
		await expect(rule).toBeVisible({ timeout: 15_000 })
		// NcModal arms its focus trap after the open transition and then takes
		// focus into the dialog; a click before that loses its focus to it.
		await expect
			.poll(() => rule.evaluate((el) => el.contains(document.activeElement)), {
				timeout: 15_000,
				message: 'the field rule form takes focus once it has opened',
			})
			.toBe(true)
		await choose(
			page,
			field(rule, 'rule'),
			/(Cannot be changed|Kan niet worden gewijzigd)/,
		)
		// The picker offers the case type's own fields: the seeded one is there.
		await choose(page, field(rule, 'field'), new RegExp(FIELD_NAME))
		await rule.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
		await expect(rule).toBeHidden({ timeout: 15_000 })
		await expect(rules.getByTestId('cn-object-row')).toHaveCount(1)
		await expect(rules.getByTestId('cn-object-row')).toContainText(FIELD_NAME)

		await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		// What the page wrote on the status: one item and one rule, nothing else.
		await expect
			.poll(
				async () =>
					(await showObject(api, 'statusType', ids.progress)).fieldRules
					?? [],
				{
					timeout: 15_000,
				},
			)
			.toHaveLength(1)
		const stored = await showObject(api, 'statusType', ids.progress)
		expect(stored.checklist).toEqual([{ title: ITEM_TITLE, required: false }])
		expect(stored.fieldRules).toHaveLength(1)
		expect(stored.fieldRules[0]).toMatchObject({
			rule: 'readOnly',
			field: FIELD_NAME,
		})
		// The other statuses are untouched.
		expect(
			(await showObject(api, 'statusType', ids.intake)).fieldRules ?? [],
		).toEqual([])

		// Opened again, the form reads both lists back from the stored status.
		await page.reload()
		const again = await editStatus(page, 'In behandeling')
		await expect(
			field(again, 'checklist').getByTestId('cn-object-row'),
		).toContainText(ITEM_TITLE)
		await expect(
			field(again, 'fieldRules').getByTestId('cn-object-row'),
		).toContainText(FIELD_NAME)
	})
})
