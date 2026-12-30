/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Milestone progress where a handler and a coordinator read it: the Milestones
 * column on All cases, and the Milestone progress figures and the Cases per
 * milestone bars on the Dashboard (board DqZaken "Mijlpalen op de rij", board
 * DqDashboard "Mijlpaalvoortgang").
 *
 * The run seeds two case types of its own, one with three milestones and one
 * with two, and reaches milestones through dossiq's own mark endpoint, the
 * path a handler's click takes. That is also what makes the list line appear:
 * CaseMilestoneProgressListener writes `case.milestoneProgress` when a
 * milestone record is saved, so a record written any other way would test a
 * column nobody fills.
 *
 * The Dashboard figures count every open case the reader may read, not only
 * this run's. So the figures on screen are compared with what
 * /api/milestones/board answers for the same reader, and this run's own
 * contribution (one late case, one case on schedule) is asserted on the bars,
 * which carry this run's labels.
 *
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-cases-must-display-visual-milestone-progress-indicators
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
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
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const CASES_URL = `${APP_URL}cases`
const DASHBOARD_URL = `${APP_URL}dashboard`
const API = `/index.php/apps/${REGISTER}/api`

let api: APIRequestContext
let token: string

/** The three milestones of the permit type, in order. */
const PERMIT = ['Aanvraag ontvangen', 'Documenten compleet', 'Besluit genomen'].map(
	(label) => `${RUN_PREFIX} ${label}`,
)
/** The two milestones of the report type, in order. */
const REPORT = ['Melding ontvangen', 'Melding afgehandeld'].map(
	(label) => `${RUN_PREFIX} ${label}`,
)

const TITLES = {
	oneOfThree: `${RUN_PREFIX} Vergunning halverwege`,
	allThree: `${RUN_PREFIX} Vergunning klaar`,
	none: `${RUN_PREFIX} Vergunning laat`,
	oneOfTwo: `${RUN_PREFIX} Melding halverwege`,
}

/** Case type title per seeded type, for the case list's case-type filter. */
const TYPE_TITLES = {
	permit: `${RUN_PREFIX} Mijlpalen vergunning`,
	report: `${RUN_PREFIX} Mijlpalen melding`,
}

/**
 * Today as YYYY-MM-DD, the form a case's start date is stored in.
 *
 * @return The date.
 */
function today(): string {
	return new Date().toISOString().slice(0, 10)
}

/**
 * Seed a published case type with ordered milestone definitions.
 *
 * @param title  The case type's title.
 * @param labels The milestone labels, in order.
 * @param days   Expected working days per milestone, counted from the case start.
 * @return The case type id and the definition ids in order.
 */
async function seedTypeWithMilestones(
	title: string,
	labels: string[],
	days: number[],
): Promise<{ id: string; definitions: string[] }> {
	const type = await createObject(api, token, 'caseType', {
		title,
		identifier: title.toLowerCase().replace(/[^a-z0-9]+/g, '-'),
		description: 'Case type seeded by the milestone progress e2e spec.',
		isDraft: false,
	})
	const id = objectId(type)
	const definitions: string[] = []
	for (const [index, label] of labels.entries()) {
		const definition = await createObject(api, token, 'milestoneDefinition', {
			caseType: id,
			identifier: label.toLowerCase().replace(/[^a-z0-9]+/g, '-'),
			label,
			order: index + 1,
			expectedDurationWorkingDays: days[index],
		})
		definitions.push(objectId(definition))
	}
	return { id, definitions }
}

/**
 * Reach a milestone on a case through dossiq's mark endpoint.
 *
 * @param caseId       The case.
 * @param definitionId The milestone definition.
 */
async function reach(caseId: string, definitionId: string): Promise<void> {
	const response = await api.post(
		`${API}/cases/${caseId}/milestones/${definitionId}/mark`,
		{
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: {},
		},
	)
	expect(
		response.status(),
		`mark ${definitionId} on ${caseId}: ${await response.text()}`,
	).toBe(200)
	const body = await response.json()
	trackCreatedObject('milestoneRecord', String(body.id))
}

/**
 * What /api/milestones/board answers for the signed-in reader.
 *
 * @return The figures and the bars.
 */
async function readBoard(): Promise<any> {
	const response = await api.get(`${API}/milestones/board`, {
		headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
	})
	expect(
		response.status(),
		`GET /api/milestones/board: ${await response.text()}`,
	).toBe(200)
	return response.json()
}

/**
 * Open a page and clear the support dialog that masks it.
 *
 * @param page The page.
 * @param url  Where to go.
 */
async function visit(page: Page, url: string): Promise<void> {
	await page.goto(url, PAGE_LOAD)
	await dismissSupportDialog(page)
}

/**
 * The All cases row of one seeded case.
 *
 * @param page  The page.
 * @param title The case title.
 * @return The row.
 */
function caseRow(page: Page, title: string): Locator {
	return page
		.getByTestId('cn-object-list-table')
		.getByRole('row')
		.filter({ hasText: title })
}

/**
 * The text in a row's Milestones cell.
 *
 * @param page  The page.
 * @param title The case title.
 * @return The cell's trimmed text.
 */
async function milestoneCell(page: Page, title: string): Promise<string> {
	const table = page.getByTestId('cn-object-list-table')
	const headers = await table.getByRole('columnheader').allInnerTexts()
	const column = headers.findIndex((text) =>
		/^(Milestones|Mijlpalen)$/.test(text.trim()),
	)
	expect(
		column,
		`All cases should have a Milestones column, has ${headers.join(' | ')}`,
	).toBeGreaterThanOrEqual(0)
	const cell = caseRow(page, title).getByRole('cell').nth(column)
	return (await cell.innerText()).trim()
}

/**
 * Narrow All cases to one of this run's case types through the sidebar's
 * case-type filter, so a busy instance's other cases cannot push the rows off
 * the first page.
 *
 * @param page  The page.
 * @param title The case type title.
 */
async function narrowToType(page: Page, title: string): Promise<void> {
	const name = new RegExp(
		`^${title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(\\s+\\d+)?$`,
	)
	const facet = page
		.getByRole('button', { name })
		.or(page.getByRole('checkbox', { name }))
		.first()
	if ((await facet.isVisible()) === false) {
		await page
			.getByRole('button', { name: /^(Filter|Filteren)\b/ })
			.first()
			.click()
	}
	await expect(
		facet,
		`the sidebar should offer the case type ${title}`,
	).toBeVisible({ timeout: 30_000 })
	await facet.click()
}

test.describe('milestone progress on All cases and the Dashboard', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(180_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		// Permit: the first milestone is due the day the case starts, the
		// second five working days later, the third a year on.
		const permit = await seedTypeWithMilestones(
			TYPE_TITLES.permit,
			PERMIT,
			[0, 5, 260],
		)
		// Report: two milestones, so its line counts to two.
		const report = await seedTypeWithMilestones(
			TYPE_TITLES.report,
			REPORT,
			[5, 260],
		)

		const oneOfThree = objectId(
			await seedCase(api, token, {
				title: TITLES.oneOfThree,
				caseType: permit.id,
				startDate: today(),
			}),
		)
		const allThree = objectId(
			await seedCase(api, token, {
				title: TITLES.allThree,
				caseType: permit.id,
				startDate: today(),
			}),
		)
		// Started months ago and nothing reached: waits at the first
		// milestone, long past its date.
		await seedCase(api, token, {
			title: TITLES.none,
			caseType: permit.id,
			startDate: '2026-01-05',
		})
		const oneOfTwo = objectId(
			await seedCase(api, token, {
				title: TITLES.oneOfTwo,
				caseType: report.id,
				startDate: today(),
			}),
		)

		await reach(oneOfThree, permit.definitions[0])
		for (const definition of permit.definitions) {
			await reach(allThree, definition)
		}
		await reach(oneOfTwo, report.definitions[0])
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token, [
			'milestoneRecord',
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'milestoneDefinition',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e milestone-tracking::progress-indicator-in-case-list-view
	test('All cases shows reached of total and the last milestone reached', async ({
		page,
	}) => {
		await visit(page, CASES_URL)
		await narrowToType(page, TYPE_TITLES.permit)
		await expect(caseRow(page, TITLES.oneOfThree)).toBeVisible({
			timeout: 30_000,
		})
		await expect(caseRow(page, TITLES.allThree)).toBeVisible()
		await expect(caseRow(page, TITLES.none)).toBeVisible()

		// One of three: the counter and the label of the milestone reached.
		expect(await milestoneCell(page, TITLES.oneOfThree)).toBe(`1/3 ${PERMIT[0]}`)
		// All three: only the counter and a check mark, no label.
		expect(await milestoneCell(page, TITLES.allThree)).toBe('3/3 ✓')
		// None reached: no line, only the table's own empty-cell dash.
		expect(await milestoneCell(page, TITLES.none)).toMatch(/^—?$/)
	})

	// @e2e milestone-tracking::different-zaaktypes-have-different-milestones
	test("each case counts against its own case type's milestones", async ({
		page,
	}) => {
		await visit(page, CASES_URL)
		await narrowToType(page, TYPE_TITLES.report)
		await expect(caseRow(page, TITLES.oneOfTwo)).toBeVisible({ timeout: 30_000 })
		// Two milestones on this type, so the step count is two, not three.
		expect(await milestoneCell(page, TITLES.oneOfTwo)).toBe(`1/2 ${REPORT[0]}`)
	})

	// @e2e milestone-tracking::milestone-completion-rate-kpi-card
	test('the Dashboard shows cases on schedule, cases with a late milestone and the on-time share', async ({
		page,
	}) => {
		const board = await readBoard()
		// This run alone put one case behind its milestone.
		expect(
			board.late,
			"the board should count this run's late case",
		).toBeGreaterThanOrEqual(1)

		await visit(page, DASHBOARD_URL)
		const card = page.locator('[data-cn-widget-id="milestone-figures"]')
		await card.scrollIntoViewIfNeeded({ timeout: 30_000 })
		await expect(card).toContainText(/Milestone progress|Mijlpaalvoortgang/, {
			timeout: 30_000,
		})

		// One stat cell per figure: its label and its value.
		const cellOf = (label: RegExp): Locator =>
			card
				.locator('.cn-stat-grid__cell')
				.filter({ has: page.getByText(label) })
		await expect(cellOf(/^(On schedule|Op schema)$/)).toContainText(
			String(board.onSchedule),
		)
		await expect(cellOf(/^(Late milestone|Mijlpaal te laat)$/)).toContainText(
			String(board.late),
		)
		await expect(cellOf(/^(On time|Op tijd)$/)).toContainText(
			`${board.onTimePercent}%`,
		)
	})

	// @e2e milestone-tracking::milestone-funnel-visualization
	test('the Dashboard shows how many cases wait at each milestone and marks the pile-up', async ({
		page,
	}) => {
		const board = await readBoard()
		await visit(page, DASHBOARD_URL)
		const bars = page.locator('[data-cn-widget-id="milestone-progress"]')
		await bars.scrollIntoViewIfNeeded({ timeout: 30_000 })

		// The late permit case waits at the first milestone; the one halfway
		// waits at the second; the report waits at its second. The case with
		// every milestone reached waits at none and has no bar.
		const bar = (label: string): Locator =>
			bars.getByRole('listitem').filter({ hasText: label })
		// The count is the row's trailing figure, after the label.
		const waits = (label: string, count: number): RegExp =>
			new RegExp(
				`${label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\D*${count}(\\s*(Pile-up|Opstopping))?\\s*$`,
			)
		await expect(bar(PERMIT[0])).toHaveText(waits(PERMIT[0], 1), {
			timeout: 30_000,
		})
		await expect(bar(PERMIT[1])).toHaveText(waits(PERMIT[1], 1))
		await expect(bar(REPORT[1])).toHaveText(waits(REPORT[1], 1))
		await expect(bar(PERMIT[2])).toHaveCount(0)

		// The bar with the most late cases is marked as the pile-up, and only it.
		const pileUp = (
			board.milestones as Array<{ label: string; pileUp: boolean }>
		).find((row) => row.pileUp)
		expect(pileUp, 'a late case exists, so one bar is the pile-up').toBeTruthy()
		// Labels are per case type, so another type may show the same words:
		// exactly one bar carries the pill, and it has the pile-up's label.
		const marked = bars
			.getByRole('listitem')
			.filter({ hasText: /Pile-up|Opstopping/ })
		await expect(marked).toHaveCount(1)
		await expect(marked).toContainText(pileUp!.label)
	})
})
