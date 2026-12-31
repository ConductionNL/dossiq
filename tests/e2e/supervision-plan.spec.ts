/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The supervision plan page names the chosen year's plan in its header line
 * and says when each risk profile's objects come up next (board
 * DqSupervisionPlan).
 *
 * The API scenario seeds its plan for a year far ahead, so no other run's or
 * example set's plan answers for it, and its line carries no "as of" (a coming
 * year). The page offers only the years of its year select (the current year
 * back four, and next year), so the page scenario seeds the same plan for the
 * oldest year it offers: the example sets plan the current and coming years.
 * The next visits are read relative to today, so the spec asserts their shape
 * and that they add up to the profile's objects, never a month name.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */

import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	getRequestToken,
	objectId,
	REGISTER,
} from './helpers/fixtures.ts'

const YEAR = 2041

/** The oldest year the page's year select offers (pageFilters year, count 5). */
const PAGE_YEAR = new Date().getFullYear() - 4
const PAGE_URL = `/index.php/apps/${REGISTER}/inspection-plan`

test.describe('Supervision plan: the header line and the next inspections', () => {
	let token = ''
	const made: Array<[string, string]> = []

	test.beforeAll(async ({ request }) => {
		token = await getRequestToken(request)
		for (const year of [YEAR, PAGE_YEAR]) {
			const plan = await createObject(request, token, 'supervisionPlan', {
				title: `Supervision plan ${year}`,
				year,
				capacityHours: 400,
			})
			made.push(['supervisionPlan', objectId(plan)])
			const categories = [
				{
					name: 'Hospitality',
					order: 1,
					planned: 20,
					hoursPerInspection: 4,
					riskFrequency: [
						{ profile: 'high', objects: 12, visitsPerYear: 4 },
					],
				},
				{
					name: 'Construction',
					order: 2,
					planned: 24,
					hoursPerInspection: 6,
					riskFrequency: [
						{ profile: 'medium', objects: 24, visitsPerYear: 1 },
					],
				},
			]
			for (const category of categories) {
				const row = await createObject(
					request,
					token,
					'supervisionPlanCategory',
					{ plan: objectId(plan), ...category },
				)
				made.push(['supervisionPlanCategory', objectId(row)])
			}
		}
	})

	test.afterAll(async ({ request }) => {
		for (const [schema, id] of made.reverse()) {
			await deleteObject(request, token, schema, id)
		}
	})

	test('the progress answer words the plan and its next visits', async ({
		request,
	}) => {
		const res = await request.get(
			`/index.php/apps/${REGISTER}/api/supervision-plans/year/${YEAR}/progress`,
		)
		expect(res.ok()).toBeTruthy()
		const figures = await res.json()
		expect(figures.description).toBe(
			'Annual supervision plan: 44 inspections across hospitality and construction',
		)

		const high = figures.riskProfiles.find((row: any) => row.profile === 'high')
		expect(high.nextVisits.map((visit: any) => visit.month)).toHaveLength(2)
		expect(high.nextInspections).toMatch(/^\d+ in \p{L}+, \d+ in \p{L}+$/u)
		const medium = figures.riskProfiles.find(
			(row: any) => row.profile === 'medium',
		)
		expect(
			medium.nextVisits.reduce(
				(sum: number, visit: any) => sum + visit.count,
				0,
			),
		).toBe(24)
		expect(medium.nextInspections).toMatch(/^(\d+ in \d{4}, )?\d+ in \d{4}$/)
	})

	test('the page shows the line for the chosen year and the Next inspection column', async ({
		page,
	}) => {
		await page.goto(PAGE_URL)
		// The year is a select on the description line (board DqSupervisionPlan).
		await page.getByRole('combobox', { name: 'Year' }).click()
		await page
			.getByRole('option', { name: String(PAGE_YEAR), exact: true })
			.click()
		await expect(
			page.getByRole('heading', { name: `Supervision plan ${PAGE_YEAR}` }),
		).toBeVisible({ timeout: 20000 })

		await expect(
			page.getByText(
				'Annual supervision plan: 44 inspections across hospitality and construction',
			),
		).toBeVisible({ timeout: 20000 })
		const risk = page
			.locator('table')
			.filter({ hasText: 'Next inspection' })
			.first()
		await expect(risk.getByRole('columnheader')).toHaveText([
			'Risk',
			'Frequency',
			'Objects',
			'Next inspection',
		])
		await expect(
			risk.getByRole('row').filter({ hasText: 'Medium' }),
		).toContainText(/\d+ in \d{4}/)
	})
})
