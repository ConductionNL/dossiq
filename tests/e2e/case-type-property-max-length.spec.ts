/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CT-09e: a field the case type caps at 20 characters. The New case dialog
 * refuses a 25-character value for it and says the value exceeds the maximum
 * length of 20 characters; a 20-character value is accepted.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedStateMachine,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const FIELD = `${RUN_PREFIX} Kadastraal nummer`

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
	await createObject(api, token, 'propertyDefinition', {
		caseType: caseTypeId,
		name: FIELD,
		propertyType: 'string',
		maxLength: 20,
	})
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

test.describe.serial('CT-09e: a field with a maximum length', () => {
	test.setTimeout(240_000)

	// @e2e case-types::ct-09e-property-with-maxlength-validation
	test('a 25-character value for a field capped at 20 is refused and the dialog stays open', async ({
		page,
	}) => {
		const dialog = await newCaseFor(page)
		const question = dialog.locator('[data-cn-field]').filter({ hasText: FIELD })
		await expect(question).toBeVisible({ timeout: 20_000 })
		const input = question.locator('input, textarea').first()
		const refusal = question.getByText(
			/Maximum 20 characters|Maximaal 20 tekens/,
		)

		// Twenty characters is allowed: no refusal.
		await input.fill('x'.repeat(20))
		await input.blur()
		await expect(refusal).toHaveCount(0)

		// Twenty-five is not: the field says so, and Create case does not close the dialog.
		await input.fill('x'.repeat(25))
		await input.blur()
		await dialog
			.getByRole('button', { name: /^(Create case|Zaak aanmaken)$/ })
			.click()
		await expect(refusal.first()).toBeVisible({ timeout: 15_000 })
		await expect(dialog).toBeVisible()
		expect(
			await listObjects(api, 'case', { caseType: caseTypeId, _limit: 5 }),
		).toHaveLength(0)

		// Back inside the cap the refusal goes away.
		await input.fill('x'.repeat(20))
		await input.blur()
		await expect(refusal).toHaveCount(0)
	})
})
