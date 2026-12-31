/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A functional administrator creates a case type through the New case type
 * form on the Case types page (case-types CT-01a, CT-02a): the form saves it
 * as a draft, the register holds it with a generated identifier, and the list
 * marks it as a draft. Without a title the form refuses to create and says
 * so (CT-14e).
 *
 * The identifier is left EMPTY on purpose: CT-01a says it MUST be generated.
 * Until CaseTypeIdentifierListener a type created here had none at all, which
 * the catalogue, the version chain and the portal all key on.
 *
 * LOCALE
 * ------
 * Fields are found by `data-cn-field`, buttons by an accessible name matched in
 * English and Dutch.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const CASE_TYPES_URL = '/apps/dossiq/settings/case-types'

/** The title the administrator types; the identifier must come from it. */
const TITLE = `${RUN_PREFIX} Omgevingsvergunning`

let api: APIRequestContext
let token = ''

/**
 * The case types of this run with the given title, as stored.
 *
 * @param title The title.
 * @return The rows.
 */
async function storedWithTitle(title: string): Promise<any[]> {
	const rows = await listObjects(api, 'caseType', { _search: title, _limit: 50 })
	return rows.filter((row: any) => String(row.title) === title)
}

/**
 * Open the New case type form.
 *
 * @param page The Playwright page.
 * @return The dialog.
 */
async function openNewCaseType(page: Page) {
	await page.goto(CASE_TYPES_URL, { timeout: 60_000 })
	await dismissSupportDialog(page)
	await page
		.getByRole('button', {
			name: /^(New case type|Nieuw zaaktype|Add case type|Zaaktype toevoegen)$/i,
		})
		.first()
		.click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-testid-modal="cn-form-dialog"]') })
	await expect(dialog).toBeVisible({ timeout: 20_000 })
	return dialog
}

test.describe('Creating a case type', () => {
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
		for (const row of await storedWithTitle(TITLE)) {
			trackCreatedObject('caseType', objectId(row))
		}
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-01a-create-a-case-type
	// @e2e case-types::ct-02a-new-case-type-defaults-to-draft
	test('the New case type form stores a draft with an identifier made from the title, and the list marks it Draft', async ({
		page,
	}) => {
		const dialog = await openNewCaseType(page)
		const field = (key: string) => dialog.locator(`[data-cn-field="${key}"]`)

		await field('title').locator('input').fill(TITLE)
		await field('purpose').locator('textarea').fill('Beoordelen bouwplannen')
		await field('trigger')
			.locator('textarea, input')
			.first()
			.fill('Aanvraag van burger/bedrijf')
		// 56 days, in the duration field's own unit select.
		await field('processingDeadline').locator('input[type="number"]').fill('56')
		await expect(
			field('processingDeadline').locator('.vs__selected'),
		).toHaveText(/^\s*(days|dagen)\s*$/)
		await field('validFrom').locator('input[type="date"]').fill('2026-01-01')
		await field('responsibleUnit').locator('.vs__dropdown-toggle').click()
		await page.getByRole('option').first().click()
		// Left empty: the system must generate it.
		await expect(field('identifier').locator('input')).toHaveValue('')

		// The draft switch starts on, and the form says what Create does.
		await expect(field('isDraft').locator('input')).toBeChecked()
		await page
			.getByRole('button', {
				name: /^\s*(Create as draft|Als concept aanmaken)\s*$/,
			})
			.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		// In the register: one object, a draft, the deadline as typed, and an
		// identifier made from the title.
		await expect
			.poll(async () => (await storedWithTitle(TITLE)).length, {
				timeout: 30_000,
			})
			.toBe(1)
		const [stored] = await storedWithTitle(TITLE)
		expect(stored.isDraft).toBe(true)
		expect(stored.processingDeadline).toBe('P56D')
		expect(stored.purpose).toBe('Beoordelen bouwplannen')
		expect(String(stored.validFrom)).toMatch(/^2026-01-01/)
		const slug = TITLE.toLowerCase()
			.replace(/[^a-z0-9]+/g, '-')
			.replace(/^-|-$/g, '')
		expect(stored.identifier).toBe(slug)

		// In the list: under Draft and not under Published, and its Status
		// cell reads Draft (case-types CT-01e).
		await page.goto(CASE_TYPES_URL, { timeout: 60_000 })
		await dismissSupportDialog(page)
		const search = page.getByPlaceholder(
			/^(Search in this list|Zoeken in deze lijst|Search a case type|Zoek een zaaktype)/,
		)
		const row = page.getByTestId('cn-object-row').filter({ hasText: TITLE })
		const chip = (name: RegExp) => page.getByRole('button', { name }).first()

		await chip(/^(Draft|Concept)\s*\d+/).click()
		await search.first().fill(TITLE)
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		const column = await page
			.locator('thead th')
			.evaluateAll((cells) =>
				cells.findIndex((cell) =>
					/^Status/i.test((cell.textContent || '').trim()),
				),
			)
		expect(column, 'the list has a Status column').toBeGreaterThan(0)
		await expect(row.locator('td').nth(column)).toHaveText(
			/^\s*(Draft|Concept)\s*$/,
		)

		await chip(/^(Published|Gepubliceerd)\s*\d+/).click()
		await expect(row).toHaveCount(0, { timeout: 30_000 })
	})

	// @e2e case-types::ct-14e-required-fields-for-case-type
	test('without a title the form refuses to create and names the title; filling the title in lets it create', async ({
		page,
	}) => {
		const dialog = await openNewCaseType(page)
		const field = (key: string) => dialog.locator(`[data-cn-field="${key}"]`)
		const create = page.getByRole('button', {
			name: /^\s*(Create as draft|Als concept aanmaken)\s*$/,
		})
		const missing = dialog.getByText(/^(Fill in|Vul in):/)

		// Everything the form asks for, except the title.
		await field('purpose').locator('textarea').fill('Beoordelen bouwplannen')
		await field('processingDeadline').locator('input[type="number"]').fill('56')
		await field('responsibleUnit').locator('.vs__dropdown-toggle').click()
		await page.getByRole('option').first().click()

		// Refused, and the one thing named is the title.
		await expect(create).toBeDisabled()
		await expect(missing).toHaveText(/^(Fill in|Vul in):\s*(Title|Titel)\s*$/)

		// With the title typed the refusal goes and Create stores the draft,
		// trigger, subject, origin and confidentiality still empty.
		const title = `${TITLE} zonder onderwerp`
		await field('title').locator('input').fill(title)
		await expect(missing).toHaveCount(0)
		await expect(create).toBeEnabled()
		await create.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		await expect
			.poll(async () => (await storedWithTitle(title)).length, {
				timeout: 30_000,
			})
			.toBe(1)
		const [stored] = await storedWithTitle(title)
		trackCreatedObject('caseType', objectId(stored))
		expect(stored.isDraft).toBe(true)
		expect(String(stored.subject ?? '')).toBe('')
	})
})
