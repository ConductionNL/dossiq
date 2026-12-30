/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An administrator creates and versions a term definition on the Advanced tab
 * (termijn-verification-admin, REQ-TERM-ADMIN-001 "Admin creates and versions
 * a TermijnDefinitie"): New term definition stores a first version from
 * tomorrow, and New version on a row closes that row today and stores the
 * next version from tomorrow, numbered one higher, keeping the settings the
 * form does not show.
 *
 * Both broke silently before: the editor read and wrote its own field names
 * (case_type, basis, duurDagen) where the schema reads caseType, legalBasis
 * and standardDurationDays, so a new definition was refused for a missing
 * case type and New version opened an empty form; and the schema had no
 * version property, so every row read v1.
 *
 * 🔴 ROWS ARE FOUND BY WHAT ONLY THIS RUN WROTE: a case type slug of its own.
 * Dates are the UTC calendar dates the tab dates a version by.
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
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { openAdminTab } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''

/** Today and tomorrow as the tab dates a version: UTC calendar dates. */
const NOW = Date.now()
const TODAY = new Date(NOW).toISOString().slice(0, 10)
const TOMORROW = new Date(NOW + 24 * 60 * 60 * 1000).toISOString().slice(0, 10)

/**
 * The cells of a table row as trimmed texts.
 *
 * @param row The row.
 * @return The texts.
 */
async function cells(row: Locator): Promise<string[]> {
	return (await row.locator('td').allInnerTexts()).map((text) => text.trim())
}

/**
 * The full term definitions table on the Advanced tab.
 *
 * @param page The page.
 * @return The section.
 */
async function openTermTable(page: Page): Promise<Locator> {
	await openAdminTab(page, /^(Advanced|Geavanceerd)/)
	const section = page.locator('#section-term-definitions-all')
	await section.scrollIntoViewIfNeeded()
	return section
}

/**
 * The stored definitions of one case type, oldest version first, tracked for teardown.
 *
 * @param slug The case type slug.
 * @return The rows.
 */
async function storedVersions(slug: string): Promise<any[]> {
	const rows = (
		await listObjects(api, 'deadlineDefinition', { caseType: slug })
	).filter((row) => row.caseType === slug)
	rows.forEach((row) => trackCreatedObject('deadlineDefinition', objectId(row)))
	return rows.sort((a, b) => Number(a.version || 1) - Number(b.version || 1))
}

test.describe('An administrator creates and versions a term definition', () => {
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
		await cleanupRunObjects(api, token, ['deadlineDefinition'])
		await api.dispose()
	})

	// @e2e termijn-verification-admin::admin-creates-and-versions-a-termijndefinitie
	test('New term definition stores a first version from tomorrow, listed with case type, basis, duration and validity', async ({
		page,
	}) => {
		const slug = `${RUN_PREFIX.toLowerCase()}-bezwaar`
		const section = await openTermTable(page)
		await section.getByRole('button', { name: 'New term definition' }).click()

		const dialog = page.getByRole('dialog', { name: 'New term definition' })
		await expect(dialog).toBeVisible()
		const caseType = dialog.locator('#td-zaaktype input')
		await caseType.fill(slug)
		await caseType.press('Enter')
		await dialog.locator('#td-grondslag').fill('Awb 7:10')
		await dialog.locator('#td-duur').fill('42')
		await dialog.getByRole('button', { name: 'Save new version' }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		const row = section
			.getByTestId('deadline-definitions-table')
			.locator('tbody tr')
			.filter({ has: page.locator('td', { hasText: slug }) })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		expect(await cells(row)).toEqual([
			slug,
			'Awb 7:10',
			'42 days',
			'v1',
			'Calendar days',
			'Moves off a closed day',
			`${TOMORROW} → ∞`,
			'Inactive',
			'New version',
		])

		const [stored] = await storedVersions(slug)
		expect(stored).toMatchObject({
			caseType: slug,
			legalBasis: 'Awb 7:10',
			standardDurationDays: 42,
			validFrom: TOMORROW,
			version: 1,
		})
	})

	// @e2e termijn-verification-admin::admin-creates-and-versions-a-termijndefinitie
	test('New version closes the row today and stores the next version from tomorrow, keeping what the form does not show', async ({
		page,
	}) => {
		const slug = `${RUN_PREFIX.toLowerCase()}-omgevingsvergunning`
		await createObject(api, token, 'deadlineDefinition', {
			caseType: slug,
			legalBasis: 'Awb 4:13',
			standardDurationWeeks: 8,
			countingMode: 'workingDays',
			rollToWorkingDay: true,
			countExtensions: 2,
			validFrom: '2026-01-01',
			version: 1,
		})

		const section = await openTermTable(page)
		const table = section.getByTestId('deadline-definitions-table')
		const ours = table
			.locator('tbody tr')
			.filter({ has: page.locator('td', { hasText: slug }) })
		await expect(ours).toHaveCount(1, { timeout: 30_000 })
		await ours.getByRole('button', { name: 'New version' }).click()

		// The form opens filled from the version it replaces.
		const dialog = page.getByRole('dialog', { name: `New version of ${slug}` })
		await expect(dialog).toBeVisible()
		await expect(dialog.locator('#td-grondslag')).toHaveValue('Awb 4:13')
		await expect(dialog.locator('#td-duur')).toHaveValue('56')
		await dialog.locator('#td-grondslag').fill('Awb 4:13 lid 2')
		await dialog.locator('#td-duur').fill('70')
		await dialog.getByRole('button', { name: 'Save new version' }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect(ours).toHaveCount(2, { timeout: 30_000 })
		const v1 = ours.filter({ has: page.locator('td', { hasText: /^v1$/ }) })
		const v2 = ours.filter({ has: page.locator('td', { hasText: /^v2$/ }) })
		expect(await cells(v1)).toEqual([
			slug,
			'Awb 4:13',
			'8 weeks',
			'v1',
			'Working days',
			'Moves off a closed day',
			`2026-01-01 → ${TODAY}`,
			'Active',
			'New version',
		])
		expect(await cells(v2)).toEqual([
			slug,
			'Awb 4:13 lid 2',
			'70 days',
			'v2',
			'Working days',
			'Moves off a closed day',
			`${TOMORROW} → ∞`,
			'Inactive',
			'New version',
		])

		const [first, second] = await storedVersions(slug)
		expect(first).toMatchObject({
			version: 1,
			validFrom: '2026-01-01',
			validUntil: TODAY,
			standardDurationWeeks: 8,
		})
		expect(second).toMatchObject({
			version: 2,
			caseType: slug,
			legalBasis: 'Awb 4:13 lid 2',
			standardDurationDays: 70,
			countingMode: 'workingDays',
			rollToWorkingDay: true,
			countExtensions: 2,
			validFrom: TOMORROW,
		})
		expect(second.standardDurationWeeks ?? null).toBeNull()
		expect(second.validUntil ?? null).toBeNull()
	})
})
