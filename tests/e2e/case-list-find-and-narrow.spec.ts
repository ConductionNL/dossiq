/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-04: the Cases list a handler searches, narrows and sorts.
 *
 * Every test drives the list the way a handler does (the search box, the
 * Filter side panel, a saved view, a column header) and asserts which of this
 * run's own cases the table then shows, and which it no longer shows. Three
 * cases of two throwaway case types carry every difference the scenarios need:
 *
 *   keizer   type A, Received,    handler admin,  priority high, due in 5 days
 *   prinsen  type A, In progress, handler other,  priority normal, due in 20 days
 *   subsidie type B, Received,    no handler,     priority low,  3 days overdue
 *
 * The instance holds other cases (demo data, other specs), so a test first
 * narrows to this run with the search box where it needs a closed set, and
 * asserts presence and absence of its own rows only.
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

/** The signed-in user, the handler of one case. */
const ME = process.env.ADMIN_USER ?? 'admin'

/** Somebody else, the handler of another. */
const OTHER = 'someone-else'

/** The case types' processing deadline, so `startDate` places the deadline. */
const PROCESSING_DAYS = 10

/** A word only the subsidie case's DESCRIPTION carries, never a title. */
const DESCRIPTION_WORD = `herengracht${Date.now().toString(36)}`

let api: APIRequestContext
let token = ''
let typeBTitle = ''
let statusInProgressName = ''

const TITLES = {
	keizer: `${RUN_PREFIX} Bouwvergunning Keizersgracht 100`,
	prinsen: `${RUN_PREFIX} Bouwvergunning Prinsengracht 50`,
	subsidie: `${RUN_PREFIX} Subsidie innovatie`,
}
type Key = keyof typeof TITLES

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
		.filter({ hasText: TITLES[key] })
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
 * Narrow the list to this run's three cases, and wait until all three show.
 *
 * @param page The page.
 */
async function narrowToThisRun(page: Page): Promise<void> {
	await search(page, RUN_PREFIX)
	for (const key of Object.keys(TITLES) as Key[]) {
		await expect(row(page, key)).toHaveCount(1, { timeout: 30_000 })
	}
}

/**
 * Open the Filter side panel and return its Filters region.
 *
 * @param page The page.
 */
async function openFilterPanel(page: Page): Promise<void> {
	await page.getByTestId('cn-actions-bar-filter-button').click()
	await expect(page.getByTestId('cn-index-sidebar-filters-head')).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * Assert the table shows exactly the given cases of this run.
 *
 * @param page  The page.
 * @param shown The cases that must show; the others must not.
 */
async function expectOnly(page: Page, shown: Key[]): Promise<void> {
	for (const key of Object.keys(TITLES) as Key[]) {
		await expect(
			row(page, key),
			`${key} should ${shown.includes(key) ? '' : 'not '}be in the list`,
		).toHaveCount(shown.includes(key) ? 1 : 0, { timeout: 30_000 })
	}
}

test.describe('REQ-CM-04: finding and narrowing cases on the Cases list', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(300_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const a = await seedStateMachine(api, token)
		const b = await seedStateMachine(api, token)
		typeBTitle = b.caseTypeTitle
		statusInProgressName = String(
			(await showObject(api, 'statusType', a.statusInProgress)).name,
		)
		for (const id of [a.caseTypeId, b.caseTypeId]) {
			await updateObject(api, token, 'caseType', id, {
				processingDeadline: `P${PROCESSING_DAYS}D`,
			})
		}

		const keizer = await seedCase(api, token, {
			title: TITLES.keizer,
			caseType: a.caseTypeId,
			assignee: ME,
			impact: 'high',
			urgency: 'medium',
			startDate: day(5 - PROCESSING_DAYS),
		})
		await seedCase(api, token, {
			title: TITLES.prinsen,
			caseType: a.caseTypeId,
			status: a.statusInProgress,
			assignee: OTHER,
			startDate: day(20 - PROCESSING_DAYS),
		})
		const subsidie = await seedCase(api, token, {
			title: TITLES.subsidie,
			description: `Innovatiesubsidie voor een pand aan de ${DESCRIPTION_WORD}`,
			caseType: b.caseTypeId,
			impact: 'medium',
			urgency: 'low',
			startDate: day(-3 - PROCESSING_DAYS),
		})

		// The deadline and the priority are derived on save; read both back so
		// a failure below points at the list, not at a calculation that never ran.
		const k = await showObject(api, 'case', objectId(keizer))
		expect(String(k.deadline ?? '')).toBe(day(5))
		expect(String(k.priority ?? '')).toBe('high')
		const s = await showObject(api, 'case', objectId(subsidie))
		expect(String(s.deadline ?? '')).toBe(day(-3))
		expect(String(s.priority ?? '')).toBe('low')
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-management::cm-04a-default-case-list
	test('the list shows the case columns, and an overdue case reads red', async ({
		page,
	}) => {
		await openCases(page)
		const header = page.getByTestId('cn-object-list-table').locator('thead')
		for (const column of [
			'Identifier',
			'Title',
			'Case type',
			'Status',
			'Deadline',
			'Assignee',
		]) {
			await expect(
				header
					.getByRole('columnheader', { name: new RegExp(`^${column}\\b`) })
					.first(),
			).toBeVisible()
		}
		await narrowToThisRun(page)

		const overdue = row(page, 'subsidie').getByTestId('cn-cell-renderer-due')
		await expect(overdue).toHaveText(/3 days overdue/)
		await expect(overdue).toHaveClass(/cn-cell-renderer__date--error/)
		const onTrack = row(page, 'keizer').getByTestId('cn-cell-renderer-due')
		await expect(onTrack).toHaveText(/5 days left/)
		await expect(onTrack).not.toHaveClass(/cn-cell-renderer__date--error/)
	})

	// @e2e case-management::cm-04b-filter-by-case-type
	test("ticking a case type in Filters shows only that type's cases", async ({
		page,
	}) => {
		await openCases(page)
		await narrowToThisRun(page)
		await openFilterPanel(page)
		await page
			.getByTestId('cn-index-sidebar-checklist-caseType')
			.getByTestId('cn-index-sidebar-checklist-row')
			.filter({ hasText: typeBTitle })
			.getByRole('checkbox')
			.check({ force: true })
		await expectOnly(page, ['subsidie'])
		await expect(
			row(page, 'subsidie'),
			'the case the filter keeps stays on screen',
		).toBeVisible()
	})

	// @e2e case-management::cm-04c-filter-by-status
	test('choosing a status in Filters shows only the cases in it', async ({
		page,
	}) => {
		await openCases(page)
		await narrowToThisRun(page)
		await openFilterPanel(page)
		await chooseFacet(page, 'status', 'Status', statusInProgressName)
		await expectOnly(page, ['prinsen'])
		await expect(
			row(page, 'prinsen'),
			'the case the filter keeps stays on screen',
		).toBeVisible()
	})

	// @e2e case-management::cm-04d-filter-by-handler
	test("choosing a handler in Filters shows only that handler's cases", async ({
		page,
	}) => {
		await openCases(page)
		await narrowToThisRun(page)
		await openFilterPanel(page)
		await chooseFacet(page, 'assignee', 'Assignee', ME)
		await expectOnly(page, ['keizer'])
		await expect(
			row(page, 'keizer'),
			'the case the filter keeps stays on screen',
		).toBeVisible()
	})

	// @e2e case-management::cm-04e-filter-by-priority
	test('ticking a priority in Filters shows only the cases with it', async ({
		page,
	}) => {
		await openCases(page)
		await narrowToThisRun(page)
		await openFilterPanel(page)
		await page
			.getByTestId('cn-index-sidebar-checklist-priority')
			.getByRole('checkbox', { name: /^high\b/i })
			.check({ force: true })
		await expectOnly(page, ['keizer'])
		await expect(
			row(page, 'keizer'),
			'the case the filter keeps stays on screen',
		).toBeVisible()
	})

	// @e2e case-management::cm-04f-filter-overdue-cases
	test('the Deadline passed view shows the overdue case and not the ones on time', async ({
		page,
	}) => {
		await openCases(page)
		await openFilterPanel(page)
		await page.getByRole('tab', { name: /^Views$/ }).click()
		await page
			.getByTestId('cn-saved-views-item')
			.filter({ hasText: /^\s*Deadline passed/ })
			.first()
			.click()
		await search(page, RUN_PREFIX)
		await expectOnly(page, ['subsidie'])
		await expect(
			row(page, 'subsidie'),
			'the case the filter keeps stays on screen',
		).toBeVisible()
	})

	// @e2e case-management::cm-04g-search-cases-by-keyword
	test('searching finds a case by a word in its title and by one in its description', async ({
		page,
	}) => {
		await openCases(page)
		await search(page, `${RUN_PREFIX} Keizersgracht`)
		await expectOnly(page, ['keizer'])
		await expect(
			row(page, 'keizer'),
			'the case the filter keeps stays on screen',
		).toBeVisible()

		await search(page, DESCRIPTION_WORD)
		await expectOnly(page, ['subsidie'])
		await expect(
			row(page, 'subsidie'),
			'the case the filter keeps stays on screen',
		).toBeVisible()
	})

	// @e2e case-management::cm-04h-sort-by-deadline-ascending
	test('sorting by Deadline ascending puts the nearest deadline first', async ({
		page,
	}) => {
		await openCases(page)
		await narrowToThisRun(page)
		// Beside the open side panel the table takes the auto layout and every
		// header keeps its sort control (DqZakenSorteren); below about 1400px
		// that column stacks its rows as cards without a header row. With the
		// panel shut the board look's fixed layout shares the card's width
		// among twelve columns, and the Deadline header is too narrow to show
		// its control (NOTE in the coordinator queue: the board has six).
		await page.setViewportSize({ width: 1920, height: 1080 })
		await openFilterPanel(page)
		const deadline = page
			.getByTestId('cn-object-list-table')
			.locator('th', { hasText: /^\s*Deadline/ })
			.first()
		const sort = deadline.getByTestId('cn-table-header-sort')
		await sort.click()
		if ((await deadline.getAttribute('aria-sort')) !== 'ascending') {
			await sort.click()
		}
		await expect(deadline).toHaveAttribute('aria-sort', 'ascending')

		const titles = page
			.getByTestId('cn-object-list-table')
			.getByTestId('cn-object-row')
			.filter({ hasText: RUN_PREFIX })
		await expect(titles).toHaveCount(3)
		await expect
			.poll(async () =>
				(await titles.allInnerTexts()).map((t) =>
					(Object.keys(TITLES) as Key[]).find((k) =>
						t.includes(TITLES[k]),
					),
				),
			)
			.toEqual(['subsidie', 'keizer', 'prinsen'])
	})
})

/**
 * Choose one value of a facet in the Filter side panel.
 *
 * The panel draws a facet whose counts it has as a checklist (one checkbox
 * per value, with its count) and one without as a select box, so the helper
 * takes whichever a handler meets. Both narrow the same way.
 *
 * @param page  The page.
 * @param field The facet's field (status, assignee).
 * @param label The facet's label in the panel (Status, Assignee).
 * @param value The value to choose, as the panel names it.
 */
async function chooseFacet(
	page: Page,
	field: string,
	label: string,
	value: string,
): Promise<void> {
	const checklist = page.getByTestId(`cn-index-sidebar-checklist-${field}`)
	// The panel first draws an empty select and swaps in the checklist once the
	// facet counts arrive, so the checklist is waited for, not counted at once.
	const drawn = await checklist
		.waitFor({ state: 'visible', timeout: 30_000 })
		.then(() => true)
		.catch(() => false)
	if (drawn === true) {
		await checklist
			.getByTestId('cn-index-sidebar-checklist-row')
			.filter({
				has: page.locator('.cn-index-sidebar__checklist-label', {
					hasText: new RegExp(`^${escape(value)}$`),
				}),
			})
			.getByRole('checkbox')
			.check({ force: true })
		return
	}
	const group = page
		.locator('.cn-index-sidebar__filter-group')
		.filter({
			has: page.locator('.cn-index-sidebar__filter-label', {
				hasText: new RegExp(`^${label}$`),
			}),
		})
		.first()
	await group.getByRole('combobox').first().click()
	await page.keyboard.type(value)
	await page
		.getByRole('option', { name: new RegExp(escape(value)) })
		.first()
		.click()
}

/**
 * A string as a literal inside a regular expression.
 *
 * @param text The text.
 */
function escape(text: string): string {
	return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}
