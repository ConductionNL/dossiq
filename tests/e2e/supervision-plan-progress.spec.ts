/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The supervision plan page counts completed inspections from the field
 * inspections themselves (board DqSupervisionPlan), and "Suggest a schedule"
 * shows its dates without planning anything.
 *
 * The progress scenarios seed a plan for a past year the page's year select
 * offers (the current year back three): supervision-plan.spec.ts takes the
 * oldest one and the example sets plan the current and coming years, so no
 * other plan answers for it. Completed is read off `completedAt` on a field
 * inspection that names the category (SupervisionPlanProgress), which is what
 * the inspector's app writes when an inspection is finished.
 *
 * The proposal scenario needs working days left in its year, so it reads next
 * year's plan, seeding one when the stack has none.
 *
 * @spec openspec/specs/vth-module/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	getRequestToken,
	listObjects,
	objectId,
	patchObject,
	REGISTER,
	showObject,
} from './helpers/fixtures.ts'

const PAGE_YEAR = new Date().getFullYear() - 3
const NEXT_YEAR = new Date().getFullYear() + 1
const PAGE_URL = `/index.php/apps/${REGISTER}/inspection-plan`

/** The three categories of the spec's 2026 plan, with what is planned and completed. */
const CATEGORIES = [
	{ name: 'Hospitality', order: 1, planned: 40, done: 15, hoursPerInspection: 4 },
	{ name: 'Construction', order: 2, planned: 60, done: 22, hoursPerInspection: 6 },
	{ name: 'Environment', order: 3, planned: 50, done: 18, hoursPerInspection: 5 },
]

/**
 * Open the page on a year.
 *
 * @param page The page.
 * @param year The year to choose in the year select.
 */
async function openYear(page: Page, year: number): Promise<void> {
	await page.goto(PAGE_URL)
	await page.getByRole('combobox', { name: 'Year' }).click()
	await page.getByRole('option', { name: String(year), exact: true }).click()
	await expect(
		page.getByRole('heading', { name: `Supervision plan ${year}` }),
	).toBeVisible({ timeout: 20000 })
}

/**
 * The per-category card's row of a category.
 *
 * @param page The page.
 * @param name The category name.
 */
function categoryRow(page: Page, name: string) {
	return page
		.getByRole('region', { name: 'Planned and completed per category' })
		.getByRole('listitem')
		.filter({ has: page.getByRole('meter', { name }) })
}

test.describe('Supervision plan: completed is counted from the inspections', () => {
	test.describe.configure({ mode: 'serial' })

	let token = ''
	const made: Array<[string, string]> = []
	let planId = ''
	const categoryIds: Record<string, string> = {}
	let stillPlanned = ''

	test.beforeAll(async ({ request }) => {
		token = await getRequestToken(request)
		const plan = await createObject(request, token, 'supervisionPlan', {
			title: `Supervision plan ${PAGE_YEAR}`,
			year: PAGE_YEAR,
			capacityHours: 1600,
		})
		planId = objectId(plan)
		made.push(['supervisionPlan', planId])
		for (const { done, ...category } of CATEGORIES) {
			const row = await createObject(
				request,
				token,
				'supervisionPlanCategory',
				{ plan: planId, ...category },
			)
			categoryIds[category.name] = objectId(row)
			made.push(['supervisionPlanCategory', objectId(row)])
			for (let i = 0; i < done; i++) {
				const inspection = await createObject(
					request,
					token,
					'fieldInspection',
					{
						caseRef: `e2e-supervision-${PAGE_YEAR}`,
						inspectorRef: 'admin',
						status: 'synced',
						planCategory: objectId(row),
						scheduledAt: `${PAGE_YEAR}-0${1 + (i % 9)}-10T09:00:00+00:00`,
						completedAt: `${PAGE_YEAR}-0${1 + (i % 9)}-10T11:00:00+00:00`,
					},
				)
				made.push(['fieldInspection', objectId(inspection)])
			}
		}
		// A construction inspection that is still planned: the second scenario completes it.
		const open = await createObject(request, token, 'fieldInspection', {
			caseRef: `e2e-supervision-${PAGE_YEAR}`,
			inspectorRef: 'admin',
			status: 'planned',
			planCategory: categoryIds.Construction,
			scheduledAt: `${PAGE_YEAR}-11-03T09:00:00+00:00`,
		})
		stillPlanned = objectId(open)
		made.push(['fieldInspection', stillPlanned])
	})

	test.afterAll(async ({ request }) => {
		for (const [schema, id] of made.reverse()) {
			await deleteObject(request, token, schema, id)
		}
	})

	// @e2e vth-module::the-plan-shows-its-progress-per-category
	test('the page shows Scheduled 150, Completed 55 and a bar per category', async ({
		page,
	}) => {
		await openYear(page, PAGE_YEAR)

		await expect(
			page.getByRole('region', { name: 'Scheduled', exact: true }),
		).toHaveText(
			/^Scheduled\s*150\s*40 hospitality · 60 construction · 50 environment$/,
			{ timeout: 20000 },
		)
		// One planned construction inspection is neither completed nor cancelled.
		await expect(
			page.getByRole('region', { name: 'Completed', exact: true }),
		).toHaveText(/^Completed\s*55\s*0 cancelled, 95 still to do$/)

		await expect(categoryRow(page, 'Hospitality')).toContainText('15 of 40')
		await expect(categoryRow(page, 'Construction')).toContainText('22 of 60')
		await expect(categoryRow(page, 'Environment')).toContainText('18 of 50')
	})

	// @e2e vth-module::a-completed-inspection-counts-at-once
	test('completing a planned construction inspection counts on the page without editing the plan', async ({
		page,
		request,
	}) => {
		const planBefore = await showObject(request, 'supervisionPlan', planId)
		const categoryBefore = await showObject(
			request,
			'supervisionPlanCategory',
			categoryIds.Construction,
		)

		await openYear(page, PAGE_YEAR)
		await expect(categoryRow(page, 'Construction')).toContainText('22 of 60', {
			timeout: 20000,
		})

		// The inspector finishes the visit: the inspection carries its completion time.
		await patchObject(request, token, 'fieldInspection', stillPlanned, {
			status: 'synced',
			completedAt: `${PAGE_YEAR}-11-03T11:30:00+00:00`,
		})

		await openYear(page, PAGE_YEAR)
		await expect(categoryRow(page, 'Construction')).toContainText('23 of 60', {
			timeout: 20000,
		})
		await expect(categoryRow(page, 'Hospitality')).toContainText('15 of 40')
		await expect(
			page.getByRole('region', { name: 'Completed', exact: true }),
		).toHaveText(/^Completed\s*56\s*0 cancelled, 94 still to do$/)

		// Nobody edited the plan or its category.
		const planAfter = await showObject(request, 'supervisionPlan', planId)
		const categoryAfter = await showObject(
			request,
			'supervisionPlanCategory',
			categoryIds.Construction,
		)
		expect(planAfter.capacityHours).toBe(planBefore.capacityHours)
		expect(categoryAfter.planned).toBe(categoryBefore.planned)
		expect(categoryAfter['@self']?.updated ?? categoryAfter.updated).toBe(
			categoryBefore['@self']?.updated ?? categoryBefore.updated,
		)
	})
})

test.describe('Supervision plan: the suggested schedule waits for approval', () => {
	let token = ''
	const made: Array<[string, string]> = []

	test.beforeAll(async ({ request }) => {
		token = await getRequestToken(request)
		const res = await request.get(
			`/index.php/apps/${REGISTER}/api/supervision-plans/year/${NEXT_YEAR}/progress`,
		)
		if (res.status() === 404) {
			const plan = await createObject(request, token, 'supervisionPlan', {
				title: `Supervision plan ${NEXT_YEAR}`,
				year: NEXT_YEAR,
				capacityHours: 1600,
			})
			made.push(['supervisionPlan', objectId(plan)])
			const categories = [
				{
					name: 'Hospitality',
					order: 1,
					planned: 40,
					hoursPerInspection: 4,
					riskFrequency: [
						{ profile: 'high', objects: 10, visitsPerYear: 2 },
					],
				},
				{
					name: 'Construction',
					order: 2,
					planned: 60,
					hoursPerInspection: 6,
					riskFrequency: [
						{ profile: 'medium', objects: 30, visitsPerYear: 1 },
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

	// @e2e vth-module::the-proposal-waits-for-approval
	test('Suggest a schedule shows the proposed dates per category and plans no inspection', async ({
		page,
		request,
	}) => {
		const proposal = await (
			await request.get(
				`/index.php/apps/${REGISTER}/api/supervision-plans/year/${NEXT_YEAR}/schedule-proposal`,
			)
		).json()
		const names: string[] = proposal.categories
			.filter((row: any) => Number(row.proposed) > 0)
			.map((row: any) => row.name)
		expect(names.length).toBeGreaterThan(0)
		const inspectionsBefore = (await listObjects(request, 'fieldInspection'))
			.length

		await openYear(page, NEXT_YEAR)
		const table = page
			.locator('table')
			.filter({ has: page.getByRole('columnheader', { name: 'First visit' }) })
			.first()
		await expect(table.getByRole('columnheader')).toHaveText(
			[
				'Category',
				'Demanded by risk',
				'Proposed',
				'First visit',
				'Last visit',
			],
			{ timeout: 20000 },
		)
		for (const name of names) {
			const row = table.getByRole('row').filter({ hasText: name }).first()
			await expect(row).toBeVisible()
			// The first and last visit are dates in the plan's year.
			await expect(row).toContainText(String(NEXT_YEAR))
		}

		// Choosing Suggest a schedule hands over the proposal; it plans nothing.
		const download = page
			.waitForEvent('download', { timeout: 20000 })
			.catch(() => null)
		await page
			.getByRole('link', { name: 'Suggest a schedule' })
			.or(page.getByRole('button', { name: 'Suggest a schedule' }))
			.first()
			.click()
		await download
		expect((await listObjects(request, 'fieldInspection')).length).toBe(
			inspectionsBefore,
		)
		const again = await (
			await request.get(
				`/index.php/apps/${REGISTER}/api/supervision-plans/year/${NEXT_YEAR}/schedule-proposal`,
			)
		).json()
		expect(again.written).toBe(false)
	})
})
