/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard's quieter figures, read the way a handler reads them (board
 * DqDashboard): the Completed this month tile counts the cases closed this
 * month and says their average lead time, a status or case type that holds no
 * open case draws no misleading bar, and every bar of Cases by status is drawn
 * in the one primary colour.
 *
 * The tiles count every case the reader may read, not only this run's. So the
 * KPI endpoint is read before and after seeding, and this run's contribution
 * is asserted as a difference: the two cases this run closes today must move
 * completedCount by exactly two, and the tile must say what the endpoint says
 * for the same reader at the same moment.
 *
 * The average is asserted exactly when this run's cases are the only ones
 * closed this month (a CI instance from ci-seed.sh, which skips the demo
 * caseload); otherwise it must land between the earlier average and this
 * run's own, which a tile that ignored the new cases would not.
 *
 * Both closed cases are closed TODAY so the month is never in doubt at the
 * turn of a month (see dashboard-tiles.spec.ts for the same choice).
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-001-kpi-cards-row-mvp
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-002-cases-by-status-chart-mvp
 * @spec openspec/specs/dashboard/spec.md#req-dash-003-cases-by-type-chart-v1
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
	seedLinearLifecycle,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = `/apps/${REGISTER}/dashboard`
const KPI_URL = `/index.php/apps/${REGISTER}/api/dashboard/kpis`

/** The open status that holds this run's open cases. */
const OPEN_STATUS = `${RUN_PREFIX} Open`

/** A second open status with one case, so the status chart always has two bars to compare. */
const SECOND_STATUS = `${RUN_PREFIX} Tweede`

/** A status of the same case type that no case is in. */
const QUIET_STATUS = `${RUN_PREFIX} Stil`

/** The final status the two closed cases are in. */
const DONE_STATUS = `${RUN_PREFIX} Klaar`

/** A published case type with no open case at all. */
const QUIET_TYPE = `${RUN_PREFIX} Zonder zaken`

/** The lead times, in days, of the two cases closed today. */
const CLOSED_DAYS = [10, 30]

/** How many open cases the busy type gets. */
const OPEN_SEEDED = 3

let api: APIRequestContext
let token: string
let before: Record<string, any>
let after: Record<string, any>

/**
 * Today plus an offset, as YYYY-MM-DD.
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
 * Open the Dashboard on a hard load and wait for the status chart to draw.
 *
 * @param page The page.
 */
async function openDashboard(page: Page): Promise<void> {
	await page.goto(DASHBOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(
		widget(page, 'kpi-open-cases').locator('.cn-kpi-card__value'),
	).toHaveText(/\d/, { timeout: 30_000 })
	await expect(bar(page, 'cases-by-status', OPEN_STATUS)).toHaveCount(1, {
		timeout: 30_000,
	})
}

/**
 * The bar of a bar-list chart whose label is exactly the given text.
 *
 * @param page  The page.
 * @param id    The chart widget id.
 * @param label The bar's label.
 * @return The bar row.
 */
function bar(page: Page, id: string, label: string): Locator {
	return widget(page, id)
		.locator('.cn-chart-widget__bar-row')
		.filter({
			has: page.locator('.cn-chart-widget__bar-label', {
				hasText: new RegExp(
					`^\\s*${label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*$`,
				),
			}),
		})
}

/**
 * Assert a quiet label draws no bar with cases: the scenario allows the bar
 * to be omitted or drawn with "0", never with a count.
 *
 * @param page  The page.
 * @param id    The chart widget id.
 * @param label The quiet label.
 */
async function expectNoCountedBar(
	page: Page,
	id: string,
	label: string,
): Promise<void> {
	const quiet = bar(page, id, label)
	const drawn = await quiet.count()
	if (drawn > 0) {
		await expect(quiet.locator('.cn-chart-widget__bar-value')).toHaveText(
			/^\s*0\s*$/,
		)
	}
	expect(drawn, `${label} is drawn at most once`).toBeLessThanOrEqual(1)
}

test.describe('dashboard closed cases and quiet bars', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		before = await readKpis()

		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Druk`,
			identifier: `${RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]+/g, '-')}-druk`,
			description:
				'Case type seeded by the dashboard closed-and-quiet e2e spec.',
			isDraft: false,
		})
		const caseTypeId = objectId(caseType)
		const open = await createObject(api, token, 'statusType', {
			name: OPEN_STATUS,
			caseType: caseTypeId,
			order: 1,
			isFinal: false,
		})
		const second = await createObject(api, token, 'statusType', {
			name: SECOND_STATUS,
			caseType: caseTypeId,
			order: 2,
			isFinal: false,
		})
		const quiet = await createObject(api, token, 'statusType', {
			name: QUIET_STATUS,
			caseType: caseTypeId,
			order: 3,
			isFinal: false,
		})
		const done = await createObject(api, token, 'statusType', {
			name: DONE_STATUS,
			caseType: caseTypeId,
			order: 4,
			isFinal: true,
		})
		await seedLinearLifecycle(api, token, caseTypeId, [
			objectId(open),
			objectId(second),
			objectId(quiet),
			objectId(done),
		])

		for (let n = 1; n <= OPEN_SEEDED; n++) {
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Druk zaak ${n}`,
				caseType: caseTypeId,
				status: objectId(open),
				startDate: day(),
			})
		}
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Druk zaak verder`,
			caseType: caseTypeId,
			status: objectId(second),
			startDate: day(),
		})
		for (const [n, days] of CLOSED_DAYS.entries()) {
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Druk afgerond ${n + 1}`,
				caseType: caseTypeId,
				status: objectId(done),
				startDate: day(-days),
				endDate: day(),
			})
		}

		// Published, with a starting status, and never given a case.
		const quietType = await createObject(api, token, 'caseType', {
			title: QUIET_TYPE,
			identifier: `${RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]+/g, '-')}-zonder-zaken`,
			description:
				'Case type without cases, seeded by the dashboard closed-and-quiet e2e spec.',
			isDraft: false,
		})
		const quietTypeId = objectId(quietType)
		const quietStart = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Start zonder zaken`,
			caseType: quietTypeId,
			order: 1,
			isFinal: false,
		})
		await seedLinearLifecycle(api, token, quietTypeId, [objectId(quietStart)])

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

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-001c-completed-this-month-with-average-processing-days
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-011a-average-processing-time-calculation
	test('Completed this month counts the cases closed this month and says their average lead time', async ({
		page,
	}) => {
		expect(
			after.completedCount - before.completedCount,
			'both cases closed today count',
		).toBe(CLOSED_DAYS.length)

		const own =
			CLOSED_DAYS.reduce((sum, days) => sum + days, 0) / CLOSED_DAYS.length
		const average = Number(after.avgProcessingDays)
		if (before.completedCount === 0) {
			expect(average, 'only this run closed a case this month').toBe(own)
		} else {
			const earlier =
				before.avgProcessingDays === null
					? own
					: Number(before.avgProcessingDays)
			expect(
				average,
				"the average moved towards this run's own",
			).toBeGreaterThanOrEqual(Math.min(earlier, own) - 0.1)
			expect(average).toBeLessThanOrEqual(Math.max(earlier, own) + 0.1)
		}

		await openDashboard(page)
		const tile = widget(page, 'kpi-completed')
		await expect(tile.locator('.cn-kpi-card__value')).toHaveText(
			String(after.completedCount),
		)
		// The caption interpolates the endpoint's average as it answers it.
		await expect(tile).toContainText(String(after.avgProcessingDays))
		await expect(tile).toContainText(
			/days on average|dagen gemiddeld|gemiddeld/i,
		)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-002b-statuses-with-zero-cases
	test('a status no case is in draws no counted bar', async ({ page }) => {
		await openDashboard(page)
		await expect(
			bar(page, 'cases-by-status', OPEN_STATUS).locator(
				'.cn-chart-widget__bar-value',
			),
		).toHaveText(String(OPEN_SEEDED))
		await expectNoCountedBar(page, 'cases-by-status', QUIET_STATUS)
		// The closed cases are not open work: their final status is not a bar either.
		await expectNoCountedBar(page, 'cases-by-status', DONE_STATUS)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-002d-status-chart-bars-share-one-colour
	test('every Cases by status bar is the same colour, with its label, its count and enough contrast', async ({
		page,
	}) => {
		await openDashboard(page)
		const rows = widget(page, 'cases-by-status').locator(
			'.cn-chart-widget__bar-row',
		)
		await expect(bar(page, 'cases-by-status', SECOND_STATUS)).toHaveCount(1)
		expect(
			await rows.count(),
			'the chart draws more than one bar',
		).toBeGreaterThan(1)

		const drawn = await rows.evaluateAll((elements) => {
			/**
			 * An rgb()/rgba() colour as numbers.
			 *
			 * @param value The CSS colour.
			 * @return [r, g, b, a].
			 */
			function parse(value: string): number[] {
				const parts = (value.match(/[\d.]+/g) ?? []).map(Number)
				return [parts[0] ?? 0, parts[1] ?? 0, parts[2] ?? 0, parts[3] ?? 1]
			}
			/**
			 * The colour an element's background really shows: its own
			 * colour laid over the first opaque background above it.
			 *
			 * @param element The element.
			 * @return [r, g, b].
			 */
			function shown(element: Element): number[] {
				const layers: number[][] = []
				let node: Element | null = element
				while (node) {
					const colour = parse(getComputedStyle(node).backgroundColor)
					if (colour[3] > 0) {
						layers.push(colour)
						if (colour[3] >= 1) {
							break
						}
					}
					node = node.parentElement
				}
				let result = [255, 255, 255]
				for (const [r, g, b, a] of layers.reverse()) {
					result = [
						r * a + result[0] * (1 - a),
						g * a + result[1] * (1 - a),
						b * a + result[2] * (1 - a),
					]
				}
				return result
			}
			return elements.map((row) => {
				const fill = row.querySelector(
					'.cn-chart-widget__bar-fill',
				) as HTMLElement
				const track = row.querySelector(
					'.cn-chart-widget__bar-track',
				) as HTMLElement
				return {
					label:
						row
							.querySelector('.cn-chart-widget__bar-label')
							?.textContent?.trim() ?? '',
					value:
						row
							.querySelector('.cn-chart-widget__bar-value')
							?.textContent?.trim() ?? '',
					fillCss: getComputedStyle(fill).backgroundColor,
					fill: shown(fill),
					track: shown(track),
				}
			})
		})

		const colours = new Set(drawn.map((row) => row.fillCss))
		expect(
			[...colours],
			`one colour for every bar: ${JSON.stringify(drawn.map((row) => [row.label, row.fillCss]))}`,
		).toHaveLength(1)

		/**
		 * WCAG relative luminance.
		 *
		 * @param rgb [r, g, b] 0-255.
		 * @return The luminance.
		 */
		const luminance = (rgb: number[]): number => {
			const [r, g, b] = rgb.map((channel) => {
				const c = channel / 255
				return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4
			})
			return 0.2126 * r + 0.7152 * g + 0.0722 * b
		}
		for (const row of drawn) {
			expect(row.label, 'each bar names its status').not.toBe('')
			expect(row.value, `${row.label} says its count`).toMatch(/^\d+$/)
			const [light, dark] = [luminance(row.fill), luminance(row.track)].sort(
				(a, b) => b - a,
			)
			const ratio = (light + 0.05) / (dark + 0.05)
			expect(
				ratio,
				`${row.label}: bar against its track`,
			).toBeGreaterThanOrEqual(3)
		}
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-003b-case-type-with-no-open-cases
	test('a published case type without open cases draws no counted bar', async ({
		page,
	}) => {
		await openDashboard(page)
		await expect(
			bar(page, 'cases-by-type', `${RUN_PREFIX} Druk`).locator(
				'.cn-chart-widget__bar-value',
			),
		).toHaveText(String(OPEN_SEEDED + 1), { timeout: 30_000 })
		await expectNoCountedBar(page, 'cases-by-type', QUIET_TYPE)
	})
})
