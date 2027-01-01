/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type's confidentiality and its role types' generic roles, set in
 * their Edit dialogs (case-types CT-12a, CT-12b, CT-12c, CT-08b).
 *
 * - CT-12b: the case type's Confidentiality select offers the eight levels,
 *   least restrictive first, by name (Public ... Top secret). They are stored
 *   as the ZGW vertrouwelijkheidaanduiding codes (openbaar ... zeer_geheim).
 *   The case type's create and edit forms showed those raw codes while the
 *   case's own form named them; both case type forms now carry the case
 *   form's labels.
 * - CT-12a: the administrator picks Internal and saves; the stored case type
 *   carries "intern", and a case opened afterwards without a level of its own
 *   is stored as "intern" (CaseOpeningDefaultsListener) and its Edit dialog
 *   starts on Internal.
 * - CT-12c: on that case the handler picks Confidential in the case's Edit
 *   dialog; the case stores "vertrouwelijk" and its audit trail records the
 *   field going from intern to vertrouwelijk.
 * - CT-08b: a role type's Generic role select offers initiator, handler,
 *   advisor, decision_maker, stakeholder, coordinator, contact and
 *   co_initiator; the one picked is stored. That select shows the codes.
 *
 * Hermetic: every object carries the run prefix and is removed afterwards.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseSidebar } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const ADMIN = process.env.ADMIN_USER ?? 'admin'

/** The eight levels as the forms name them, least restrictive first. */
const LEVELS = [
	'Public',
	'Restricted public',
	'Internal',
	'Case confidential',
	'Confidential',
	'Classified confidential',
	'Secret',
	'Top secret',
]

/** The generic roles CT-08b names. */
const GENERIC_ROLES = [
	'initiator',
	'handler',
	'advisor',
	'decision_maker',
	'stakeholder',
	'coordinator',
	'contact',
	'co_initiator',
]

let api: APIRequestContext
let token = ''
let caseTypeId = ''
let caseId = ''

/**
 * Open a record's page and its Edit dialog.
 *
 * @param page  The page.
 * @param path  The page's path.
 * @param field A field the dialog must hold.
 * @return The dialog.
 */
async function openEdit(page: Page, path: string, field: string): Promise<Locator> {
	await page.goto(path, PAGE_LOAD)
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
 * Open a select of a dialog and read its options.
 *
 * @param page   The page.
 * @param dialog The dialog.
 * @param field  The field key.
 * @return The options, as drawn.
 */
async function options(
	page: Page,
	dialog: Locator,
	field: string,
): Promise<string[]> {
	await dialog.locator(`[data-cn-field="${field}"] .vs__dropdown-toggle`).click()
	const list = page.getByRole('option')
	await expect(list.first()).toBeVisible({ timeout: 15_000 })

	return (await list.allInnerTexts()).map((text) => text.trim())
}

/**
 * Save a dialog and wait for it to close.
 *
 * @param dialog The dialog.
 */
async function save(dialog: Locator): Promise<void> {
	await dialog.getByRole('button', { name: /^\s*(Save|Opslaan)\s*$/ }).click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	caseTypeId = (await seedStateMachine(api, token)).caseTypeId
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe
	.serial('REQ-CT-12 / REQ-CT-08: confidentiality and generic roles in the Edit dialogs', () => {
	test.setTimeout(240_000)

	// @e2e case-types::ct-12b-confidentiality-level-options
	test('the case type offers the eight confidentiality levels, least restrictive first', async ({
		page,
	}) => {
		const dialog = await openEdit(
			page,
			`/apps/dossiq/settings/case-types/${caseTypeId}`,
			'confidentiality',
		)
		expect(await options(page, dialog, 'confidentiality')).toEqual(LEVELS)
	})

	// @e2e case-types::ct-12a-set-confidentiality-default
	test('a case type set to Internal opens its new cases as intern', async ({
		page,
	}) => {
		const dialog = await openEdit(
			page,
			`/apps/dossiq/settings/case-types/${caseTypeId}`,
			'confidentiality',
		)
		await options(page, dialog, 'confidentiality')
		await page.getByRole('option', { name: /^\s*Internal\s*$/ }).click()
		await save(dialog)
		await expect
			.poll(
				async () =>
					(await showObject(api, 'caseType', caseTypeId)).confidentiality,
				{ timeout: 30_000 },
			)
			.toBe('intern')

		// A case opened without a level of its own takes the type's.
		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Vertrouwelijkheid`,
				caseType: caseTypeId,
				description: 'Seeded for the case type confidentiality e2e.',
			}),
		)
		expect((await showObject(api, 'case', caseId)).confidentiality).toBe(
			'intern',
		)
	})

	// @e2e case-types::ct-12c-overriding-confidentiality-on-a-case
	test('the handler raises that case to vertrouwelijk and the audit trail records it', async ({
		page,
	}) => {
		test.skip(caseId === '', 'needs the case CT-12a opened')
		const dialog = await openEdit(
			page,
			`/apps/dossiq/cases/${caseId}`,
			'confidentiality',
		)
		// The case's own select starts on the level it inherited.
		await expect(
			dialog.locator('[data-cn-field="confidentiality"] .vs__selected'),
		).toHaveText(/^\s*Internal\s*$/)
		expect(await options(page, dialog, 'confidentiality')).toEqual(LEVELS)
		await page.getByRole('option', { name: /^\s*Confidential\s*$/ }).click()
		await save(dialog)
		await expect
			.poll(
				async () => (await showObject(api, 'case', caseId)).confidentiality,
				{ timeout: 30_000 },
			)
			.toBe('vertrouwelijk')

		// The trail: an update by the handler naming the field, old and new.
		await page.reload(PAGE_LOAD)
		await dismissSupportDialog(page)
		const sidebar = await openCaseSidebar(page)
		await sidebar.getByRole('combobox', { name: 'Action' }).click()
		await page.getByRole('option', { name: 'update', exact: true }).click()
		await page.keyboard.press('Escape')
		const entry = sidebar
			.getByRole('listitem')
			.filter({ has: page.getByRole('link') })
			.filter({ hasText: ADMIN })
			.first()
		await expect(entry).toContainText('update', PAGE_LOAD)
		await entry.getByRole('link').click()
		const detail = page.locator('.app-sidebar')
		await expect(detail.getByText('Changes', { exact: true })).toBeVisible(
			PAGE_LOAD,
		)
		await expect
			.poll(
				async () => (await detail.innerText()).replace(/\s+/g, ' '),
				PAGE_LOAD,
			)
			.toContain('confidentiality intern → vertrouwelijk')
	})

	// @e2e case-types::ct-08b-generic-role-options
	test('a role type offers the generic roles and stores the one picked', async ({
		page,
	}) => {
		const roleTypeId = trackCreatedObject(
			'roleType',
			objectId(
				await createObject(api, token, 'roleType', {
					name: `${RUN_PREFIX} Adviseur`,
					caseType: caseTypeId,
					genericRole: 'advisor',
				}),
			),
		)
		const dialog = await openEdit(
			page,
			`/apps/dossiq/settings/role-types/${roleTypeId}`,
			'genericRole',
		)
		const offered = await options(page, dialog, 'genericRole')
		for (const role of GENERIC_ROLES) {
			expect(offered, `${role} is offered`).toContain(role)
		}
		await page.getByRole('option', { name: /^\s*decision_maker\s*$/ }).click()
		await save(dialog)
		await expect
			.poll(
				async () =>
					(await showObject(api, 'roleType', roleTypeId)).genericRole,
				{ timeout: 30_000 },
			)
			.toBe('decision_maker')
	})
})
