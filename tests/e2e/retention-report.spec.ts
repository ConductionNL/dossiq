/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The retention report is reached from the Archiving card on the reports
 * page, and its three figures are the ones GET /api/reports/retention gives
 * for the year on screen.
 *
 * What only a browser can show: that the card is a link to the report (it
 * used to say "not available yet"), that the page draws the endpoint's
 * figures, and that the year's cases are listed. The figures themselves are
 * RetentionReportTest's; this spec compares the screen with the endpoint, so
 * it holds on any caseload, empty or not.
 *
 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
 */

import { expect, test } from '@playwright/test'
import {
	dismissSupportDialog,
	navToRoute,
	PAGE_LOAD,
	trackDossiqErrors,
} from './helpers/nav.ts'

const RETENTION = '/index.php/apps/dossiq/api/reports/retention'

/** The stat widget ids of the page and the endpoint field each one shows. */
const FIGURES: Array<[string, 'toDestroy' | 'toTransfer' | 'overdue']> = [
	['retention-destroy', 'toDestroy'],
	['retention-transfer', 'toTransfer'],
	['retention-overdue', 'overdue'],
]

test.describe('Retention report', () => {
	// @e2e openspec/specs/retention-report/spec.md#opening-the-card
	test("the Archiving card opens the report, which shows the endpoint's figures", async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)

		await navToRoute(page, '/reports')
		const card = page.locator('a[href$="/reports/retention"]').first()
		await expect(card, 'the Archiving card links to the report').toBeVisible(
			PAGE_LOAD,
		)
		await dismissSupportDialog(page)
		await card.click()
		await expect(page).toHaveURL(/\/reports\/retention$/, PAGE_LOAD)

		const answer = await page.request.get(RETENTION, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(answer.ok(), `GET ${RETENTION} -> ${answer.status()}`).toBeTruthy()
		const report = await answer.json()

		for (const [widget, field] of FIGURES) {
			await expect(
				page.locator(
					`#cn-widget-wrapper-content-${widget} .cn-stat-widget__value`,
				),
				`${widget} shows ${field}`,
			).toHaveText(String(report[field]), PAGE_LOAD)
		}
		for (const row of report.cases as Array<{ identifier: string }>) {
			await expect(
				page.getByText(row.identifier, { exact: false }).first(),
			).toBeVisible()
		}

		expect(errors, 'no dossiq errors on the way').toEqual([])
	})
})
