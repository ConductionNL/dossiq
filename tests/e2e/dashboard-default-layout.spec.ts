/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard's default arrangement, read from where the cards are DRAWN
 * (board DqDashboard, REQ-DASH-014 as amended to the shipped page): a header
 * with New case and an Actions menu holding Refresh, then five KPI cards in
 * one row (Open cases and Overdue wider than the other three), the two charts
 * side by side, Stuck cases, Cases you follow and Recently opened in a row of
 * three, and the domain rows below all of that. On a phone-wide window the
 * grid falls back to one column.
 *
 * Positions are measured on the rendered boxes, not on GridStack's gs-*
 * attributes: an attribute can say six columns while a stylesheet draws
 * something else, and the reader sees the drawing.
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-014-dashboard-layout-mvp
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { REGISTER } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = `/apps/${REGISTER}/dashboard`

const KPIS = [
	'kpi-open-cases',
	'kpi-overdue',
	'kpi-completed',
	'kpi-my-tasks',
	'kpi-sla-compliance',
]
const CHARTS = ['cases-by-status', 'cases-by-type']
const LISTS = ['stalled-cases', 'favourite-cases', 'recent-cases']

type Box = { x: number; y: number; width: number; height: number }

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
 * The drawn boxes of a row of widgets, in the order given.
 *
 * @param page The page.
 * @param ids  The widget ids.
 * @return Their boxes.
 */
async function boxes(page: Page, ids: string[]): Promise<Box[]> {
	const out: Box[] = []
	for (const id of ids) {
		const item = widget(page, id)
		await expect(item, `${id} is on the Dashboard`).toBeVisible({
			timeout: 30_000,
		})
		const box = await item.boundingBox()
		expect(box, `${id} has a drawn box`).not.toBeNull()
		out.push(box as Box)
	}
	return out
}

/**
 * Assert a set of boxes forms one row, left to right in the given order.
 *
 * @param row   The boxes.
 * @param label What the row is, for the message.
 */
function expectOneRowInOrder(row: Box[], label: string): void {
	for (let i = 1; i < row.length; i++) {
		expect(
			Math.abs(row[i].y - row[0].y),
			`${label}: card ${i + 1} on the same line as the first`,
		).toBeLessThan(2)
		expect(
			row[i].x,
			`${label}: card ${i + 1} right of card ${i}`,
		).toBeGreaterThan(row[i - 1].x + row[i - 1].width - 2)
	}
}

/**
 * Open the Dashboard at a given width and wait for the KPI row to draw.
 *
 * @param page  The page.
 * @param width The window width.
 */
async function openDashboard(page: Page, width: number): Promise<void> {
	await page.setViewportSize({ width, height: 1000 })
	await page.goto(DASHBOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(
		widget(page, 'kpi-open-cases').locator('.cn-kpi-card__value'),
	).toHaveText(/\d/, { timeout: 30_000 })
}

test.describe("the Dashboard's default layout", () => {
	test.setTimeout(120_000)

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-014a-default-layout-structure
	test('header, KPI row, charts, lists and domain rows in that order, and one column on a phone', async ({
		page,
	}) => {
		await openDashboard(page, 1440)

		// 1. The header: the page title, New case, and an Actions menu with Refresh.
		await expect(
			page
				.getByRole('heading', { level: 1 })
				.or(page.getByRole('heading', { level: 2 }))
				.first(),
		).toHaveText(/^\s*Dashboard\s*$/)
		const newCase = page.getByRole('button', { name: /^New case$/ })
		await expect(newCase).toBeVisible()
		const kpiRow = await boxes(page, KPIS)
		const header = await newCase.boundingBox()
		expect(
			header!.y + header!.height,
			'New case sits above the KPI row',
		).toBeLessThanOrEqual(kpiRow[0].y)
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await expect(page.getByRole('menuitem', { name: /Refresh/ })).toBeVisible()
		await page.keyboard.press('Escape')

		// 2. Five KPI cards in one row; Open cases and Overdue 3 columns, the rest 2.
		expectOneRowInOrder(kpiRow, 'KPI row')
		const unit = kpiRow[2].width / 2
		expect(kpiRow[0].width / unit, 'Open cases spans three columns').toBeCloseTo(
			3,
			0,
		)
		expect(kpiRow[1].width / unit, 'Overdue spans three columns').toBeCloseTo(
			3,
			0,
		)
		expect(
			kpiRow[3].width,
			'My tasks as wide as Completed this month',
		).toBeCloseTo(kpiRow[2].width, 0)
		expect(
			kpiRow[4].width,
			'SLA compliance as wide as Completed this month',
		).toBeCloseTo(kpiRow[2].width, 0)

		// 3. The two charts side by side, half the width each, below the KPI row.
		const charts = await boxes(page, CHARTS)
		expectOneRowInOrder(charts, 'chart row')
		expect(charts[0].y, 'charts below the KPI row').toBeGreaterThanOrEqual(
			kpiRow[0].y + kpiRow[0].height,
		)
		expect(
			charts[0].width / unit,
			'Cases by status spans six columns',
		).toBeCloseTo(6, 0)
		expect(
			charts[1].width,
			'Cases by type as wide as Cases by status',
		).toBeCloseTo(charts[0].width, 0)

		// 4. Stuck cases, Cases you follow and Recently opened, four columns each.
		const lists = await boxes(page, LISTS)
		expectOneRowInOrder(lists, 'list row')
		expect(lists[0].y, 'lists below the charts').toBeGreaterThanOrEqual(
			charts[0].y + charts[0].height,
		)
		for (const [i, box] of lists.entries()) {
			expect(box.width / unit, `${LISTS[i]} spans four columns`).toBeCloseTo(
				4,
				0,
			)
		}

		// 5. Every other card the page draws sits below those three rows.
		const listBottom = lists[0].y + lists[0].height
		const others = await page.locator('.grid-stack-item').evaluateAll(
			(els, known) =>
				els
					.filter(
						(el) => !known.includes(el.getAttribute('aria-label') ?? ''),
					)
					.map((el) => ({
						id: el.getAttribute('aria-label'),
						y: el.getBoundingClientRect().y + window.scrollY,
					})),
			[...KPIS, ...CHARTS, ...LISTS],
		)
		const scroll = await page.evaluate(() => window.scrollY)
		for (const other of others) {
			expect(
				other.y - scroll,
				`${other.id} sits below the list row`,
			).toBeGreaterThanOrEqual(listBottom - 2)
		}

		// Responsive: on a phone-wide window every card takes the full width, stacked.
		await openDashboard(page, 480)
		const stacked = await boxes(page, [...KPIS, ...CHARTS, ...LISTS])
		for (let i = 1; i < stacked.length; i++) {
			expect(
				Math.abs(stacked[i].x - stacked[0].x),
				'one column: same left edge',
			).toBeLessThan(2)
			expect(stacked[i].width, 'one column: same width').toBeCloseTo(
				stacked[0].width,
				0,
			)
			expect(
				stacked[i].y,
				'one column: each card below the previous one',
			).toBeGreaterThanOrEqual(stacked[i - 1].y + stacked[i - 1].height - 2)
		}
	})
})
