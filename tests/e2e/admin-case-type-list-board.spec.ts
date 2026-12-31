/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Case types list as the board DqCaseTypes draws it (admin-settings
 * REQ "Case Type List View" and "A new case starts with no case type chosen").
 *
 * WHAT IS ASSERTED, AND WHY THIS WAY
 * ----------------------------------
 * - Four case types are seeded through the object API, each title carrying
 *   RUN_PREFIX: three published, one draft, one of them with a running case
 *   and an extension period. The list is searched for RUN_PREFIX, so the rows
 *   read are exactly the seeded ones whatever else the instance holds.
 * - Every cell is read under its column header, found by name, so a column
 *   that moves or is renamed fails the test rather than reading its neighbour.
 * - The quick filters are read for their counts, and the counts are checked
 *   against what clicking each lens actually lists for the seeded rows.
 * - No default: the seeded rows carry no default indicator and their row
 *   menu offers no action that sets one.
 *
 * Controls are found by role and accessible name in English and Dutch.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const CASE_TYPES_URL = '/apps/dossiq/settings/case-types'

let api: APIRequestContext
let token = ''

type Seeded = { id: string; title: string }

const seeded: Record<'permit' | 'grant' | 'complaint' | 'objection', Seeded> = {
	permit: { id: '', title: `${RUN_PREFIX} Omgevingsvergunning` },
	grant: { id: '', title: `${RUN_PREFIX} Subsidieaanvraag` },
	complaint: { id: '', title: `${RUN_PREFIX} Klacht behandeling` },
	objection: { id: '', title: `${RUN_PREFIX} Bezwaarschrift` },
}

/**
 * Seed one case type with one status, so it can carry a case.
 *
 * @param key    Which seeded type.
 * @param fields The case type's own fields.
 * @return The status id.
 */
async function seedType(
	key: keyof typeof seeded,
	fields: Record<string, unknown>,
): Promise<string> {
	const row = await createObject(api, token, 'caseType', {
		title: seeded[key].title,
		identifier: `${RUN_PREFIX.toLowerCase()}-${key}`,
		...fields,
	})
	const id = trackCreatedObject('caseType', objectId(row))
	seeded[key].id = id
	const status = await createObject(api, token, 'statusType', {
		name: `${RUN_PREFIX} Ontvangen ${key}`,
		caseType: id,
		order: 1,
		isFinal: false,
	})
	const statusId = trackCreatedObject('statusType', objectId(status))
	await updateObject(api, token, 'caseType', id, { initialStatus: statusId })
	return statusId
}

/**
 * Open the Case types list on the All lens, searched for this run.
 *
 * @param page The Playwright page.
 */
async function openList(page: Page): Promise<void> {
	await page.goto(CASE_TYPES_URL, { timeout: 60_000 })
	await dismissSupportDialog(page)
	await lens(page, /^(All|Alles|Alle)\s+\d+/).click()
	await page
		.getByPlaceholder(
			/^(Search in this list|Zoeken in deze lijst|Search a case type|Zoek een zaaktype)/,
		)
		.first()
		.fill(RUN_PREFIX)
}

/**
 * One quick filter button, by its label and count.
 *
 * @param page  The Playwright page.
 * @param label The button's accessible name.
 * @return The button.
 */
function lens(page: Page, label: RegExp): Locator {
	return page
		.getByRole('group', { name: /^(Quick filters|Snelfilters)$/ })
		.getByRole('button', { name: label })
		.first()
}

/**
 * The count a quick filter carries.
 *
 * @param page The Playwright page.
 * @param word The lens's label, English or Dutch.
 * @return The count.
 */
async function lensCount(page: Page, word: RegExp): Promise<number> {
	const text = (await lens(page, word).innerText()).replace(/\s+/g, ' ').trim()
	const match = text.match(/(\d+)\s*$/)
	expect(match, `the lens "${text}" carries a count`).not.toBeNull()
	return Number(match?.[1])
}

/**
 * One seeded row of the list.
 *
 * @param page  The Playwright page.
 * @param title The case type title.
 * @return The row.
 */
function rowOf(page: Page, title: string): Locator {
	return page.getByTestId('cn-object-row').filter({ hasText: title })
}

/**
 * The text of one row's cell under the header that matches.
 *
 * @param page   The Playwright page.
 * @param row    The row.
 * @param header The header's name.
 * @return The cell text.
 */
async function cellUnder(page: Page, row: Locator, header: RegExp): Promise<string> {
	const names = await page.locator('thead th').allInnerTexts()
	const index = names.findIndex((name) =>
		header.test(name.replace(/\s+/g, ' ').trim()),
	)
	expect(
		index,
		`a column headed ${header} is drawn (got ${names.map((n) => n.trim()).join(' | ')})`,
	).toBeGreaterThanOrEqual(0)
	return (await row.locator('td').nth(index).innerText())
		.replace(/\s+/g, ' ')
		.trim()
}

test.describe('The Case types list draws the board DqCaseTypes', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		test.setTimeout(240_000)
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		await seedType('permit', {
			isDraft: false,
			processingDeadline: 'P56D',
			extensionAllowed: true,
			extensionPeriod: 'P6W',
			validFrom: '2026-01-01',
			validUntil: '2027-12-31',
		})
		await seedType('grant', {
			isDraft: false,
			processingDeadline: 'P42D',
			validFrom: '2026-01-01',
		})
		await seedType('complaint', {
			isDraft: false,
			processingDeadline: 'P28D',
			validFrom: '2026-01-01',
		})
		await seedType('objection', { isDraft: true, processingDeadline: 'P84D' })

		const running = await seedCase(api, token, {
			title: `${RUN_PREFIX} Dakkapel Lindelaan 4`,
			caseType: seeded.permit.id,
		})
		trackCreatedObject('case', objectId(running))
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e admin-settings::list-all-case-types
	test("all four seeded types are listed under the board's columns, with origin, running cases, lead time with extension, and status", async ({
		page,
	}) => {
		await openList(page)
		for (const type of Object.values(seeded)) {
			await expect(
				rowOf(page, type.title),
				`${type.title} is listed once`,
			).toHaveCount(1, { timeout: 30_000 })
		}

		// The board's columns: Zaaktype, Domein, Doorlooptijd, Versie, Status, Acties.
		const headers = (await page.locator('thead th').allInnerTexts()).map(
			(name) => name.replace(/\s+/g, ' ').trim(),
		)
		for (const header of [
			/^(Case type|Zaaktype)$/,
			/^(Domain|Domein)$/,
			/^(Lead time|Doorlooptijd)$/,
			/^(Version|Versie)$/,
			/^Status$/,
			/^(Actions|Acties)$/,
		]) {
			expect(
				headers.some((name) => header.test(name)),
				`column ${header} (got ${headers.join(' | ')})`,
			).toBe(true)
		}

		// The Zaaktype cell names the origin and the running cases.
		const permit = await cellUnder(
			page,
			rowOf(page, seeded.permit.title),
			/^(Case type|Zaaktype)$/,
		)
		expect(permit).toMatch(/(Own case type|Eigen zaaktype|Eigen)/i)
		expect(permit).toMatch(
			/(One open case|1 open case|Eén lopende zaak|1 lopende zaak)/i,
		)
		const grant = await cellUnder(
			page,
			rowOf(page, seeded.grant.title),
			/^(Case type|Zaaktype)$/,
		)
		expect(grant).toMatch(/(Own case type|Eigen zaaktype|Eigen)/i)
		expect(grant).toMatch(/(0 open cases|0 lopende zaken)/i)

		// The Doorlooptijd cell reads the deadline, with its extension.
		expect(
			await cellUnder(
				page,
				rowOf(page, seeded.permit.title),
				/^(Lead time|Doorlooptijd)$/,
			),
		).toMatch(/^8 (weeks|weken), \+6$/)
		expect(
			await cellUnder(
				page,
				rowOf(page, seeded.grant.title),
				/^(Lead time|Doorlooptijd)$/,
			),
		).toMatch(/^6 (weeks|weken)$/)
		expect(
			await cellUnder(
				page,
				rowOf(page, seeded.complaint.title),
				/^(Lead time|Doorlooptijd)$/,
			),
		).toMatch(/^4 (weeks|weken)$/)
		expect(
			await cellUnder(
				page,
				rowOf(page, seeded.objection.title),
				/^(Lead time|Doorlooptijd)$/,
			),
		).toMatch(/^12 (weeks|weken)$/)

		// The Status cell reads Published or Draft.
		for (const type of [seeded.permit, seeded.grant, seeded.complaint]) {
			expect(
				await cellUnder(page, rowOf(page, type.title), /^Status$/),
				type.title,
			).toMatch(/^(Published|Gepubliceerd)$/)
		}
		expect(
			await cellUnder(page, rowOf(page, seeded.objection.title), /^Status$/),
		).toMatch(/^(Draft|Concept)$/)

		// The lenses Alles, Gepubliceerd, Concept and Meegeleverd, each with its
		// count; the count of each is what that lens lists.
		const all = await lensCount(page, /^(All|Alles|Alle)\s+\d+/)
		const published = await lensCount(page, /^(Published|Gepubliceerd)\s+\d+/)
		const draft = await lensCount(page, /^(Draft|Concept)\s+\d+/)
		const shipped = await lensCount(page, /^(Included|Meegeleverd)\s+\d+/)
		expect(draft, 'the seeded draft is counted').toBeGreaterThanOrEqual(1)
		expect(
			published,
			'the three seeded published types are counted',
		).toBeGreaterThanOrEqual(3)
		expect(published + draft, 'All is Published plus Draft').toBe(all)
		expect(shipped, 'own types are not counted as shipped').toBeLessThanOrEqual(
			all - 4,
		)

		await lens(page, /^(Draft|Concept)\s+\d+/).click()
		await expect(rowOf(page, seeded.objection.title)).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(rowOf(page, seeded.permit.title)).toHaveCount(0)

		await lens(page, /^(Published|Gepubliceerd)\s+\d+/).click()
		await expect(rowOf(page, seeded.permit.title)).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(rowOf(page, seeded.objection.title)).toHaveCount(0)

		await lens(page, /^(Included|Meegeleverd)\s+\d+/).click()
		await expect(rowOf(page, seeded.permit.title)).toHaveCount(0, {
			timeout: 30_000,
		})
		await expect(rowOf(page, seeded.objection.title)).toHaveCount(0)
	})

	// @e2e admin-settings::draft-types-visually-distinguished
	test('the draft reads Concept where a published type reads Gepubliceerd', async ({
		page,
	}) => {
		await openList(page)
		await expect(rowOf(page, seeded.objection.title)).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(rowOf(page, seeded.complaint.title)).toHaveCount(1, {
			timeout: 30_000,
		})
		expect(
			await cellUnder(page, rowOf(page, seeded.objection.title), /^Status$/),
		).toMatch(/^(Draft|Concept)$/)
		expect(
			await cellUnder(page, rowOf(page, seeded.complaint.title), /^Status$/),
		).toMatch(/^(Published|Gepubliceerd)$/)
	})

	// @e2e admin-settings::the-case-type-list-marks-no-default
	test('no seeded row carries a default marker and no row action sets one', async ({
		page,
	}) => {
		await openList(page)
		for (const type of [seeded.permit, seeded.grant, seeded.complaint]) {
			const row = rowOf(page, type.title)
			await expect(row).toHaveCount(1, { timeout: 30_000 })
			await expect(row.getByTestId('cn-row-indicator-default')).toHaveCount(0)
			await expect(row).not.toContainText(/default|standaard/i)

			await row
				.getByRole('button', { name: /^(Actions for|Acties voor)/ })
				.click()
			const items = page.getByRole('menuitem')
			await expect(items.first()).toBeVisible({ timeout: 15_000 })
			const labels = (await items.allInnerTexts()).map((label) => label.trim())
			expect(labels.length, `${type.title} has a row menu`).toBeGreaterThan(0)
			expect(
				labels.filter((label) => /default|standaard/i.test(label)),
				`row actions: ${labels.join(', ')}`,
			).toEqual([])
			await page.keyboard.press('Escape')
			await expect(items).toHaveCount(0, { timeout: 15_000 })
		}
	})
})
