/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A status's planning keys survive an edit or a move on the case type page.
 *
 * `capacity`, `phaseTermDays` and `phaseTermShare` are not on the status form.
 * The statuses editor saves a PATCH of the keys the form changed and a move
 * writes `order` alone, so a rename or a drag must leave them as they were
 * (the bug 07560b78b fixed: the rehosted editor wrote the whole form back and
 * dropped them).
 *
 * - A status with capacity 12, phaseTermDays 10 and phaseTermShare 0.25 is
 *   renamed through its row's Edit: the new name is listed and stored, and the
 *   three keys are unchanged.
 * - The same status is moved above another (its row's Move up): the new order is listed and
 *   stored, and the three keys are unchanged.
 *
 * Hermetic: every object carries the run prefix and is removed afterwards.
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
	showObject,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { openCaseTypeTab } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''

const PLANNING = { capacity: 12, phaseTermDays: 10, phaseTermShare: 0.25 }

/**
 * A case type with three statuses; the middle one carries the planning keys.
 *
 * @param key A word that keeps this test's case type apart.
 * @return The case type and its statuses' ids by name.
 */
async function seedCaseType(
	key: string,
): Promise<{ id: string; title: string; status: Record<string, string> }> {
	const title = `${RUN_PREFIX} Planning ${key}`
	const id = trackCreatedObject(
		'caseType',
		objectId(
			await createObject(api, token, 'caseType', {
				title,
				identifier: `${RUN_PREFIX.toLowerCase()}-plan-${key}`,
				description:
					'Throwaway caseType for case-type-status-planning-keys.',
				isDraft: false,
			}),
		),
	)
	const status: Record<string, string> = {}
	for (const [index, name] of [
		'Ontvangen',
		'In behandeling',
		'Afgehandeld',
	].entries()) {
		status[name] = trackCreatedObject(
			'statusType',
			objectId(
				await createObject(api, token, 'statusType', {
					name: `${RUN_PREFIX} ${name}`,
					caseType: id,
					order: index + 1,
					isFinal: index === 2,
					...(name === 'In behandeling' ? PLANNING : {}),
				}),
			),
		)
	}
	await updateObject(api, token, 'caseType', id, {
		initialStatus: status.Ontvangen,
	})

	return { id, title, status }
}

/**
 * Open the Statuses tab and return its list.
 *
 * @param page  The page.
 * @param title The case type's title.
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
 * The names the list shows, in order, without the run prefix.
 *
 * @param list The list.
 */
async function shownNames(list: Locator): Promise<string[]> {
	const rows = list.getByTestId('cn-object-row')
	const names: string[] = []
	for (let i = 0; i < (await rows.count()); i++) {
		names.push(
			(await rows.nth(i).locator('td').first().innerText())
				.replace(`${RUN_PREFIX} `, '')
				.trim(),
		)
	}
	return names
}

/**
 * A status row by name.
 *
 * @param list The list.
 * @param name The name without the run prefix.
 */
function statusRow(list: Locator, name: string): Locator {
	return list
		.getByTestId('cn-object-row')
		.filter({ hasText: `${RUN_PREFIX} ${name}` })
}

/**
 * The stored planning keys of a status.
 *
 * @param id The status.
 */
async function planningOf(id: string): Promise<Record<string, unknown>> {
	const row = await showObject(api, 'statusType', id)
	return {
		capacity: row.capacity,
		phaseTermDays: row.phaseTermDays,
		phaseTermShare: row.phaseTermShare,
	}
}

test.describe('A status keeps its planning keys when edited or moved on the case type page', () => {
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
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::renaming-a-status-keeps-its-planning-keys
	// @e2e case-types::edit-or-reorder-a-status-that-has-a-capacity
	test('renaming a status with capacity 12 keeps its capacity and phase term', async ({
		page,
	}) => {
		const { title, status } = await seedCaseType('rename')
		expect(await planningOf(status['In behandeling'])).toEqual(PLANNING)
		const list = await openStatuses(page, title)
		await expect
			.poll(() => shownNames(list), { timeout: 30_000 })
			.toEqual(['Ontvangen', 'In behandeling', 'Afgehandeld'])

		const row = statusRow(list, 'In behandeling')
		await expect(row).toHaveCount(1)
		await row.getByRole('button', { name: /^(Actions|Acties)$/ }).click()
		await page.getByRole('menuitem', { name: /^(Edit|Bewerken)$/ }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.locator('[data-cn-field="publicLabel"]') })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		const name = dialog.locator('[data-cn-field="name"]').getByRole('textbox')
		await expect(name).toHaveValue(`${RUN_PREFIX} In behandeling`)
		await name.fill(`${RUN_PREFIX} In onderzoek`)
		await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		// The rename is listed and stored ...
		await expect
			.poll(() => shownNames(list), { timeout: 30_000 })
			.toEqual(['Ontvangen', 'In onderzoek', 'Afgehandeld'])
		// `name` is translatable: the reader edits it in their own language (English here).
		await expect
			.poll(
				async () =>
					(
						await (
							await api.get(
								`/index.php/apps/openregister/api/objects/dossiq/statusType/${status['In behandeling']}`,
								{
									headers: {
										'OCS-APIRequest': 'true',
										'Accept-Language': 'en',
									},
								},
							)
						).json()
					).name,
				{ timeout: 30_000 },
			)
			.toBe(`${RUN_PREFIX} In onderzoek`)
		await page.reload()
		const again = await openStatuses(page, title)
		await expect
			.poll(() => shownNames(again), { timeout: 30_000 })
			.toEqual(['Ontvangen', 'In onderzoek', 'Afgehandeld'])
		// THEN the status still has capacity 12 and its phase term.
		expect(await planningOf(status['In behandeling'])).toEqual(PLANNING)
	})

	// @e2e case-types::edit-or-reorder-a-status-that-has-a-capacity
	test('moving a status with capacity 12 to another place keeps its capacity and phase term', async ({
		page,
	}) => {
		const { id, title, status } = await seedCaseType('drag')
		const list = await openStatuses(page, title)
		await expect
			.poll(() => shownNames(list), { timeout: 30_000 })
			.toEqual(['Ontvangen', 'In behandeling', 'Afgehandeld'])

		// The row's Move up: the keyboard twin of dragging it above the row before it.
		await statusRow(list, 'In behandeling')
			.getByRole('button', { name: /^(Actions|Acties)$/ })
			.click()
		await page.getByRole('menuitem', { name: /^(Move up|Omhoog)$/ }).click()

		await expect
			.poll(() => shownNames(list), { timeout: 30_000 })
			.toEqual(['In behandeling', 'Ontvangen', 'Afgehandeld'])
		await expect
			.poll(
				async () => {
					const rows = await listObjects(api, 'statusType', {
						caseType: id,
						_limit: 100,
					})
					return rows
						.map(
							(row: any) =>
								`${row.order} ${String(row.name).replace(`${RUN_PREFIX} `, '')}`,
						)
						.sort()
				},
				{ timeout: 30_000 },
			)
			.toEqual(['1 In behandeling', '2 Ontvangen', '3 Afgehandeld'])
		// THEN the moved status still has capacity 12 and its phase term.
		expect(await planningOf(status['In behandeling'])).toEqual(PLANNING)
	})
})
