/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CT-13: the admin marks the default case type from the case type list's
 * Edit form, the list carries a star on that row, New case pre-selects it,
 * marking another moves the star, and a draft is refused.
 *
 * Everything the admin does goes through the browser; the API only seeds the
 * case types (two published, one draft) and gives the instance its previous
 * default back in afterAll, because marking a case type the default unmarks
 * every other one (CaseTypeDefaultKeeper).
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let previousDefaults: string[] = []
let first = { id: '', title: '' }
let second = { id: '', title: '' }
let draft = { id: '', title: '' }

/**
 * The fields the Edit form requires before it saves. Seeded so the form
 * opens complete and the admin's one act is the default switch.
 */
const COMPLETE = {
	processingDeadline: 'P8W',
	purpose: 'Throwaway case type for the default-mark e2e.',
	responsibleUnit: 'Team Vergunningen',
}

/**
 * Open the case type list.
 *
 * @param page The page under test.
 */
async function gotoCaseTypes(page: Page): Promise<void> {
	await page.goto('/index.php/apps/dossiq/settings/case-types', PAGE_LOAD)
	await dismissSupportDialog(page)
}

/**
 * The list row of one case type.
 *
 * @param page  The page under test.
 * @param title The case type's title.
 * @return The row.
 */
function rowOf(page: Page, title: string): Locator {
	return page.locator('tbody tr').filter({ hasText: title })
}

/**
 * Open the Edit form of one case type from its row menu, tick
 * "Default case type" and save.
 *
 * @param page  The page under test.
 * @param title The case type's title.
 * @return The Edit dialog (still open when the save was refused).
 */
async function markDefault(page: Page, title: string): Promise<Locator> {
	const row = rowOf(page, title)
	await expect(row).toBeVisible({ timeout: 30_000 })
	await row.locator('button').last().click()
	const menu = page.locator('[role="menu"]').last()
	await expect(menu).toBeVisible({ timeout: 10_000 })
	await menu.getByText('Edit', { exact: true }).click()

	const form = page.getByRole('dialog').filter({ hasText: 'Edit Case type' })
	await expect(form).toBeVisible({ timeout: 20_000 })
	const box = form.getByRole('switch', { name: 'Default case type' })
	await expect(box).not.toBeChecked()
	// The NcCheckboxRadioSwitch input is visually hidden under its label.
	await box.check({ force: true })
	await expect(box).toBeChecked()
	await form.getByRole('button', { name: /^(Save|Update)$/ }).click()
	return form
}

/**
 * The star the list draws on the default case type's row.
 *
 * @param page  The page under test.
 * @param title The case type's title.
 * @return The indicator.
 */
function starOf(page: Page, title: string): Locator {
	return rowOf(page, title).getByTestId('cn-row-indicator-default')
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(240_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	const marked = await api.get(
		`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?isDefault=true&_limit=50`,
		{ headers: { 'OCS-APIRequest': 'true' } },
	)
	previousDefaults = ((await marked.json()).results ?? [])
		.filter((row: Record<string, unknown>) => row.isDefault === true)
		.map((row: Record<string, unknown>) => objectId(row))

	const a = await seedStateMachine(api, token)
	first = { id: a.caseTypeId, title: a.caseTypeTitle }
	await updateObject(api, token, 'caseType', first.id, COMPLETE)
	const b = await seedStateMachine(api, token)
	second = { id: b.caseTypeId, title: b.caseTypeTitle }
	await updateObject(api, token, 'caseType', second.id, COMPLETE)
	const title = `${RUN_PREFIX} Bezwaarschrift concept`
	const c = await createObject(api, token, 'caseType', {
		title,
		identifier: `${RUN_PREFIX.toLowerCase()}-bezwaar-concept`,
		description: 'Throwaway draft case type for the default-mark e2e.',
		isDraft: true,
		...COMPLETE,
	})
	draft = { id: objectId(c), title }
})

test.afterAll(async () => {
	// Give the mark back before the run's case types go. With no default
	// before the run, take it off this run's own: a default case type is not
	// removed.
	for (const id of previousDefaults) {
		await updateObject(api, token, 'caseType', id, { isDefault: true })
	}
	if (previousDefaults.length === 0) {
		for (const id of [first.id, second.id].filter(Boolean)) {
			await updateObject(api, token, 'caseType', id, { isDefault: false })
		}
	}
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe.serial('REQ-CT-13: the default case type', () => {
	test.setTimeout(180_000)

	// @e2e case-types::ct-13a-set-default-case-type
	test('marking a case type the default stars it in the list and New case pre-selects it', async ({
		page,
	}) => {
		await gotoCaseTypes(page)
		await expect(starOf(page, first.title)).toHaveCount(0)

		const form = await markDefault(page, first.title)
		await expect(form).toHaveCount(0, { timeout: 20_000 })

		await gotoCaseTypes(page)
		await expect(starOf(page, first.title)).toBeVisible({ timeout: 30_000 })
		await expect(starOf(page, first.title)).toHaveAttribute(
			'title',
			'Default case type',
		)
		await expect(starOf(page, second.title)).toHaveCount(0)

		await page.goto('/index.php/apps/dossiq/', PAGE_LOAD)
		await dismissSupportDialog(page)
		await page.getByTestId('cn-action-new-case').click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.locator('[data-testid-modal="cn-form-dialog"]') })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await expect(dialog.locator('.vs__selected').first()).toHaveText(
			first.title,
			{ timeout: 20_000 },
		)
	})

	// @e2e case-types::ct-13c-change-default-case-type
	test('marking another case type moves the star: one default at a time', async ({
		page,
	}) => {
		await gotoCaseTypes(page)
		await expect(starOf(page, first.title)).toBeVisible({ timeout: 30_000 })

		const form = await markDefault(page, second.title)
		await expect(form).toHaveCount(0, { timeout: 20_000 })

		await gotoCaseTypes(page)
		await expect(starOf(page, second.title)).toBeVisible({ timeout: 30_000 })
		await expect(starOf(page, first.title)).toHaveCount(0)
		await expect(page.getByTestId('cn-row-indicator-default')).toHaveCount(1)
	})

	// @e2e case-types::ct-13b-only-published-case-types-can-be-default
	test('a draft case type cannot be marked the default', async ({ page }) => {
		await gotoCaseTypes(page)
		const form = await markDefault(page, draft.title)

		await expect(
			form.getByText('Only published case types can be set as default'),
		).toBeVisible({ timeout: 20_000 })
		await form.getByRole('button', { name: 'Cancel' }).click()
		await expect(form).toHaveCount(0, { timeout: 10_000 })

		await gotoCaseTypes(page)
		await expect(rowOf(page, draft.title)).toBeVisible({ timeout: 30_000 })
		await expect(starOf(page, draft.title)).toHaveCount(0)
		await expect(starOf(page, second.title)).toBeVisible()
		expect((await showObject(api, 'caseType', draft.id)).isDefault).not.toBe(
			true,
		)
	})
})
