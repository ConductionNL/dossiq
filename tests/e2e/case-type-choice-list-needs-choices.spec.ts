/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A field with "Choice list" on cannot be saved without choices or a concept
 * scheme (case-types "A case type's statuses and fields are edited on its
 * page", scenario "A choice list needs choices or a scheme").
 *
 * On the Fields tab's Add field form: with a name and nothing else Create is
 * on; "Choice list" on with no choices and no scheme turns Create off, marks
 * Choices required and the footer asks for them ("Fill in: Choices"); a
 * concept scheme answers the same need, so the footer stops asking and Create
 * comes back; with the scheme cleared again it asks again. Cancel leaves the
 * type without the field.
 *
 * The case type is a run fixture and removed afterwards.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	choiceListOn,
	field,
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

const FIELD = `${RUN_PREFIX} Bouwtype`

let api: APIRequestContext
let token = ''
let caseTypeId = ''
let caseTypeTitle = ''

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

// @e2e case-types::a-choice-list
test('Choice list on without choices or a scheme: the form asks for the choices and will not create', async ({
	page,
}) => {
	test.setTimeout(180_000)
	const list = await openFieldsTab(page, caseTypeTitle)
	const form = await openAddField(page, list)
	const createButton = form.getByRole('button', { name: /^(Create|Aanmaken)$/ })
	const asks = form.getByText(/^(Fill in|Vul in): .*\b(Choices|Keuzes)\b/)

	await field(form, 'name').locator('input').first().fill(FIELD)
	await expect(createButton).toBeEnabled({ timeout: 10_000 })
	await expect(asks).toHaveCount(0)

	await choiceListOn(form)
	const choices = form.getByTestId('cn-form-lines-enumValues')
	await expect(choices).toBeVisible()
	await expect(choices).toHaveValue('')
	await expect(choices).toHaveAttribute('aria-required', 'true')
	await expect(asks).toBeVisible()
	await expect(createButton).toBeDisabled()

	// A concept scheme is the other answer: the form stops asking for choices.
	const scheme = field(form, 'conceptScheme').locator('input').first()
	await scheme.fill('zuiddrecht-bouwtypen')
	await expect(asks).toHaveCount(0)
	await expect(createButton).toBeEnabled()

	// Without it the choices are asked for again.
	await scheme.fill('')
	await expect(asks).toBeVisible()
	await expect(createButton).toBeDisabled()

	await form.getByRole('button', { name: /^(Cancel|Annuleren)$/ }).click()
	await expect
		.poll(
			async () =>
				(
					await listObjects(api, 'propertyDefinition', {
						caseType: caseTypeId,
					})
				).filter((row) => row.name === FIELD).length,
			{ message: 'no field was saved' },
		)
		.toBe(0)
})
