/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type's result and role types, edited on their own pages.
 *
 * A result type and a role type have no editor on the case type page; each
 * row opens its own page (src/manifest.d/68-case-type-parts.json) and is
 * edited there with the generic Edit dialog. This spec drives that dialog:
 *
 * - CT-07b: a result type kept for P20Y is changed to P25Y; the page and the
 *   stored record read P25Y and nothing else about it changed.
 * - CT-08d: the role type "Technisch adviseur" (advisor) is renamed to
 *   "Externe adviseur"; the page heading and the stored record carry the new
 *   name and the generic role is untouched.
 *
 * Hermetic: every object carries the run prefix and is removed afterwards.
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
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let caseTypeId = ''

/**
 * Open a part's page and its Edit dialog.
 *
 * @param page  The Playwright page.
 * @param route The part's route, for example `result-types`.
 * @param id    The part's id.
 * @param field A field the dialog must hold.
 * @return The dialog.
 */
async function openEdit(
	page: Page,
	route: string,
	id: string,
	field: string,
): Promise<Locator> {
	await page.goto(`/apps/dossiq/settings/${route}/${id}`, { timeout: 60_000 })
	await dismissSupportDialog(page)
	await page
		.getByRole('button', { name: /^\s*(Edit|Bewerken)\s*$/ })
		.first()
		.click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator(`[data-cn-field="${field}"]`) })
	await expect(dialog).toBeVisible({ timeout: 20_000 })

	return dialog
}

/**
 * Save the dialog and wait for it to close.
 *
 * @param dialog The dialog.
 */
async function save(dialog: Locator): Promise<void> {
	await dialog.getByRole('button', { name: /^\s*(Save|Opslaan)\s*$/ }).click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })
}

test.describe("A case type's result and role types, edited on their own pages", () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		caseTypeId = trackCreatedObject(
			'caseType',
			objectId(
				await createObject(api, token, 'caseType', {
					title: `${RUN_PREFIX} Omgevingsvergunning onderdelen`,
					identifier: `${RUN_PREFIX.toLowerCase()}-parts`,
					description: 'Throwaway caseType for case-type-parts-edit.',
					isDraft: true,
				}),
			),
		)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-07b-edit-a-result-type
	test('a result type kept for P20Y is changed to P25Y in its Edit dialog', async ({
		page,
	}) => {
		const resultId = trackCreatedObject(
			'resultType',
			objectId(
				await createObject(api, token, 'resultType', {
					name: `${RUN_PREFIX} Vergunning verleend`,
					caseType: caseTypeId,
					archivalAction: 'bewaren',
					archivalPeriod: 'P20Y',
				}),
			),
		)

		const dialog = await openEdit(
			page,
			'result-types',
			resultId,
			'archivalPeriod',
		)
		const period = dialog
			.locator('[data-cn-field="archivalPeriod"]')
			.locator('input')
			.first()
		await expect(period).toHaveValue('P20Y')
		await period.fill('P25Y')
		await save(dialog)

		// THEN the result type is updated: on its page and in the register.
		await expect(
			page
				.locator('main, #content-vue')
				.getByText('P25Y', { exact: true })
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await expect
			.poll(
				async () =>
					(await showObject(api, 'resultType', resultId)).archivalPeriod,
				{ timeout: 30_000 },
			)
			.toBe('P25Y')
		const stored = await showObject(api, 'resultType', resultId)
		expect(stored.name).toBe(`${RUN_PREFIX} Vergunning verleend`)
		expect(stored.archivalAction).toBe('bewaren')
		expect(stored.caseType).toBe(caseTypeId)

		// The dialog reads the stored value back.
		const again = await openEdit(
			page,
			'result-types',
			resultId,
			'archivalPeriod',
		)
		await expect(
			again
				.locator('[data-cn-field="archivalPeriod"]')
				.locator('input')
				.first(),
		).toHaveValue('P25Y')
	})

	// @e2e case-types::ct-08d-edit-a-role-type
	test('the role type "Technisch adviseur" is renamed to "Externe adviseur" and keeps its generic role', async ({
		page,
	}) => {
		const roleTypeId = trackCreatedObject(
			'roleType',
			objectId(
				await createObject(api, token, 'roleType', {
					name: `${RUN_PREFIX} Technisch adviseur`,
					caseType: caseTypeId,
					genericRole: 'advisor',
				}),
			),
		)

		const dialog = await openEdit(page, 'role-types', roleTypeId, 'name')
		const name = dialog
			.locator('[data-cn-field="name"]')
			.locator('input')
			.first()
		await expect(name).toHaveValue(`${RUN_PREFIX} Technisch adviseur`)
		await name.fill(`${RUN_PREFIX} Externe adviseur`)
		await save(dialog)

		// THEN the name is updated: the page reads it and the register stores it.
		await expect(
			page
				.getByRole('heading', { name: `${RUN_PREFIX} Externe adviseur` })
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await expect
			.poll(async () => (await showObject(api, 'roleType', roleTypeId)).name, {
				timeout: 30_000,
			})
			.toBe(`${RUN_PREFIX} Externe adviseur`)
		expect((await showObject(api, 'roleType', roleTypeId)).genericRole).toBe(
			'advisor',
		)
		await expect(
			page.getByText(`${RUN_PREFIX} Technisch adviseur`, { exact: true }),
		).toHaveCount(0)
	})
})
