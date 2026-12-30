/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two edits of a case type's own fields on its Fields tab (case-types).
 *
 * - "delete a field" (REQ-CT-PARTS-1): Delete on a field's row removes the
 *   field through the object API and offers Undo; Undo brings it back.
 * - "a choice list needs choices or a scheme": a field with Choice list on,
 *   no choices and no concept scheme is not saved; the form asks for the
 *   choices.
 *
 * Hermetic: the case type and its fields carry the run prefix and are removed
 * afterwards.
 */

import type { APIRequestContext, Locator } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	choiceListOn,
	field,
	openAddField,
	openFieldsTab,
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

const CASE_TYPE_TITLE = `${RUN_PREFIX} Kapvergunning`

let api: APIRequestContext
let token = ''
let caseTypeId = ''

/**
 * The stored field of this case type with this name, if any.
 *
 * @param name The field name.
 * @return The row or undefined.
 */
async function stored(name: string): Promise<any> {
	return (
		await listObjects(api, 'propertyDefinition', { caseType: caseTypeId })
	).find((row: any) => row.name === name)
}

/**
 * A row of the Fields list.
 *
 * @param list The list.
 * @param name The field name.
 * @return The row.
 */
function rowOf(list: Locator, name: string): Locator {
	return list.getByRole('row').filter({ hasText: name })
}

test.describe("A case type's fields on its Fields tab", () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(240_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		caseTypeId = objectId(
			await createObject(api, token, 'caseType', {
				title: CASE_TYPE_TITLE,
				description: 'Fields delete and choice list run',
				isDraft: true,
			}),
		)
		trackCreatedObject('caseType', caseTypeId)
		for (const [name, order] of [
			['Ontvangen', 1],
			['Afgehandeld', 2],
		] as const) {
			trackCreatedObject(
				'statusType',
				objectId(
					await createObject(api, token, 'statusType', {
						name,
						order,
						caseType: caseTypeId,
						isFinal: order === 2,
					}),
				),
			)
		}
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

	// @e2e case-types::delete-a-field
	// @e2e property-definition-management::delete-a-property-definition
	test("Delete on a field's row removes it through the object API and offers Undo, which brings it back", async ({
		page,
	}) => {
		const name = `${RUN_PREFIX} Stamdiameter`
		const keep = `${RUN_PREFIX} Boomsoort`
		for (const n of [name, keep]) {
			await createObject(api, token, 'propertyDefinition', {
				name: n,
				caseType: caseTypeId,
				propertyType: 'string',
			})
		}
		const deletes: string[] = []
		page.on('request', (req) => {
			if (
				req.method() === 'DELETE'
				&& /\/apps\/openregister\/api\/(v1\/)?objects\/[^/]+\/propertyDefinition\//.test(
					req.url(),
				)
			) {
				deletes.push(req.url())
			}
		})

		const list = await openFieldsTab(page, CASE_TYPE_TITLE)
		await expect(rowOf(list, name)).toHaveCount(1, { timeout: 30_000 })
		const id = objectId(await stored(name))

		await rowOf(list, name)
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

		// Gone from the list and the store, through the object API.
		await expect(rowOf(list, name)).toHaveCount(0, { timeout: 30_000 })
		await expect
			.poll(async () => await stored(name), { timeout: 30_000 })
			.toBeUndefined()
		expect(
			deletes.some((url) => url.includes(id)),
			`a DELETE of ${id} on the object API`,
		).toBe(true)
		await expect(rowOf(list, keep)).toHaveCount(1)

		// The toast offers Undo, and Undo brings the field back.
		const undo = page
			.getByRole('button', { name: /^(Undo|Ongedaan maken)$/ })
			.first()
		await expect(undo).toBeVisible({ timeout: 15_000 })
		await undo.click()
		await expect
			.poll(async () => (await stored(name))?.name, { timeout: 30_000 })
			.toBe(name)
		await expect(rowOf(list, name)).toHaveCount(1, { timeout: 30_000 })
	})

	// @e2e case-types::a-choice-list-needs-choices-or-a-scheme
	test('a field with Choice list on and no choices or scheme is not saved: the form asks for the choices', async ({
		page,
	}) => {
		const name = `${RUN_PREFIX} Kaptype`
		const list = await openFieldsTab(page, CASE_TYPE_TITLE)
		const dialog = await openAddField(page, list)
		await field(dialog, 'name').locator('input').first().fill(name)
		await choiceListOn(dialog)

		// Create stays off, and the form names the missing field: the footer
		// link 'Fill in: Choices' puts the cursor in the Choices box.
		const createButton = dialog.getByRole('button', {
			name: /^(Create|Aanmaken)$/,
		})
		await expect(createButton).toBeDisabled()
		const ask = dialog
			.getByRole('button', { name: /^(Fill in|Vul in): (Choices|Keuzes)$/ })
			.or(
				dialog.getByRole('link', {
					name: /^(Fill in|Vul in): (Choices|Keuzes)$/,
				}),
			)
		await expect(ask.first()).toBeVisible({ timeout: 15_000 })
		await ask.first().click()
		await expect(dialog.getByTestId('cn-form-lines-enumValues')).toBeFocused()

		// Nothing was saved.
		await expect(createButton).toBeDisabled()
		expect(await stored(name)).toBeUndefined()
	})
})
