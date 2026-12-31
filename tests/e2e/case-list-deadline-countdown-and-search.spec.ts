/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-21 and REQ-CM-23: on the Cases list a handler reads how long each
 * case has left, and finds a case by its number, a word in its title or a
 * word in its description.
 *
 * Four cases of one throwaway case type, each with its deadline at a
 * different distance from today (the deadline is derived on save from the
 * start date and the type's processing time, and read back before any test
 * so a failure points at the list, not at the calculation):
 *
 *   ahead     due in 18 days    Bouwvergunning Keizersgracht 100
 *   tomorrow  due tomorrow      Bouwvergunning Prinsengracht 50
 *   overdue   5 days overdue    Subsidie innovatie (a description word only it carries)
 *   today     due today         Melding openbare ruimte
 *
 * The instance holds other cases, so every test narrows with the search box
 * and asserts presence and absence of this run's own rows only.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASES_URL = `/apps/${REGISTER}/cases`

/** The case type's processing time, so `startDate` places the deadline. */
const PROCESSING_DAYS = 30

/** A word only the overdue case's DESCRIPTION carries, never a title. */
const DESCRIPTION_WORD = `bouwlagen${Date.now().toString(36)}`

const CASES = {
	ahead: { title: `${RUN_PREFIX} Bouwvergunning Keizersgracht 100`, due: 18 },
	tomorrow: { title: `${RUN_PREFIX} Bouwvergunning Prinsengracht 50`, due: 1 },
	overdue: { title: `${RUN_PREFIX} Subsidie innovatie`, due: -5 },
	today: { title: `${RUN_PREFIX} Melding openbare ruimte`, due: 0 },
}
type Key = keyof typeof CASES
const KEYS = Object.keys(CASES) as Key[]

let api: APIRequestContext
let token = ''
const identifiers: Partial<Record<Key, string>> = {}

/**
 * A `YYYY-MM-DD` date `offset` days from today, in local time.
 *
 * @param offset Days ahead; negative for the past.
 */
function day(offset: number): string {
	const now = new Date()
	const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() + offset)
	return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

/**
 * The row of one of this run's cases.
 *
 * @param page The page.
 * @param key  Which case.
 */
function row(page: Page, key: Key): Locator {
	return page
		.getByTestId('cn-object-list-table')
		.getByTestId('cn-object-row')
		.filter({ hasText: CASES[key].title })
}

/**
 * Open the Cases list and wait for its table.
 *
 * @param page The page.
 */
async function openCases(page: Page): Promise<void> {
	await page.goto(CASES_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * Type into the list's own search box.
 *
 * @param page  The page.
 * @param query What to search for.
 */
async function search(page: Page, query: string): Promise<void> {
	const box = page
		.getByTestId('cn-actions-bar-row-search')
		.getByRole('searchbox')
		.or(page.getByTestId('cn-actions-bar-row-search').getByRole('textbox'))
		.first()
	await box.fill(query)
}

/**
 * Assert the table shows exactly the given cases of this run.
 *
 * @param page  The page.
 * @param shown The cases that must show; the others must not.
 */
async function expectOnly(page: Page, shown: Key[]): Promise<void> {
	for (const key of KEYS) {
		await expect(
			row(page, key),
			`${key} should ${shown.includes(key) ? '' : 'not '}be in the list`,
		).toHaveCount(shown.includes(key) ? 1 : 0, { timeout: 30_000 })
	}
}

/**
 * The deadline cell of one of this run's rows, once the list shows all four.
 *
 * @param page The page.
 * @param key  Which case.
 */
function due(page: Page, key: Key): Locator {
	return row(page, key).getByTestId('cn-cell-renderer-due')
}

test.describe('REQ-CM-21 and REQ-CM-23: deadlines and search on the Cases list', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(300_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const machine = await seedStateMachine(api, token)
		await updateObject(api, token, 'caseType', machine.caseTypeId, {
			processingDeadline: `P${PROCESSING_DAYS}D`,
		})

		for (const key of KEYS) {
			const created = await seedCase(api, token, {
				title: CASES[key].title,
				caseType: machine.caseTypeId,
				startDate: day(CASES[key].due - PROCESSING_DAYS),
				...(key === 'overdue'
					? {
							description: `Verbouwing woonhuis, 3 ${DESCRIPTION_WORD}, 180 m2`,
						}
					: {}),
			})
			const stored = await showObject(api, 'case', objectId(created))
			expect(
				String(stored.deadline ?? ''),
				`${key}: deadline derived on save`,
			).toBe(day(CASES[key].due))
			identifiers[key] = String(stored.identifier ?? '')
			expect(identifiers[key], `${key}: the case got a number`).not.toBe('')
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-management::cm-21a-days-remaining-display
	test('a case due in 18 days reads "18 days left" in the plain colour', async ({
		page,
	}) => {
		await openCases(page)
		await search(page, RUN_PREFIX)
		await expect(due(page, 'ahead')).toHaveText(/^\s*18 days left\s*$/, {
			timeout: 30_000,
		})
		await expect(due(page, 'ahead')).not.toHaveClass(
			/cn-cell-renderer__date--(error|warning)/,
		)
	})

	// @e2e case-management::cm-21b-due-tomorrow
	test('a case due tomorrow reads "1 day left" in a warning colour', async ({
		page,
	}) => {
		await openCases(page)
		await search(page, RUN_PREFIX)
		await expect(due(page, 'tomorrow')).toHaveText(/^\s*1 day left\s*$/, {
			timeout: 30_000,
		})
		await expect(due(page, 'tomorrow')).toHaveClass(
			/cn-cell-renderer__date--warning/,
		)
	})

	// @e2e case-management::cm-21c-overdue-display
	test('a case five days past its deadline reads "5 days overdue" in red', async ({
		page,
	}) => {
		await openCases(page)
		await search(page, RUN_PREFIX)
		await expect(due(page, 'overdue')).toHaveText(/^\s*5 days overdue\s*$/, {
			timeout: 30_000,
		})
		await expect(due(page, 'overdue')).toHaveClass(
			/cn-cell-renderer__date--error/,
		)
	})

	// @e2e case-management::cm-21d-due-today
	test('a case due today says so, in a warning colour', async ({ page }) => {
		await openCases(page)
		await search(page, RUN_PREFIX)
		await expect(due(page, 'today')).toHaveText(/^\s*Due today\s*$/, {
			timeout: 30_000,
		})
		await expect(due(page, 'today')).toHaveClass(
			/cn-cell-renderer__date--warning/,
		)
	})

	// @e2e case-management::cm-23a-search-by-identifier
	test('searching for a case number finds that case and no other of this run', async ({
		page,
	}) => {
		await openCases(page)
		await search(page, String(identifiers.tomorrow))
		await expectOnly(page, ['tomorrow'])
		await expect(row(page, 'tomorrow')).toContainText(
			String(identifiers.tomorrow),
		)
	})

	// @e2e case-management::cm-23b-search-by-title-keyword
	test('a title word finds its case whatever its case, and not the case beside it', async ({
		page,
	}) => {
		await openCases(page)
		await search(page, `${RUN_PREFIX} PRINSENGRACHT`)
		await expectOnly(page, ['tomorrow'])
		await expect(row(page, 'tomorrow')).toBeVisible()
		await search(page, `${RUN_PREFIX} keizersgracht`)
		await expectOnly(page, ['ahead'])
		await expect(row(page, 'ahead')).toBeVisible()
	})

	// @e2e case-management::cm-23c-search-by-description-content
	test('a word only in a description finds that case', async ({ page }) => {
		await openCases(page)
		await search(page, DESCRIPTION_WORD)
		await expectOnly(page, ['overdue'])
		await expect(row(page, 'overdue')).toBeVisible()
	})

	// @e2e case-management::cm-23d-search-with-no-results
	test('a search nothing matches empties the list and says so', async ({
		page,
	}) => {
		await openCases(page)
		await search(page, RUN_PREFIX)
		await expect(row(page, 'ahead')).toHaveCount(1, { timeout: 30_000 })
		await search(page, `zzqx${Date.now().toString(36)}nothing`)
		await expect(
			page.getByTestId('cn-object-list-table').getByTestId('cn-object-row'),
		).toHaveCount(0, { timeout: 30_000 })
		await expect(
			page.getByText(/No cases|No results|Nothing found|No items/i).first(),
		).toBeVisible()
	})
})
