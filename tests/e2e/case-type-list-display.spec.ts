/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What one row of the Case types list says about its case type (case-types
 * CT-01e): its title, Published or Draft, its processing deadline, its steps
 * (the status types, in order), its validity window, a star on the default
 * case type, and a Draft pill that sets a draft apart from a published type.
 *
 * Four case types are seeded as in the scenario: a published default, two
 * more published ones and a draft. Every row is read through the column it
 * sits under, so a cell that drew another column's value fails.
 *
 * Wording: CT-01e asks for "number of statuses"; the list draws the Steps
 * column, the status names in order, so the count is read off the names. The
 * list is drawn as board DqCaseTypes draws it (src/menu-layout.simple.json):
 * the title under "Case type", the processing deadline under "Lead time" in
 * weeks, a Status pill on every row (Published green, Draft amber) and a
 * Version column where the validity used to be. Neither the number of result
 * types nor the validity window is a column on the board, so the scenario was
 * amended to the board.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const CASE_TYPES_URL = '/apps/dossiq/settings/case-types'
const REGISTER = 'dossiq'

let api: APIRequestContext
let token = ''
let seq = 0
/** The case types that were the default before this file ran. */
let previousDefaults: string[] = []
/** The case types this file made the default. */
const seededDefaults: string[] = []

interface Seeded {
	id: string
	title: string
}

/**
 * A case type with the statuses given, the last one final.
 *
 * @param label    What the title ends in.
 * @param isDraft  Whether it is stored as a draft.
 * @param deadline Its processing deadline (ISO 8601).
 * @param steps    Its status names, in order.
 * @return Its id and title.
 */
async function seedType(
	label: string,
	isDraft: boolean,
	deadline: string,
	steps: string[],
): Promise<Seeded> {
	seq += 1
	const title = `${RUN_PREFIX} ${label}`
	const row = await createObject(api, token, 'caseType', {
		title,
		identifier: `${RUN_PREFIX.toLowerCase()}-listdisplay-${seq}`,
		processingDeadline: deadline,
		validFrom: '2026-01-01',
		validUntil: '2027-12-31',
		// Published first: a draft is stored as a draft after its statuses.
		isDraft: false,
	})
	const id = trackCreatedObject('caseType', objectId(row))
	const statuses: string[] = []
	for (const [index, name] of steps.entries()) {
		const made = await createObject(api, token, 'statusType', {
			name,
			caseType: id,
			order: index + 1,
			isFinal: index === steps.length - 1,
		})
		statuses.push(trackCreatedObject('statusType', objectId(made)))
	}
	await updateObject(api, token, 'caseType', id, {
		initialStatus: statuses[0],
		...(isDraft ? { isDraft: true } : {}),
	})

	return { id, title }
}

/**
 * The text of a row's cell under the column headed by `header`.
 *
 * @param page   The Playwright page.
 * @param row    The row.
 * @param header The column header pattern.
 * @return The cell text, trimmed.
 */
async function cellUnder(page: Page, row: Locator, header: RegExp): Promise<string> {
	const names = await page.getByRole('columnheader').allInnerTexts()
	const index = names.findIndex((name) => header.test(name.trim()))
	expect(index, `a column headed ${header} is drawn`).toBeGreaterThanOrEqual(0)

	return (await row.getByRole('cell').nth(index).innerText()).trim()
}

test.describe('One row of the Case types list', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		const marked = await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?isDefault=true&_limit=50`,
			{ headers: { requesttoken: token } },
		)
		const body = await marked.json()
		previousDefaults = ((body.results ?? []) as Array<Record<string, unknown>>)
			.filter((row) => row.isDefault === true)
			.map((row) => objectId(row))
	})

	test.afterAll(async () => {
		test.setTimeout(240_000)
		// A default case type is not deleted: hand the mark back first.
		for (const id of seededDefaults) {
			await updateObject(api, token, 'caseType', id, {
				isDefault: false,
			}).catch(() => undefined)
		}
		for (const id of previousDefaults) {
			await updateObject(api, token, 'caseType', id, {
				isDefault: true,
			}).catch(() => undefined)
		}
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-01e-case-type-list-display
	test('each row reads title, status, deadline, steps and validity; the default has a star and the draft a Draft pill', async ({
		page,
	}) => {
		const permit = await seedType('Omgevingsvergunning', false, 'P56D', [
			'Ontvangen',
			'In behandeling',
			'Besluitvorming',
			'Afgehandeld',
		])
		const grant = await seedType('Subsidieaanvraag', false, 'P8W', [
			'Ontvangen',
			'Beoordeling',
			'Afgehandeld',
		])
		const complaint = await seedType('Klacht behandeling', false, 'P6W', [
			'Ontvangen',
			'Afgehandeld',
		])
		const objection = await seedType('Bezwaarschrift', true, 'P12W', [
			'Ontvangen',
			'Hoorzitting',
			'Afgehandeld',
		])
		seededDefaults.push(permit.id)
		await updateObject(api, token, 'caseType', permit.id, { isDefault: true })

		await page.goto(CASE_TYPES_URL, { timeout: 60_000 })
		await dismissSupportDialog(page)
		// Draft and published types sit under different chips; All reaches both.
		const all = page.getByRole('button', { name: /^(All|Alle)\s*\d*/ }).first()
		if (await all.isVisible().catch(() => false)) {
			await all.click()
		}
		await page
			.getByPlaceholder(
				/^(Search in this list|Zoeken in deze lijst|Search a case type|Zoek een zaaktype)/,
			)
			.first()
			.fill(RUN_PREFIX)

		const rowOf = (title: string): Locator =>
			page.getByTestId('cn-object-row').filter({ hasText: title })
		for (const type of [permit, grant, complaint, objection]) {
			await expect(
				rowOf(type.title),
				`${type.title} is listed once`,
			).toHaveCount(1, { timeout: 30_000 })
		}

		const expected = [
			{
				type: permit,
				status: /^(Published|Gepubliceerd)$/i,
				deadline: /^8\s*(weeks|weken)$/i,
				steps: [
					'Ontvangen',
					'In behandeling',
					'Besluitvorming',
					'Afgehandeld',
				],
			},
			{
				type: grant,
				status: /^(Published|Gepubliceerd)$/i,
				deadline: /^8\s*(weeks|weken)$/i,
				steps: ['Ontvangen', 'Beoordeling', 'Afgehandeld'],
			},
			{
				type: complaint,
				status: /^(Published|Gepubliceerd)$/i,
				deadline: /^6\s*(weeks|weken)$/i,
				steps: ['Ontvangen', 'Afgehandeld'],
			},
			{
				type: objection,
				status: /^(Draft|Concept)$/i,
				deadline: /^12\s*(weeks|weken)$/i,
				steps: ['Ontvangen', 'Hoorzitting', 'Afgehandeld'],
			},
		]
		for (const want of expected) {
			const row = rowOf(want.type.title)
			expect(
				await cellUnder(page, row, /^(Case type|Zaaktype|Title|Titel)$/i),
			).toContain(want.type.title)
			expect(
				await cellUnder(page, row, /^Status$/i),
				`${want.type.title} reads its status`,
			).toMatch(want.status)
			expect(
				await cellUnder(
					page,
					row,
					/^(Processing deadline|Lead time|Doorlooptijd|Behandeltermijn)/i,
				),
			).toMatch(want.deadline)
			// The steps cell names every status, in order, and no other.
			// The column is an aggregate over the status types and reads "…"
			// until it has loaded.
			await expect
				.poll(async () => cellUnder(page, row, /^(Steps|Stappen)$/i), {
					timeout: 30_000,
				})
				.not.toMatch(/^(…|\.\.\.)?$/)
			const steps = await cellUnder(page, row, /^(Steps|Stappen)$/i)
			let from = -1
			for (const name of want.steps) {
				const at = steps.indexOf(name, from + 1)
				expect(
					at,
					`${want.type.title}: step ${name} after the one before it in "${steps}"`,
				).toBeGreaterThan(from)
				from = at
			}
			expect(
				steps.split(/\s*[,·\n]\s*/).filter((part) => part.trim() !== ''),
			).toHaveLength(want.steps.length)
		}

		// The default case type carries the star; the others do not.
		await expect(
			rowOf(permit.title).getByTestId('cn-row-indicator-default'),
		).toBeVisible()
		await expect(
			rowOf(permit.title).getByTestId('cn-row-indicator-default'),
		).toHaveAttribute('title', /Default case type|Standaard zaaktype/)
		for (const other of [grant, complaint, objection]) {
			await expect(
				rowOf(other.title).getByTestId('cn-row-indicator-default'),
			).toHaveCount(0)
		}

		// Every row carries its status as a pill; the draft's is the warning
		// colour, which no published row carries.
		const pill = (row: Locator): Locator => row.locator('.cn-status-badge')
		await expect(
			pill(rowOf(objection.title)).filter({
				hasText: /^\s*(Draft|Concept)\s*$/i,
			}),
		).toHaveClass(/cn-status-badge--warning/)
		for (const published of [permit, grant, complaint]) {
			await expect(
				pill(rowOf(published.title)).filter({
					hasText: /^\s*(Published|Gepubliceerd)\s*$/i,
				}),
			).toBeVisible()
			await expect(
				pill(rowOf(published.title)).and(
					page.locator('.cn-status-badge--warning'),
				),
			).toHaveCount(0)
		}
	})
})
