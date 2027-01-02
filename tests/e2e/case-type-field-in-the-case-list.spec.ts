/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "In the list" switch of a case type's Fields table (case-types, dossiq#6402).
 *
 * An administrator ticks a field into the case list of one case type, on the
 * Fields tab's `case-type-fields-editor` (its `caseType` column carries a
 * toggle that PUTs /api/case-types/{id}/list-columns/{name}). The test checks
 * what the switch is for, not only the switch itself:
 *
 *  - the case type's `x-index.columns` become the shared columns followed by
 *    the field (a case type without columns of its own starts from them);
 *  - the Cases list narrowed to that case type shows the field as a column,
 *    with each case's answer read from the case's properties;
 *  - unticking takes it off the store and the list again.
 *
 * The scenario's last clause (a reader sees the switch read only) is not
 * asserted: see the note at the end of the test.
 *
 * Hermetic: the case type, its field and its cases carry the run prefix and are
 * removed afterwards. The simple profile is pinned for the run and put back.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openFieldsTab } from './helpers/field-form.ts'
import {
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASE_TYPE = `${RUN_PREFIX} Omgevingsvergunning lijst`
const FIELD = 'welstandsgebied'
const FIELD_TITLE = 'Welstandsgebied'
const SHARED = ['identifier', 'title', 'status', 'assignee', 'deadline']

let api: APIRequestContext
let token = ''
let profileBefore: 'full' | 'simple' = 'full'
let caseTypeId = ''

/**
 * The names in a column list, whether a column is a bare name or `{ key }`.
 *
 * @param columns The stored `x-index.columns`.
 * @return The names.
 */
function columnNames(columns: unknown): string[] {
	if (!Array.isArray(columns)) {
		return []
	}
	return columns.map((column: any) =>
		typeof column === 'string' ? column : String(column?.key ?? ''),
	)
}

/**
 * The case type's stored list columns.
 *
 * @return The names.
 */
async function storedColumns(): Promise<string[]> {
	const stored = await showObject(api, 'caseType', caseTypeId)
	return columnNames(stored['x-index']?.columns)
}

/**
 * The switch on the field's row in the Fields table.
 *
 * @param panel The Fields card.
 * @return The switch.
 */
function listSwitch(panel: Locator): Locator {
	return panel
		.getByRole('switch', { name: new RegExp(`${FIELD_TITLE}|${FIELD}`, 'i') })
		.first()
}

/**
 * Open the Cases list narrowed to the case type.
 *
 * @param page The page.
 * @return The list's table.
 */
async function openCaseList(page: Page): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases?caseType=${caseTypeId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByText(`${RUN_PREFIX} Dorpsstraat 12`)).toBeVisible({
		timeout: 30_000,
	})
	return page
		.locator('table')
		.filter({ hasText: `${RUN_PREFIX} Dorpsstraat 12` })
		.first()
}

test.describe('A field ticked into the case list of its case type', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		test.setTimeout(180_000)
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		profileBefore = await pinMenuStructure(api, token, 'simple')

		caseTypeId = objectId(
			await createObject(api, token, 'caseType', {
				title: CASE_TYPE,
				identifier: `${RUN_PREFIX.toLowerCase()}-field-in-list`,
				description:
					'Throwaway caseType for case-type-field-in-the-case-list.',
				isDraft: false,
			}),
		)
		const definition = objectId(
			await createObject(api, token, 'propertyDefinition', {
				name: FIELD,
				title: FIELD_TITLE,
				caseType: caseTypeId,
				propertyType: 'string',
			}),
		)
		for (const [street, area] of [
			['Dorpsstraat 12', 'Dorpskern'],
			['Havenweg 3', 'Havengebied'],
		]) {
			await seedCase(api, token, {
				title: `${RUN_PREFIX} ${street}`,
				caseType: caseTypeId,
				properties: [
					{ propertyDefinition: definition, name: FIELD, value: area },
				],
			})
		}
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token, [
			'propertyDefinition',
			...FIXTURE_SCHEMAS,
		])
		await api.dispose()
	})

	// @e2e case-types::an-admin-ticks-a-field-into-the-case-list-dossiq6402
	test('ticking In the list adds the field after the shared columns and to the Cases list; unticking takes it off', async ({
		page,
	}) => {
		// GIVEN a case type whose case list has no columns of its own.
		expect(await storedColumns()).toEqual([])

		const panel = await openFieldsTab(page, CASE_TYPE)
		const toggle = listSwitch(panel)
		await expect(toggle).toBeVisible({ timeout: 30_000 })
		await expect(toggle).not.toBeChecked()

		// WHEN the admin ticks In the list on Welstandsgebied
		const ticked = page.waitForResponse(
			(response) =>
				response.url().includes('/list-columns/')
				&& response.request().method() === 'PUT',
		)
		await toggle.click({ force: true })
		const tickResponse = await ticked
		expect(
			tickResponse.ok(),
			`the switch's write answered ${tickResponse.status()} ${await tickResponse.text()}`,
		).toBe(true)
		await expect(toggle).toBeChecked({ timeout: 30_000 })

		// THEN the list columns become the shared columns followed by the field.
		await expect
			.poll(storedColumns, { timeout: 30_000 })
			.toEqual([...SHARED, FIELD])

		// AND the Cases list narrowed to the case type shows a Welstandsgebied
		// column with each case's answer.
		let table = await openCaseList(page)
		await expect(
			table.getByRole('columnheader', { name: new RegExp(FIELD_TITLE, 'i') }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			table
				.getByRole('row')
				.filter({ hasText: `${RUN_PREFIX} Dorpsstraat 12` }),
		).toContainText('Dorpskern')
		await expect(
			table.getByRole('row').filter({ hasText: `${RUN_PREFIX} Havenweg 3` }),
		).toContainText('Havengebied')

		// AND unticking takes it off again, in the store and in the list.
		const again = await openFieldsTab(page, CASE_TYPE)
		const toggleAgain = listSwitch(again)
		await expect(toggleAgain).toBeChecked({ timeout: 30_000 })
		const unticked = page.waitForResponse(
			(response) =>
				response.url().includes('/list-columns/')
				&& response.request().method() === 'PUT',
		)
		await toggleAgain.click({ force: true })
		expect((await unticked).ok()).toBe(true)
		await expect(toggleAgain).not.toBeChecked({ timeout: 30_000 })
		await expect.poll(storedColumns, { timeout: 30_000 }).not.toContain(FIELD)
		table = await openCaseList(page)
		await expect(
			table.getByRole('columnheader', { name: new RegExp(FIELD_TITLE, 'i') }),
		).toHaveCount(0)

		// NOT ASSERTED HERE: "a reader who cannot edit the case type sees the
		// switch read only". The suite's ordinary account belongs to no
		// organisation, so multitenancy hides every case type from it and it
		// reaches a Not found page, not a read-only switch. That clause needs a
		// reader fixture with an organisation and read rights on case types.
		expect(await storedColumns()).not.toContain(FIELD)
	})
})
