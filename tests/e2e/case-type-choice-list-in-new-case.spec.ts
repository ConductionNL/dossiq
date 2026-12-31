/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CT-09c: the admin gives a case type a field with a choice list on its
 * Fields tab, and a case of that type offers exactly those choices for the
 * field and nothing else: the New case dialog asks the question as a pick
 * list over the four values, and a value outside the list cannot be entered.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	choiceListOn,
	create,
	field,
	fillChoices,
	openAddField,
	openFieldsTab,
} from './helpers/field-form.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedStateMachine,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CHOICES = ['Nieuwbouw', 'Verbouw', 'Uitbreiding', 'Renovatie']
const FIELD = `${RUN_PREFIX} Bouwtype`

let api: APIRequestContext
let token = ''
let caseTypeId = ''
let caseTypeTitle = ''

/**
 * Open the New case dialog and choose this run's case type.
 *
 * @param page The page under test.
 * @return The dialog.
 */
async function newCaseFor(page: Page): Promise<Locator> {
	await page.goto('/index.php/apps/dossiq/', PAGE_LOAD)
	await dismissSupportDialog(page)
	await page.getByTestId('cn-action-new-case').click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-testid-modal="cn-form-dialog"]') })
	await expect(dialog).toBeVisible({ timeout: 30_000 })

	const combo = dialog.getByRole('combobox', { name: /Case type/ })
	await combo.click()
	const option = page.getByRole('option').filter({ hasText: caseTypeTitle })
	if (!(await option.isVisible().catch(() => false))) {
		await combo.pressSequentially(RUN_PREFIX, { delay: 30 })
	}
	await expect(option).toBeVisible({ timeout: 20_000 })
	await option.click()
	return dialog
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(240_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const machine = await seedStateMachine(api, token)
	caseTypeId = machine.caseTypeId
	caseTypeTitle = machine.caseTypeTitle
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	for (const row of await listObjects(api, 'propertyDefinition', {
		caseType: caseTypeId,
	})) {
		trackCreatedObject('propertyDefinition', objectId(row))
	}
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe.serial('CT-09c: a field with a choice list', () => {
	test.setTimeout(240_000)

	// @e2e case-types::ct-09c-property-with-allowed-values-enum
	test('a case of the type offers only the four choices for Bouwtype', async ({
		page,
	}) => {
		// The admin declares the field with its choices on the Fields tab.
		const list = await openFieldsTab(page, caseTypeTitle)
		const form = await openAddField(page, list)
		await field(form, 'name').locator('input').first().fill(FIELD)
		await choiceListOn(form)
		// The form settles first (it asks for the choices) before they are
		// typed: a fill that lands during that re-render is dropped.
		await expect(
			form.getByRole('button', { name: /^(Create|Aanmaken)$/ }),
		).toBeDisabled()
		// The draft autosave can re-render the form under the first fill, so
		// the choices are typed again until they stay.
		await expect(async () => {
			await fillChoices(form, CHOICES)
			await expect(form.getByTestId('cn-form-lines-enumValues')).toHaveValue(
				CHOICES.join('\n'),
				{ timeout: 2_000 },
			)
		}).toPass({ timeout: 30_000 })
		await create(form)
		await page.keyboard.press('Escape')
		await expect(list.getByRole('row').filter({ hasText: FIELD })).toBeVisible({
			timeout: 30_000,
		})

		// A new case of this type asks Bouwtype as a pick list of exactly
		// those four values.
		const dialog = await newCaseFor(page)
		const question = dialog.locator('[data-cn-field]').filter({ hasText: FIELD })
		await expect(question).toBeVisible({ timeout: 20_000 })
		const picker = question.getByRole('combobox')
		await expect(picker).toBeVisible()
		await picker.click()

		const options = page.getByRole('option')
		await expect(options).toHaveCount(CHOICES.length, { timeout: 15_000 })
		const shown = (await options.allInnerTexts()).map((text) => text.trim())
		expect(shown.sort()).toEqual([...CHOICES].sort())

		// A value outside the list finds nothing to pick.
		await picker.pressSequentially('Sloop', { delay: 30 })
		await expect(
			page.getByRole('option').filter({ hasText: 'Sloop' }),
		).toHaveCount(0)
		await picker.press('Enter')
		await expect(question).not.toContainText('Sloop')

		// One of the four is accepted.
		await picker.fill('')
		await picker.pressSequentially('Verbouw', { delay: 30 })
		await page.getByRole('option').filter({ hasText: 'Verbouw' }).click()
		await expect(question.locator('.vs__selected')).toHaveText('Verbouw')
	})
})
