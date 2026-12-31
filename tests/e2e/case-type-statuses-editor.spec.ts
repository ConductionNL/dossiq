/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A functional administrator manages the statuses of a case type on its
 * Statuses card (case-types REQ-CT-04 and REQ-CT-16): adds them in order,
 * moves one, deletes one nobody stands on, is refused deleting one a case
 * stands on, and is refused a status without a name, a second status at the
 * same place, or a second status of the same name.
 *
 * WHERE THE STATUSES LIVE
 * -----------------------
 * The case type's own page (`/settings/case-types/<id>`), Statuses card: the
 * manifest's `case-type-statuses-editor` object list over nextcloud-vue. Add
 * status opens the form dialog; a row's Actions menu offers Edit, Move up,
 * Move down and Delete.
 *
 * WHAT IS ASKED OF THE PRODUCT, NOT THE FORM
 * ------------------------------------------
 * Every write the page makes is read back from the store (the statusType
 * objects of the case type), and every refusal is checked twice: the message
 * the page shows, and the store that did not change.
 *
 * LOCALE
 * ------
 * Nothing forces the language of the E2E instance. Controls are found by
 * `data-testid`/`data-cn-field`, by text this spec seeded (every name carries
 * RUN_PREFIX), or by an accessible name matched in both English and Dutch.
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
	seedCase,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { openCaseTypeTab, tickCheckbox } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''

/** One case type per test, so no test reads another's statuses. */
const caseTypes: Record<string, { id: string; title: string }> = {}

/**
 * Create a case type of this run with the given statuses.
 *
 * @param key      The test's key, part of the title.
 * @param statuses Name (without prefix), order and whether final.
 * @return The case type id and the status ids by name.
 */
async function seedCaseType(
	key: string,
	statuses: Array<{ name: string; order: number; isFinal?: boolean }>,
): Promise<{ id: string; title: string; status: Record<string, string> }> {
	const title = `${RUN_PREFIX} Statussen ${key}`
	const id = objectId(
		await createObject(api, token, 'caseType', {
			title,
			identifier: `${RUN_PREFIX.toLowerCase()}-cse-${key}`,
			description: 'Throwaway caseType for case-type-statuses-editor.',
			isDraft: false,
		}),
	)
	const status: Record<string, string> = {}
	for (const row of statuses) {
		status[row.name] = objectId(
			await createObject(api, token, 'statusType', {
				name: `${RUN_PREFIX} ${row.name}`,
				caseType: id,
				order: row.order,
				isFinal: row.isFinal === true,
			}),
		)
	}
	const first = statuses.find(
		(row) => row.order === Math.min(...statuses.map((s) => s.order)),
	)
	if (first !== undefined) {
		await updateObject(api, token, 'caseType', id, {
			initialStatus: status[first.name],
		})
	}
	caseTypes[key] = { id, title }
	return { id, title, status }
}

/**
 * The statuses of a case type as stored, by order.
 *
 * @param caseType The case type id.
 * @return Name (prefix removed) and order, lowest order first.
 */
async function stored(
	caseType: string,
): Promise<Array<{ name: string; order: number; isFinal: boolean }>> {
	const rows = await listObjects(api, 'statusType', { caseType, _limit: 100 })
	return rows
		.map((row: any) => ({
			name: String(row.name ?? '').replace(`${RUN_PREFIX} `, ''),
			order: Number(row.order),
			isFinal: row.isFinal === true,
		}))
		.sort((a, b) => a.order - b.order)
}

/**
 * Open a case type's Statuses card.
 *
 * @param page  The Playwright page.
 * @param title The case type title.
 * @return The Statuses card.
 */
async function openStatuses(page: Page, title: string): Promise<Locator> {
	await openCaseTypeTab(page, title, /^(Statuses|Statussen)/)
	const list = page.locator('.cn-widget-wrapper').filter({
		has: page.getByRole('button', { name: /^(Add status|Status toevoegen)$/ }),
	})
	await expect(list.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})
	return list
}

/**
 * The names in the Statuses card, top to bottom, prefix removed.
 *
 * @param list The Statuses card.
 * @return The names.
 */
async function shownNames(list: Locator): Promise<string[]> {
	const rows = list.getByTestId('cn-object-row')
	const names: string[] = []
	for (let i = 0; i < (await rows.count()); i++) {
		const text = await rows.nth(i).locator('td').first().innerText()
		names.push(text.replace(`${RUN_PREFIX} `, '').trim())
	}
	return names
}

/**
 * The row of one status.
 *
 * @param list The Statuses card.
 * @param name The status name, without the run prefix.
 * @return The row.
 */
function statusRow(list: Locator, name: string): Locator {
	return list
		.getByTestId('cn-object-row')
		.filter({ hasText: `${RUN_PREFIX} ${name}` })
}

/**
 * The open status form, found by a field only the status form has.
 *
 * @param page The Playwright page.
 * @return The dialog.
 */
function statusForm(page: Page): Locator {
	return page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-cn-field="publicLabel"]') })
}

/**
 * One field of the form, by its schema key.
 *
 * @param dialog The form dialog.
 * @param key    The property key.
 * @return The field.
 */
function field(dialog: Locator, key: string): Locator {
	return dialog.locator(`[data-cn-field="${key}"]`)
}

/**
 * Open Add status and fill name and order.
 *
 * @param page  The Playwright page.
 * @param list  The Statuses card.
 * @param name  The name, typed as given (callers add the prefix).
 * @param order The order, or null to leave it as the form offers it.
 * @return The open dialog.
 */
async function fillNewStatus(
	page: Page,
	list: Locator,
	name: string,
	order: number | null,
): Promise<Locator> {
	await list
		.getByRole('button', { name: /^(Add status|Status toevoegen)$/ })
		.click()
	const dialog = statusForm(page)
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await field(dialog, 'name').getByRole('textbox').fill(name)
	if (order !== null) {
		const box = field(dialog, 'order').locator('input')
		await box.fill(String(order))
	}
	return dialog
}

/**
 * Press Save and wait for the dialog to close.
 *
 * @param dialog The form dialog.
 */
async function save(dialog: Locator): Promise<void> {
	await dialog
		.getByRole('button', {
			name: /^(Save|Opslaan|Create|Aanmaken|Add status|Status toevoegen)$/,
		})
		.last()
		.click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })
}

/**
 * Pick an action from a row's Actions menu.
 *
 * @param page   The Playwright page.
 * @param list   The Statuses card.
 * @param name   The status name, without the run prefix.
 * @param action The menu item's name.
 */
async function rowAction(
	page: Page,
	list: Locator,
	name: string,
	action: RegExp,
): Promise<void> {
	const row = statusRow(list, name)
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await row.getByRole('button', { name: /^(Actions|Acties)$/ }).click()
	await page.getByRole('menuitem', { name: action }).click()
}

/** The lifecycle most tests start from, as the spec's scenarios name it. */
const FOUR = [
	{ name: 'Ontvangen', order: 1 },
	{ name: 'In behandeling', order: 2 },
	{ name: 'Besluitvorming', order: 3 },
	{ name: 'Afgehandeld', order: 4, isFinal: true },
]
const FOUR_NAMES = FOUR.map((row) => row.name)

/**
 * A string as a literal inside a RegExp.
 *
 * @param text The text.
 * @return The escaped text.
 */
function escape(text: string): string {
	return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

/**
 * Confirm a delete when the page asks first.
 *
 * @param page The Playwright page.
 */
async function confirmIfAsked(page: Page): Promise<void> {
	const confirm = page.getByRole('dialog').getByRole('button', {
		name: /^(Delete|Verwijderen|Confirm|Bevestigen|Yes|Ja)$/,
	})
	if (
		await confirm
			.first()
			.isVisible({ timeout: 3_000 })
			.catch(() => false)
	) {
		await confirm.first().click()
	}
}

test.describe('Case type statuses editor', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		// Statuses added through the page were never seen by createObject;
		// hand them to the teardown by their case type.
		for (const { id } of Object.values(caseTypes)) {
			for (const row of await listObjects(api, 'statusType', {
				caseType: id,
				_limit: 100,
			})) {
				trackCreatedObject('statusType', objectId(row))
			}
		}
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-04a-add-status-types-to-a-case-type
	test('statuses added through Add status are stored on the case type and listed in order', async ({
		page,
	}) => {
		const { id, title } = await seedCaseType('add', [
			{ name: 'Ontvangen', order: 1 },
		])
		const list = await openStatuses(page, title)

		// Added out of order on purpose: the list must sort by `order`, not by
		// the moment a row was added.
		for (const [name, order, final] of [
			['Afgehandeld', 4, true],
			['In behandeling', 2, false],
			['Besluitvorming', 3, false],
		] as Array<[string, number, boolean]>) {
			const dialog = await fillNewStatus(
				page,
				list,
				`${RUN_PREFIX} ${name}`,
				order,
			)
			if (final) {
				await tickCheckbox(field(dialog, 'isFinal').locator('input'))
			}
			await save(dialog)
			await expect(statusRow(list, name)).toHaveCount(1, { timeout: 30_000 })
		}

		await expect
			.poll(() => shownNames(list), { timeout: 30_000 })
			.toEqual([
				'Ontvangen',
				'In behandeling',
				'Besluitvorming',
				'Afgehandeld',
			])
		expect(await stored(id)).toEqual([
			{ name: 'Ontvangen', order: 1, isFinal: false },
			{ name: 'In behandeling', order: 2, isFinal: false },
			{ name: 'Besluitvorming', order: 3, isFinal: false },
			{ name: 'Afgehandeld', order: 4, isFinal: true },
		])
		// Each row can be dragged to a new place.
		const rows = list.getByTestId('cn-object-row')
		for (let i = 0; i < 4; i++) {
			await expect(
				rows.nth(i).getByTestId('cn-row-reorder-handle'),
			).toBeVisible()
			await expect(rows.nth(i)).toHaveAttribute('draggable', 'true')
		}
	})
	// @e2e case-types::ct-04b-reorder-status-types-via-drag
	// @e2e admin-settings::reorder-status-types-via-drag-and-drop
	test('dragging a status before another renumbers the statuses and keeps the new order', async ({
		page,
	}) => {
		const { id, title } = await seedCaseType('drag', FOUR)
		const list = await openStatuses(page, title)
		await expect
			.poll(() => shownNames(list), { timeout: 30_000 })
			.toEqual(FOUR_NAMES)

		await statusRow(list, 'Besluitvorming')
			.getByTestId('cn-row-reorder-handle')
			.dragTo(statusRow(list, 'In behandeling'), {
				targetPosition: { x: 20, y: 4 },
			})

		const moved = [
			'Ontvangen',
			'Besluitvorming',
			'In behandeling',
			'Afgehandeld',
		]
		await expect.poll(() => shownNames(list), { timeout: 30_000 }).toEqual(moved)
		await expect
			.poll(
				async () =>
					(await stored(id)).map((row) => `${row.order} ${row.name}`),
				{ timeout: 30_000 },
			)
			.toEqual([
				'1 Ontvangen',
				'2 Besluitvorming',
				'3 In behandeling',
				'4 Afgehandeld',
			])

		// Persisted: a fresh page draws the new order.
		await page.reload()
		const again = await openStatuses(page, title)
		await expect
			.poll(() => shownNames(again), { timeout: 30_000 })
			.toEqual(moved)
	})

	// @e2e case-types::ct-04d-delete-a-status-type
	test('deleting a status nobody stands on removes it and keeps the others in their order', async ({
		page,
	}) => {
		const { id, title } = await seedCaseType('delete', FOUR)
		const list = await openStatuses(page, title)

		await rowAction(page, list, 'Besluitvorming', /^(Delete|Verwijderen)$/)
		await confirmIfAsked(page)

		await expect(statusRow(list, 'Besluitvorming')).toHaveCount(0, {
			timeout: 30_000,
		})
		await expect
			.poll(() => shownNames(list), { timeout: 30_000 })
			.toEqual(['Ontvangen', 'In behandeling', 'Afgehandeld'])
		await expect
			.poll(async () => (await stored(id)).map((row) => row.name), {
				timeout: 30_000,
			})
			.toEqual(['Ontvangen', 'In behandeling', 'Afgehandeld'])
	})

	// @e2e case-types::ct-04e-cannot-delete-status-type-in-use
	// @e2e admin-settings::delete-status-type-with-active-cases
	test('deleting a status three open cases stand on is refused with the count', async ({
		page,
	}) => {
		const { id, title, status } = await seedCaseType('inuse', FOUR)
		// A case is born in its case type's initial status, and the lifecycle
		// refuses a move off its edges; so the cases are born at the status
		// under test instead of being moved onto it.
		await updateObject(api, token, 'caseType', id, {
			initialStatus: status['In behandeling'],
		})
		for (let i = 1; i <= 3; i++) {
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Statussen in gebruik ${i}`,
				caseType: id,
				status: status['In behandeling'],
			})
		}
		const list = await openStatuses(page, title)

		await rowAction(page, list, 'In behandeling', /^(Delete|Verwijderen)$/)
		await confirmIfAsked(page)

		// The refusal names the status as a reader knows it and counts the
		// cases (it once read "status type 'Array'": the name is a language map).
		await expect(
			page
				.getByText(
					new RegExp(
						`(Cannot delete status type|Status) '${escape(RUN_PREFIX)} In behandeling'.*\\b3 (cases|zaken)\\b`,
					),
				)
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(statusRow(list, 'In behandeling')).toHaveCount(1)
		expect((await stored(id)).map((row) => row.name)).toEqual(FOUR_NAMES)
	})

	// @e2e case-types::ct-04h-status-type-name-is-required
	test('a status without a name is not saved', async ({ page }) => {
		const { id, title } = await seedCaseType('noname', [
			{ name: 'Ontvangen', order: 1 },
		])
		const list = await openStatuses(page, title)

		const dialog = await fillNewStatus(page, list, '', 2)
		// Refused before it is sent: Create stays off and the form names the
		// field it still needs.
		const submit = dialog
			.getByRole('button', { name: /^(Create|Aanmaken)$/ })
			.last()
		await expect(submit).toBeDisabled()
		await expect(dialog).toContainText(/(Fill in|Vul in):\s*(Name|Naam)\b/)
		await submit.click({ force: true }).catch(() => undefined)
		await expect(dialog).toBeVisible()
		expect((await stored(id)).map((row) => row.name)).toEqual(['Ontvangen'])

		// Typing a name is what lets it through.
		await field(dialog, 'name')
			.getByRole('textbox')
			.fill(`${RUN_PREFIX} In behandeling`)
		await expect(submit).toBeEnabled()
	})

	// @e2e case-types::ct-16c-duplicate-status-type-order
	test('a second status at a place another status holds is refused', async ({
		page,
	}) => {
		const { id, title } = await seedCaseType('sameorder', [
			{ name: 'Ontvangen', order: 1 },
		])
		const list = await openStatuses(page, title)

		const dialog = await fillNewStatus(page, list, `${RUN_PREFIX} Intake`, 1)
		const submit = dialog
			.getByRole('button', {
				name: /^(Save|Opslaan|Create|Aanmaken|Add status|Status toevoegen)$/,
			})
			.last()
		if (await submit.isEnabled()) {
			await submit.click()
		}
		await expect(dialog).toBeVisible()
		await expect(field(dialog, 'order')).toContainText(
			/(already|al in gebruik|bestaat al|unique|uniek)/i,
		)
		expect((await stored(id)).map((row) => row.name)).toEqual(['Ontvangen'])
	})

	// @e2e case-types::ct-16e-duplicate-status-name-on-one-case-type
	// @e2e admin-settings::status-type-name-uniqueness-within-case-type
	// Adding a clashing name is refused ON THE NAME FIELD (the form's `unique`
	// name, checked among the case type's own statuses); renaming another
	// status to it through the row's Edit is refused by the store. The page
	// saves with X-Translation-Target-Language, so only that language of the
	// name changes; the store compares the name per language.
	test('a second status of the same name is refused on the name field, and accepted on another case type', async ({
		page,
	}) => {
		const { id, title } = await seedCaseType('samename', [
			{ name: 'Ontvangen', order: 1 },
		])
		const other = await seedCaseType('samename-other', [
			{ name: 'Intake', order: 1 },
		])
		const list = await openStatuses(page, title)

		// Another case: "ontvangen" clashes with "Ontvangen".
		const dialog = await fillNewStatus(page, list, `${RUN_PREFIX} ontvangen`, 2)
		const submit = dialog
			.getByRole('button', {
				name: /^(Save|Opslaan|Create|Aanmaken|Add status|Status toevoegen)$/,
			})
			.last()
		if (await submit.isEnabled()) {
			await submit.click()
		}
		await expect(dialog).toBeVisible()
		await expect(field(dialog, 'name')).toContainText(
			new RegExp(
				`(already has a status called|heeft al een status met de naam) ${escape(RUN_PREFIX)} ontvangen`,
			),
			{ timeout: 30_000 },
		)
		expect((await stored(id)).map((row) => row.name)).toEqual(['Ontvangen'])
		await page.keyboard.press('Escape')
		await expect(dialog).toBeHidden()

		// The same name on another case type is fine.
		const otherList = await openStatuses(page, other.title)
		const elsewhere = await fillNewStatus(
			page,
			otherList,
			`${RUN_PREFIX} Ontvangen`,
			2,
		)
		await save(elsewhere)
		await expect(statusRow(otherList, 'Ontvangen')).toHaveCount(1, {
			timeout: 30_000,
		})
		expect((await stored(other.id)).map((row) => row.name)).toEqual([
			'Intake',
			'Ontvangen',
		])
	})
	// @e2e case-types::ct-16e-duplicate-status-name-on-one-case-type
	test('renaming a status to a name its case type already has is refused; keeping the name saves', async ({
		page,
	}) => {
		const { id, title } = await seedCaseType('samerename', [
			{ name: 'Ontvangen', order: 1 },
			{ name: 'Intake', order: 2 },
		])
		const list = await openStatuses(page, title)

		await rowAction(page, list, 'Intake', /^(Edit|Bewerken)$/)
		const dialog = statusForm(page)
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await field(dialog, 'name')
			.getByRole('textbox')
			.fill(`${RUN_PREFIX} ontvangen`)
		await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
		await expect(dialog).toContainText(
			new RegExp(
				`(already has a status called|heeft al een status met de naam) ${escape(RUN_PREFIX)} ontvangen`,
			),
			{ timeout: 30_000 },
		)
		await expect(dialog).toBeVisible()
		const after = await listObjects(api, 'statusType', {
			caseType: id,
			_limit: 100,
			_lang: 'en',
		})
		expect(
			after
				.map((row: any) =>
					String(row.name ?? '').replace(`${RUN_PREFIX} `, ''),
				)
				.sort(),
		).toEqual(['Intake', 'Ontvangen'])
		await page.keyboard.press('Escape')
		await expect(dialog).toBeHidden()

		// An edit that keeps the name (here the order) still saves.
		await rowAction(page, list, 'Intake', /^(Edit|Bewerken)$/)
		const keep = statusForm(page)
		await expect(keep).toBeVisible({ timeout: 30_000 })
		await field(keep, 'order').locator('input').fill('3')
		await save(keep)
		await expect
			.poll(
				async () =>
					(await stored(id)).map((row) => `${row.order} ${row.name}`),
				{ timeout: 30_000 },
			)
			.toEqual(['1 Ontvangen', '3 Intake'])
	})

	// @e2e case-types::ct-04c-edit-a-status-type
	// @e2e case-types::ct-04i-status-type-fields-for-the-applicant
	test('a status\'s Edit form has a "For the applicant" section; a public label typed there is stored', async ({
		page,
	}) => {
		const { id, title, status } = await seedCaseType('applicant', [
			{ name: 'Ontvangen', order: 1 },
			{ name: 'In behandeling', order: 2 },
			{ name: 'Afgehandeld', order: 3, isFinal: true },
		])
		const list = await openStatuses(page, title)

		await rowAction(page, list, 'In behandeling', /^(Edit|Bewerken)$/)
		const dialog = statusForm(page)
		await expect(dialog).toBeVisible({ timeout: 30_000 })

		// CT-04i: the section, both fields editable, the name as the label's placeholder.
		await expect(
			dialog.getByText(/^(For the applicant|Voor de aanvrager)$/).first(),
		).toBeVisible()
		const label = field(dialog, 'publicLabel').getByRole('textbox')
		const description = field(dialog, 'publicDescription').getByRole('textbox')
		await expect(label).toBeEditable()
		await expect(description).toBeEditable()
		await expect(label).toHaveValue('')
		await expect(label).toHaveAttribute(
			'placeholder',
			`${RUN_PREFIX} In behandeling`,
		)

		// CT-04c: the public label is set and stored; nothing else about the status changes.
		await label.fill('Uw zaak is in behandeling genomen')
		await description.fill('Een behandelaar bekijkt uw aanvraag.')
		await save(dialog)
		await expect
			.poll(
				async () => {
					const rows = await listObjects(api, 'statusType', {
						caseType: id,
						_limit: 100,
					})
					const row: any = rows.find(
						(r: any) => objectId(r) === status['In behandeling'],
					)
					return row === undefined
						? null
						: [
								row.publicLabel,
								row.publicDescription,
								row.name,
								Number(row.order),
								row.isFinal === true,
							]
				},
				{ timeout: 30_000 },
			)
			.toEqual([
				'Uw zaak is in behandeling genomen',
				'Een behandelaar bekijkt uw aanvraag.',
				`${RUN_PREFIX} In behandeling`,
				2,
				false,
			])
		expect((await stored(id)).map((row) => `${row.order} ${row.name}`)).toEqual([
			'1 Ontvangen',
			'2 In behandeling',
			'3 Afgehandeld',
		])

		// The form reads the stored label back.
		await rowAction(page, list, 'In behandeling', /^(Edit|Bewerken)$/)
		const again = statusForm(page)
		await expect(again).toBeVisible({ timeout: 30_000 })
		await expect(field(again, 'publicLabel').getByRole('textbox')).toHaveValue(
			'Uw zaak is in behandeling genomen',
		)
	})

	// @e2e case-types::ct-04g-status-type-order-is-required
	// @e2e case-types::ct-16b-add-status-type-without-order
	// @e2e admin-settings::add-a-new-status-type
	test('a status without an order is not saved; the form offers the next place', async ({
		page,
	}) => {
		const { id, title } = await seedCaseType('noorder', [
			{ name: 'Ontvangen', order: 1 },
			{ name: 'In behandeling', order: 2 },
		])
		const list = await openStatuses(page, title)

		const dialog = await fillNewStatus(
			page,
			list,
			`${RUN_PREFIX} Afgehandeld`,
			null,
		)
		const order = field(dialog, 'order').locator('input')
		// A new row of the list goes last: the form starts at the next place.
		await expect(order).toHaveValue('3')

		// Emptied, the order is refused before anything is sent: Create stays
		// off and the form names the field it still needs.
		await order.fill('')
		const submit = dialog
			.getByRole('button', { name: /^(Create|Aanmaken)$/ })
			.last()
		await expect(submit).toBeDisabled()
		await expect(dialog).toContainText(/(Fill in|Vul in):\s*(Order|Volgorde)\b/)
		await submit.click({ force: true }).catch(() => undefined)
		await expect(dialog).toBeVisible()
		expect((await stored(id)).map((row) => row.name)).toEqual([
			'Ontvangen',
			'In behandeling',
		])

		// With its place back it is saved there.
		await order.fill('3')
		await save(dialog)
		await expect
			.poll(
				async () =>
					(await stored(id)).map((row) => `${row.order} ${row.name}`),
				{ timeout: 30_000 },
			)
			.toEqual(['1 Ontvangen', '2 In behandeling', '3 Afgehandeld'])
		// A new status is not final unless it is marked so.
		expect(
			(await stored(id)).find((row) => row.name === 'Afgehandeld')?.isFinal,
		).toBe(false)
	})

	// @e2e case-types::ct-04f-at-least-one-final-status-required
	test('unmarking the only final status is refused', async ({ page }) => {
		const { id, title } = await seedCaseType('lastfinal', FOUR)
		const list = await openStatuses(page, title)

		await rowAction(page, list, 'Afgehandeld', /^(Edit|Bewerken)$/)
		const dialog = statusForm(page)
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		const final = field(dialog, 'isFinal').locator('input')
		await expect(final).toBeChecked()
		await page.locator(`#${await final.getAttribute('id')}-label`).click()
		await expect(final).not.toBeChecked()
		await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()

		await expect(dialog).toContainText(/(final|eindstatus)/i, {
			timeout: 30_000,
		})
		await expect(dialog).toBeVisible()
		expect(
			(await stored(id)).find((row) => row.name === 'Afgehandeld')?.isFinal,
		).toBe(true)
	})
	// @e2e case-types::delete-a-field
	test('a field deleted from its row is removed, and Undo brings it back', async ({
		page,
	}) => {
		const { id, title } = await seedCaseType('field', [
			{ name: 'Ontvangen', order: 1 },
		])
		const fieldName = `${RUN_PREFIX} Bouwkosten`
		const fieldId = objectId(
			await createObject(api, token, 'propertyDefinition', {
				name: fieldName,
				caseType: id,
				propertyType: 'number',
			}),
		)
		await openCaseTypeTab(page, title, /^(Fields|Velden)/)
		const fields = page.locator('.cn-widget-wrapper').filter({
			has: page.getByRole('button', { name: /^(Add field|Veld toevoegen)$/ }),
		})
		const row = fields
			.getByTestId('cn-object-row')
			.filter({ hasText: fieldName })
		await expect(row).toHaveCount(1, { timeout: 30_000 })

		await row.getByRole('button', { name: /^(Actions|Acties)$/ }).click()
		await page.getByRole('menuitem', { name: /^(Delete|Verwijderen)$/ }).click()
		await confirmIfAsked(page)

		await expect(row).toHaveCount(0, { timeout: 30_000 })
		await expect
			.poll(
				async () =>
					(await listObjects(api, 'propertyDefinition', { caseType: id }))
						.length,
				{ timeout: 30_000 },
			)
			.toBe(0)

		// The toast names the field and offers Undo, which restores it.
		const toast = page
			.locator('.toastify, [role="status"], [role="alert"]')
			.filter({ hasText: fieldName })
		await expect(toast.first()).toBeVisible({ timeout: 10_000 })
		await toast
			.first()
			.getByRole('button', { name: /^(Undo|Ongedaan maken)$/ })
			.click()
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect
			.poll(
				async () =>
					(
						await listObjects(api, 'propertyDefinition', {
							caseType: id,
						})
					).map(objectId),
				{ timeout: 30_000 },
			)
			.toEqual([fieldId])
	})
})
