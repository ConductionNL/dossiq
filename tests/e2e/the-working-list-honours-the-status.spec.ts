/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the Cases list tells a handler about a case's state, read in the list
 * itself rather than off the record.
 *
 * lifecycle-acts-on-the-case.spec.ts proves the two facts are WRITTEN: a case
 * in a status marked hidden materialises `statusHiddenInLists`, and an
 * incomplete intake sets `isIncomplete`. Neither proves a handler sees the
 * consequence. The Overdue chip is a manifest filter of its own, and it is the
 * place a hidden case would leak back into a working list; the Incomplete
 * marker is a manifest row indicator, and a renamed field would leave every
 * row unmarked with nothing anywhere saying so. Both are asserted here on the
 * page, each next to a control row that the same assertion would catch if the
 * rule were gone.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { chooseLens } from './helpers/lens.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASES_URL = `/apps/${REGISTER}/cases`

/** dossiq's own API, which owns the incompleteness act. */
const DOSSIQ = `/index.php/apps/${REGISTER}/api`

/** The case type's processing term, so a start date sets the deadline. */
const PROCESSING_DAYS = 10

/** The chip, in either language the app ships. */
const OVERDUE = /^(Overdue|Verlopen)$/

let api: APIRequestContext
let token = ''
let caseTypeTitle = ''

/** The seeded cases, by the key in their title. */
const cases: Record<string, string> = {}

/**
 * A `YYYY-MM-DD` date `offset` days from today, in local time.
 *
 * @param offset Days ahead; negative for the past.
 *
 * @return The date.
 */
function day(offset: number): string {
	const now = new Date()
	const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() + offset)
	return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

/**
 * The row of one seeded case, by its key.
 *
 * @param page The page.
 * @param key  The key the case was seeded under.
 *
 * @return The row locator.
 */
function row(page: Page, key: string) {
	return page.getByRole('row').filter({ hasText: `${RUN_PREFIX} ${key}` })
}

/**
 * Open the Cases list, narrowed to this run's case type with the sidebar's
 * own case-type filter, so this run's rows are on the first page.
 *
 * @param page The page.
 */
async function openThisRunsCases(page: Page): Promise<void> {
	await page.goto(CASES_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})

	const facetName = new RegExp(
		`^${caseTypeTitle.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(\\s+\\d+)?$`,
	)
	const facet = page
		.getByRole('button', { name: facetName })
		.or(page.getByRole('checkbox', { name: facetName }))
		.first()
	if ((await facet.isVisible()) === false) {
		await page
			.getByRole('button', { name: /^(Filter|Filteren)\b/ })
			.first()
			.click()
	}
	await expect(facet).toBeVisible({ timeout: 30_000 })
	await facet.click()
	await expect(
		page.getByRole('row').filter({ hasText: RUN_PREFIX }).first(),
	).toBeVisible({ timeout: 30_000 })
}

test.describe('The Cases list honours what the status and the intake say', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const machine = await seedStateMachine(api, token)
		caseTypeTitle = machine.caseTypeTitle
		await updateObject(api, token, 'caseType', machine.caseTypeId, {
			processingDeadline: `P${PROCESSING_DAYS}D`,
		})

		// A status that is NOT final and IS hidden. A final one would be kept
		// off the Overdue chip by `isFinalStatus` already, and the hidden rule
		// would go untested.
		const hidden = objectId(
			await createObject(api, token, 'statusType', {
				name: `${RUN_PREFIX} Wacht op archief`,
				caseType: machine.caseTypeId,
				order: 5,
				isFinal: false,
				hiddenInLists: true,
			}),
		)
		// Status moves run on the workflow's edges, so the hidden status gets
		// one from the starting status.
		await updateObject(
			api,
			token,
			'workflowTemplate',
			machine.workflowTemplateId,
			{
				transitions: JSON.stringify([
					{
						id: 't1',
						label: 'Start behandeling',
						fromStatus: machine.statusReceived,
						toStatus: machine.statusInProgress,
						guards: [],
					},
					{
						id: 't2',
						label: 'Afhandelen',
						fromStatus: machine.statusInProgress,
						toStatus: machine.statusDone,
						guards: [{ type: 'requiredField', field: 'description' }],
					},
					{
						id: 't3',
						label: 'Verbergen',
						fromStatus: machine.statusReceived,
						toStatus: hidden,
						guards: [],
					},
				]),
			},
		)

		const seed = async (key: string, startOffset: number) => {
			cases[key] = objectId(
				await seedCase(api, token, {
					title: `${RUN_PREFIX} ${key}`,
					caseType: machine.caseTypeId,
					status: machine.statusReceived,
					startDate: day(startOffset - PROCESSING_DAYS),
					description: 'Seeded for the working-list e2e.',
				}),
			)
		}

		// Two days overdue, in an ordinary status: the control the chip lists.
		await seed('overdue-visible', -2)
		// Three overdue cases parked in the hidden status.
		for (const key of [
			'overdue-hidden-a',
			'overdue-hidden-b',
			'overdue-hidden-c',
		]) {
			await seed(key, -3)
			await updateObject(api, token, 'case', cases[key], { status: hidden })
		}
		for (const key of [
			'overdue-hidden-a',
			'overdue-hidden-b',
			'overdue-hidden-c',
		]) {
			await expect
				.poll(
					async () =>
						(await showObject(api, 'case', cases[key]))
							.statusHiddenInLists,
					{
						timeout: 30_000,
						message: `${key} materialises statusHiddenInLists`,
					},
				)
				.toBe(true)
			expect(
				String((await showObject(api, 'case', cases[key])).deadline ?? ''),
			).toBe(day(-3))
		}

		// An intake a handler knowingly left incomplete, and a complete one.
		await seed('intake-incomplete', 20)
		await seed('intake-complete', 20)
		const marked = await api.post(
			`${DOSSIQ}/case/${cases['intake-incomplete']}/incompleteness`,
			{
				headers: {
					'Content-Type': 'application/json',
					requesttoken: token,
					'OCS-APIRequest': 'true',
				},
				data: { fields: ['applicantAddress'] },
			},
		)
		expect(marked.status(), await marked.text()).toBe(200)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-status-machinery::the-overdue-chip-honours-it-too
	test('the Overdue chip leaves out overdue cases in a hidden status', async ({
		page,
	}) => {
		await openThisRunsCases(page)
		await chooseLens(page, OVERDUE)

		// The ordinary overdue case is listed, so the list has settled on the
		// chip before any absence is asserted.
		await expect(row(page, 'overdue-visible').first()).toBeVisible({
			timeout: 30_000,
		})
		for (const key of [
			'overdue-hidden-a',
			'overdue-hidden-b',
			'overdue-hidden-c',
		]) {
			await expect(
				row(page, key),
				`${key} is hidden from the Overdue chip`,
			).toHaveCount(0)
		}
		// And the not-yet-due cases are not, which is the chip's own rule.
		await expect(row(page, 'intake-complete')).toHaveCount(0)
	})

	// @e2e case-management::the-incompleteness-travels-to-the-list
	test('an incomplete case is marked Incomplete in the working list, a complete one is not', async ({
		page,
	}) => {
		await openThisRunsCases(page)

		const incomplete = row(page, 'intake-incomplete').first()
		await expect(incomplete).toBeVisible({ timeout: 30_000 })
		const marker = incomplete.getByTestId('cn-row-indicator-incomplete')
		await expect(marker).toBeVisible()
		await expect(marker).toHaveAccessibleName(/Incomplete|Onvolledig/)

		const complete = row(page, 'intake-complete').first()
		await expect(complete).toBeVisible()
		await expect(
			complete.getByTestId('cn-row-indicator-incomplete'),
		).toHaveCount(0)
	})
})
