/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard's headline row and its two bar charts, read the way a handler
 * reads them (board DqDashboard): the KPI tiles say the numbers
 * /api/dashboard/kpis answers and the captions that go with them, a tile takes
 * you to the list behind it, and the Cases by status / Cases by type bars
 * count this run's open cases and drill into the case list.
 *
 * The tiles count every open case the reader may read, not only this run's.
 * So each tile is compared with what the KPI endpoint answers for the same
 * reader at the same moment, and this run's own contribution is asserted as a
 * difference: the endpoint is read before and after seeding, and the seeded
 * cases must move openCount, newToday and overdueCount by exactly what was
 * seeded. A widget that drew a stale or a hard-coded number would pass
 * neither half.
 *
 * The charts are asserted on this run's own labels. Two case types each get a
 * status named the same, so the status chart has to merge them into one bar
 * (DASH-002c); the type chart has one bar per type with its own count. Each
 * label carries RUN_PREFIX, so no other case on the instance can add to it.
 * Both charts show their top five, so this run seeds more open cases per bar
 * than a CI-seeded instance holds per status or type.
 *
 * HOW A WIDGET IS ADDRESSED: CnDashboardGrid puts an aria-label on every
 * grid item, the layout entry's title or else the widget id. The Dashboard's
 * KPI and chart entries have no title, so `[aria-label="kpi-open-cases"]` is
 * the tile whatever the language.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-001-kpi-cards-row-mvp
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-002-cases-by-status-chart-mvp
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = `/apps/${REGISTER}/dashboard`
const KPI_URL = `/index.php/apps/${REGISTER}/api/dashboard/kpis`

/** The status both seeded case types share by name. */
const SHARED_STATUS = `${RUN_PREFIX} In behandeling`

/** The two seeded case types and how many open cases each gets. */
const TYPES = [
	{ title: `${RUN_PREFIX} Vergunning`, open: 4 },
	{ title: `${RUN_PREFIX} Subsidie`, open: 3 },
]

/** Seeded open cases in total, every one started today. */
const OPEN_SEEDED = TYPES.reduce((sum, type) => sum + type.open, 0)

/** How many of them are past their deadline. */
const OVERDUE_SEEDED = 2

let api: APIRequestContext
let token: string
let before: Record<string, any>
let after: Record<string, any>
let overdueTitle: string

/**
 * Today as YYYY-MM-DD.
 *
 * @param offsetDays Days to add.
 * @return The date.
 */
function day(offsetDays = 0): string {
	return new Date(Date.now() + offsetDays * 86_400_000).toISOString().slice(0, 10)
}

/**
 * What the KPI endpoint answers for the signed-in reader.
 *
 * @return The figures.
 */
async function readKpis(): Promise<Record<string, any>> {
	const response = await api.get(KPI_URL, {
		headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
	})
	expect(response.status(), `GET ${KPI_URL}: ${await response.text()}`).toBe(200)
	return response.json()
}

/**
 * One dashboard grid item by its widget id.
 *
 * @param page The page.
 * @param id   The widget id.
 * @return The grid item.
 */
function widget(page: Page, id: string): Locator {
	return page.locator(`.grid-stack-item[aria-label="${id}"]`)
}

/**
 * Open the Dashboard on a hard load.
 *
 * @param page The page.
 */
async function openDashboard(page: Page): Promise<void> {
	await page.goto(DASHBOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(
		widget(page, 'kpi-open-cases').locator('.cn-kpi-card__value'),
	).toHaveText(/\d/, { timeout: 30_000 })
}

/**
 * The bar of a bar-list chart whose label is the given text.
 *
 * @param page  The page.
 * @param id    The chart widget id.
 * @param label The bar's label.
 * @return The bar row.
 */
function bar(page: Page, id: string, label: string): Locator {
	return widget(page, id)
		.locator('.cn-chart-widget__bar-row')
		.filter({ hasText: label })
}

test.describe('dashboard KPI tiles and bar charts', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		before = await readKpis()

		let seeded = 0
		for (const type of TYPES) {
			const caseType = await createObject(api, token, 'caseType', {
				title: type.title,
				identifier: type.title.toLowerCase().replace(/[^a-z0-9]+/g, '-'),
				description: 'Case type seeded by the dashboard KPI e2e spec.',
				isDraft: false,
			})
			const caseTypeId = objectId(caseType)
			const status = await createObject(api, token, 'statusType', {
				name: SHARED_STATUS,
				caseType: caseTypeId,
				order: 1,
				isFinal: false,
				description: 'Starting status seeded by the dashboard KPI e2e spec.',
			})
			await updateObject(api, token, 'caseType', caseTypeId, {
				initialStatus: objectId(status),
			})
			for (let n = 1; n <= type.open; n++) {
				seeded++
				const late = seeded <= OVERDUE_SEEDED
				const title = `${type.title} zaak ${n}${late ? ' te laat' : ''}`
				if (late && overdueTitle === undefined) {
					overdueTitle = title
				}
				await seedCase(api, token, {
					title,
					caseType: caseTypeId,
					startDate: day(),
					deadline: late ? day(-3) : day(30),
				})
			}
		}
		after = await readKpis()
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-001a-open-cases-count-with-today-indicator
	test('Open cases says the open count and how many started today', async ({
		page,
	}) => {
		expect(after.openCount - before.openCount, 'every seeded case is open').toBe(
			OPEN_SEEDED,
		)
		expect(
			after.newToday - before.newToday,
			'every seeded case started today',
		).toBe(OPEN_SEEDED)

		await openDashboard(page)
		const tile = widget(page, 'kpi-open-cases')
		await expect(tile.locator('.cn-kpi-card__value')).toHaveText(
			String(after.openCount),
		)
		await expect(tile).toContainText(`+${after.newToday}`)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-001b-overdue-cases-count-with-action-indicator
	test('Overdue says the late count, asks for action and opens the late cases', async ({
		page,
	}) => {
		expect(
			after.overdueCount - before.overdueCount,
			'the seeded late cases count as overdue',
		).toBe(OVERDUE_SEEDED)

		await openDashboard(page)
		const tile = widget(page, 'kpi-overdue')
		await expect(tile.locator('.cn-kpi-card__value')).toHaveText(
			String(after.overdueCount),
		)
		await expect(tile).toContainText(/action needed|actie nodig/i)

		await tile.locator('.cn-stat-widget').click()
		await expect(page).toHaveURL(/\/cases\b.*deadline/)
		const list = page.getByTestId('cn-object-list-table')
		await expect(
			list.getByRole('row').filter({ hasText: overdueTitle }),
		).toBeVisible({ timeout: 30_000 })
		// A case of this run that is not late stays out of the list.
		await expect(
			list.getByRole('row').filter({ hasText: `${TYPES[1].title} zaak 3` }),
		).toHaveCount(0)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-001d-my-tasks-count-with-due-today-indicator
	test("My tasks says the reader's open tasks and how many are due today", async ({
		page,
	}) => {
		await openDashboard(page)
		const tile = widget(page, 'kpi-my-tasks')
		await expect(tile.locator('.cn-kpi-card__value')).toHaveText(
			String(after.taskCount),
		)
		await expect(tile).toContainText(`${after.tasksDueToday}`)
		await expect(tile).toContainText(/due today|vandaag/i)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-001e-sla-compliance-kpi-card
	test('SLA Compliance shows the share as a percentage and opens the lead time page', async ({
		page,
	}) => {
		await openDashboard(page)
		const tile = widget(page, 'kpi-sla-compliance')
		const value = tile.locator('.cn-kpi-card__value')
		if (after.slaCompliance === null || after.slaCompliance === undefined) {
			await expect(value).toHaveText(/—|-/)
		} else {
			await expect(value).toHaveText(
				`${Math.round(Number(after.slaCompliance))}%`,
			)
		}
		await tile.locator('.cn-stat-widget').click()
		await expect(page).toHaveURL(/\/doorlooptijd\b/)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-002a-status-distribution-with-multiple-statuses
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-002c-multiple-case-types-with-same-named-statuses
	test('Cases by status merges a status two case types share into one bar', async ({
		page,
	}) => {
		await openDashboard(page)
		const merged = bar(page, 'cases-by-status', SHARED_STATUS)
		await expect(merged).toHaveCount(1, { timeout: 30_000 })
		await expect(merged.locator('.cn-chart-widget__bar-value')).toHaveText(
			String(OPEN_SEEDED),
		)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-003a-case-type-distribution
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-003a-cases-distributed-across-multiple-case-types
	test('Cases by type has a bar per case type with its open count, largest first', async ({
		page,
	}) => {
		await openDashboard(page)
		const rows = widget(page, 'cases-by-type').locator(
			'.cn-chart-widget__bar-row',
		)
		for (const type of TYPES) {
			await expect(
				bar(page, 'cases-by-type', type.title).locator(
					'.cn-chart-widget__bar-value',
				),
			).toHaveText(String(type.open), { timeout: 30_000 })
		}
		const labels = await rows
			.locator('.cn-chart-widget__bar-label')
			.allInnerTexts()
		const first = labels.findIndex((label) => label.includes(TYPES[0].title))
		const second = labels.findIndex((label) => label.includes(TYPES[1].title))
		expect(first, `bars in order: ${labels.join(' | ')}`).toBeLessThan(second)
		const counts = (
			await rows.locator('.cn-chart-widget__bar-value').allInnerTexts()
		).map((text) => Number(text.replace(/\D/g, '')))
		expect(counts, 'bars ordered by count, descending').toEqual(
			[...counts].sort((a, b) => b - a),
		)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-003c-click-through-to-filtered-case-list
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-003b-click-bar-navigates-to-filtered-case-list
	test('a case type bar opens All cases narrowed to that type', async ({
		page,
	}) => {
		await openDashboard(page)
		await bar(page, 'cases-by-type', TYPES[1].title).click()
		await expect(page).toHaveURL(/\/cases\b.*caseType/)
		const list = page.getByTestId('cn-object-list-table')
		await expect(
			list.getByRole('row').filter({ hasText: `${TYPES[1].title} zaak 3` }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			list.getByRole('row').filter({ hasText: `${TYPES[0].title} zaak` }),
		).toHaveCount(0)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-002e-status-chart-click-navigation
	test('a status bar opens All cases narrowed to that status', async ({
		page,
	}) => {
		await openDashboard(page)
		await bar(page, 'cases-by-status', SHARED_STATUS).click()
		await expect(page).toHaveURL(/\/cases\b.*status/)
		const list = page.getByTestId('cn-object-list-table')
		for (const type of TYPES) {
			await expect(
				list.getByRole('row').filter({ hasText: `${type.title} zaak 1` }),
			).toBeVisible({ timeout: 30_000 })
		}
	})
})
