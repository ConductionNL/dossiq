/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A status is edited in a dialog from its row on the case type's Statuses card
 * (case-types REQ-CT-PARTS-1, amended 12 Dec 2026: there is no StatusTypeDetail
 * page), and that dialog opens on what is stored, without inventing values
 * (REQ-CT-10, "An older status opens without inventing values").
 *
 * WHAT IS ASSERTED, AND WHY THIS WAY
 * ----------------------------------
 * - The dialog's fields are read back against values this spec seeded, each
 *   one distinct, so a dialog that opens a fresh form (or another row) fails.
 * - An older status is seeded through the object API WITHOUT colour, role,
 *   hiddenInLists or checklist, and WITH the retired notifyInitiator and
 *   notificationText keys. The colour select must open empty: a select that
 *   opens on Grey saves Grey. Then the name is changed and saved, and the
 *   write the dialog sends is read off the wire: it must not name colour,
 *   notifyInitiator or notificationText. The stored row must still have no
 *   colour afterwards.
 *
 * Controls are found by `data-cn-field`, by text this spec seeded (every name
 * carries RUN_PREFIX), or by an accessible name in English and Dutch.
 */

import type { APIRequestContext, Locator, Page, Request } from '@playwright/test'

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

let api: APIRequestContext
let token = ''

const seeded = {
	caseType: '',
	title: `${RUN_PREFIX} Statusdialoog`,
	intake: '',
	older: '',
	closed: '',
}

/**
 * Open the seeded case type's Statuses card.
 *
 * @param page The Playwright page.
 * @return The Statuses card.
 */
async function openStatusesCard(page: Page): Promise<Locator> {
	await openCaseTypeTab(page, seeded.title, /^(Statuses|Statussen)/)
	const list = page.locator('.cn-widget-wrapper').filter({
		has: page.getByRole('button', { name: /^(Add status|Status toevoegen)$/ }),
	})
	await expect(list.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})
	return list
}

/**
 * Choose Edit on one status's row and return the dialog that opens.
 *
 * @param page The Playwright page.
 * @param list The Statuses card.
 * @param name The status name, without the run prefix.
 * @return The edit dialog.
 */
async function editRow(page: Page, list: Locator, name: string): Promise<Locator> {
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
	return dialog
}

/**
 * One field of the dialog, by its schema key.
 *
 * @param dialog The dialog.
 * @param key    The property key.
 * @return The field.
 */
function field(dialog: Locator, key: string): Locator {
	return dialog.locator(`[data-cn-field="${key}"]`)
}

test.describe('A status is edited in a dialog from its row', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		test.setTimeout(180_000)
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		seeded.caseType = objectId(
			await createObject(api, token, 'caseType', {
				title: seeded.title,
				identifier: `${RUN_PREFIX.toLowerCase()}-csed`,
				description: 'Throwaway caseType for case-type-status-edit-dialog.',
				isDraft: false,
			}),
		)
		seeded.intake = objectId(
			await createObject(api, token, 'statusType', {
				name: `${RUN_PREFIX} Ontvangen`,
				caseType: seeded.caseType,
				order: 1,
				isFinal: false,
				description: `${RUN_PREFIX} De aanvraag is binnen`,
				publicLabel: `${RUN_PREFIX} Wij hebben uw aanvraag`,
				publicDescription: `${RUN_PREFIX} We kijken of alles compleet is`,
				colour: 'teal',
			}),
		)
		// The older status: none of colour, role, hiddenInLists or checklist,
		// and the two retired notification keys it was saved with back then.
		seeded.older = objectId(
			await createObject(api, token, 'statusType', {
				name: `${RUN_PREFIX} Oud in behandeling`,
				caseType: seeded.caseType,
				order: 2,
				isFinal: false,
				notifyInitiator: true,
				notificationText: `${RUN_PREFIX} Uw zaak is in behandeling`,
			}),
		)
		seeded.closed = objectId(
			await createObject(api, token, 'statusType', {
				name: `${RUN_PREFIX} Afgehandeld`,
				caseType: seeded.caseType,
				order: 3,
				isFinal: true,
			}),
		)
		await updateObject(api, token, 'caseType', seeded.caseType, {
			initialStatus: seeded.intake,
		})
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::open-a-status
	test('Edit on a status row opens its dialog with its fields filled in', async ({
		page,
	}) => {
		const list = await openStatusesCard(page)
		const dialog = await editRow(page, list, 'Ontvangen')

		// The edit title, not the add title: this is the stored row.
		await expect(
			dialog.getByText(/^(Edit status|Status bewerken)$/).first(),
		).toBeVisible()
		await expect(field(dialog, 'name').getByRole('textbox')).toHaveValue(
			`${RUN_PREFIX} Ontvangen`,
		)
		await expect(field(dialog, 'order').locator('input').first()).toHaveValue(
			'1',
		)
		await expect(
			field(dialog, 'description').locator('textarea').first(),
		).toHaveValue(`${RUN_PREFIX} De aanvraag is binnen`)
		await expect(field(dialog, 'publicLabel').getByRole('textbox')).toHaveValue(
			`${RUN_PREFIX} Wij hebben uw aanvraag`,
		)
		await expect(field(dialog, 'colour')).toContainText(
			/\b(teal|Teal|Blauwgroen)\b/,
		)

		// A dialog that opens on the stored row edits that row: the other row's
		// name is nowhere in it.
		await expect(dialog).not.toContainText(`${RUN_PREFIX} Afgehandeld`)
	})

	// @e2e case-types::an-older-status-opens-without-inventing-values
	test('an older status opens with no colour and saves without the retired keys', async ({
		page,
	}) => {
		const before = await showObject(api, 'statusType', seeded.older)
		expect(
			before.colour ?? null,
			'the seeded older status must have no colour',
		).toBeNull()

		const list = await openStatusesCard(page)
		const dialog = await editRow(page, list, 'Oud in behandeling')

		// THEN the colour is unset rather than grey: the select shows no choice.
		const colour = field(dialog, 'colour')
		await expect(colour).toBeVisible()
		await expect(colour.locator('.vs__selected')).toHaveCount(0)
		await expect(colour).not.toContainText(/\b(Grey|Grijs)\b/)

		// Change only the name, and read the write the dialog sends.
		const writes: Request[] = []
		page.on('request', (req) => {
			if (
				['PUT', 'PATCH', 'POST'].includes(req.method())
				&& req.url().includes(seeded.older)
			) {
				writes.push(req)
			}
		})
		const name = field(dialog, 'name').getByRole('textbox')
		await name.fill(`${RUN_PREFIX} Oud in behandeling bewerkt`)
		await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		expect(
			writes.length,
			'the save should have written the status',
		).toBeGreaterThan(0)
		for (const req of writes) {
			const body = req.postDataJSON() ?? {}
			expect(Object.keys(body)).not.toContain('notifyInitiator')
			expect(Object.keys(body)).not.toContain('notificationText')
			expect(
				body.colour ?? null,
				'the save must not invent a colour',
			).toBeNull()
		}

		// The row took the new name.
		await expect(
			list.getByTestId('cn-object-row').filter({
				hasText: `${RUN_PREFIX} Oud in behandeling bewerkt`,
			}),
		).toHaveCount(1, { timeout: 30_000 })
		// The stored row still has no colour. The name is not compared here:
		// `name` is translatable and the dialog writes the reader's language
		// only, so a read in another language keeps the old name by design.
		const after = await showObject(api, 'statusType', seeded.older)
		expect(after.colour ?? null).toBeNull()
	})

	// @e2e case-types::ct-04c-edit-a-status-type
	test('the public label is edited in the dialog and the stored status reads it after a reload', async ({
		page,
	}) => {
		const list = await openStatusesCard(page)
		const dialog = await editRow(page, list, 'Ontvangen')
		const label = field(dialog, 'publicLabel').getByRole('textbox')
		await label.fill(`${RUN_PREFIX} Uw zaak is in behandeling genomen`)
		await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		// Read back after a fresh load. Not from the API: `publicLabel` is
		// translatable and the dialog writes the reader's language only, so a
		// read in the source language keeps the old label by design. Opened
		// again, the dialog reads the new label, and the status kept its own
		// name and order: only the label changed.
		await page.reload()
		const again = await editRow(page, await openStatusesCard(page), 'Ontvangen')
		await expect(field(again, 'publicLabel').getByRole('textbox')).toHaveValue(
			`${RUN_PREFIX} Uw zaak is in behandeling genomen`,
		)
		await expect(field(again, 'name').getByRole('textbox')).toHaveValue(
			`${RUN_PREFIX} Ontvangen`,
		)
		await expect(field(again, 'order').locator('input').first()).toHaveValue('1')
	})

	// @e2e case-types::ct-04i-status-type-fields-for-the-applicant
	test('the dialog has a For the applicant section whose empty public label shows the status name', async ({
		page,
	}) => {
		const list = await openStatusesCard(page)
		const dialog = await editRow(page, list, 'Afgehandeld')
		// The section, with both fields under its heading and before the next one.
		const heading = dialog.getByText(/^(For the applicant|Voor de aanvrager)$/)
		await expect(heading).toBeVisible()
		const label = field(dialog, 'publicLabel').getByRole('textbox')
		const description = field(dialog, 'publicDescription')
			.locator('textarea')
			.first()
		const top = (await heading.boundingBox())!.y
		const next = (await dialog
			.getByText(/^Planning$/)
			.first()
			.boundingBox())!.y
		for (const input of [label, description]) {
			const y = (await input.boundingBox())!.y
			expect(y, 'under For the applicant').toBeGreaterThan(top)
			expect(y, 'before the next section').toBeLessThan(next)
		}

		// An empty public label shows the status name as its placeholder.
		await expect(label).toHaveValue('')
		await expect(label).toHaveAttribute(
			'placeholder',
			`${RUN_PREFIX} Afgehandeld`,
		)

		// Both are editable: written here, read back after a reload.
		await expect(label).toBeEditable()
		await expect(description).toBeEditable()
		await label.fill(`${RUN_PREFIX} Uw aanvraag is afgehandeld`)
		await description.fill(`${RUN_PREFIX} U ontvangt het besluit per post`)
		await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		await page.reload()
		const again = await editRow(
			page,
			await openStatusesCard(page),
			'Afgehandeld',
		)
		await expect(field(again, 'publicLabel').getByRole('textbox')).toHaveValue(
			`${RUN_PREFIX} Uw aanvraag is afgehandeld`,
		)
		await expect(
			field(again, 'publicDescription').locator('textarea').first(),
		).toHaveValue(`${RUN_PREFIX} U ontvangt het besluit per post`)
	})
})
