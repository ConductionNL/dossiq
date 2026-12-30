/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What dossiq's two signal widgets on NEXTCLOUD's own Dashboard
 * (`/apps/dashboard/`, board DqNextcloudDashboard) list, and in which order,
 * for a handler with late, near and far work on their name.
 *
 * Deadline signals: the handler's two late cases first, the latest first, then
 * the one due today and the two due within three days, the nearest first; a
 * case due in five days is not listed, and with eleven in reach it stops at
 * ten, the late ones still on top. Each row names the case, "#<number> · <case type>" under it and
 * how late or how near it is in words, a late one in the error colour.
 *
 * Task reminders: the handler's two late tasks first, then the three due today
 * and within three days, by due date; two tasks due in a week are not listed.
 * Each row names the task, "Case <number> · <priority>" under it and "N days
 * overdue", "Due today" or "N days remaining", a late one in the error colour.
 *
 * Cases overview: offered in the Dashboard's Customize dialog, it lists all
 * the handler's open cases, the far one too, nearest deadline first, each with
 * its "#number"; a row opens the case, View all opens All cases.
 *
 * The handler may read only the cases on their own name (dashboard-reader-scope
 * proves that), so the widgets list exactly what this spec seeded, whatever
 * other runs left on the instance: the whole list is asserted, order included.
 * The handler's Dashboard layout is written as the handler through the
 * Dashboard's own OCS endpoint.
 *
 * Dates are whole days from today in UTC; a task is due at noon so the
 * instant never sits on a day boundary.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-v1-001-signalering-deadline-alerts-widget-v1
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-v1-002-signalering-task-due-reminders-widget-v1
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	captureStorageState,
	ensureUser,
	provisioningContext,
	storageStatePath,
} from './helpers/auth.ts'
import {
	cleanupFlowTasks,
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedFlowTask,
	updateObject,
} from './helpers/fixtures.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

const NC_DASHBOARD_URL = '/index.php/apps/dashboard/'
const LAYOUT_API = '/ocs/v2.php/apps/dashboard/api/v3/layout?format=json'
const DEADLINES = 'procest_deadline_alerts_widget'
const REMINDERS = 'procest_task_reminders_widget'
const OVERVIEW = 'procest_cases_overview_widget'

/** Deadline signals shows at most this many rows. */
const LIST_LIMIT = 10

// A fresh account per run: tasks are cancelled, not erased, so a fixed
// account would carry an earlier run's tasks into this one's list.
const HANDLER = `e2e-signals-${RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]/g, '')}`
const PASSWORD = 'e2e-Signals-handler-2026!'

const CASE_TYPE = `${RUN_PREFIX} Signaalvolgorde`

/** A seeded case: its title, how many days from today its deadline lies, and what the widget says. */
interface SeededCase {
	title: string
	offset: number
	due: string
	id?: string
	identifier?: string
}

// Seeded out of order on purpose: the widget sorts, not the seed.
const CASES: SeededCase[] = [
	{
		title: `${RUN_PREFIX} Termijn over twee dagen`,
		offset: 2,
		due: '2 days remaining',
	},
	{
		title: `${RUN_PREFIX} Termijn een dag verlopen`,
		offset: -1,
		due: '1 day overdue',
	},
	{ title: `${RUN_PREFIX} Termijn over vijf dagen`, offset: 5, due: '' },
	{ title: `${RUN_PREFIX} Termijn morgen`, offset: 1, due: '1 day remaining' },
	{ title: `${RUN_PREFIX} Termijn vandaag`, offset: 0, due: 'Due today' },
	{
		title: `${RUN_PREFIX} Termijn drie dagen verlopen`,
		offset: -3,
		due: '3 days overdue',
	},
]

/** A seeded task: its title, due day from today, priority, and what the widget says. */
interface SeededTask {
	title: string
	offset: number
	priority: string
	label: string
	due: string
}

const TASKS: SeededTask[] = [
	{
		title: `${RUN_PREFIX} Taak over een week A`,
		offset: 7,
		priority: 'normal',
		label: 'Normal',
		due: '',
	},
	{
		title: `${RUN_PREFIX} Taak vandaag`,
		offset: 0,
		priority: 'high',
		label: 'High',
		due: 'Due today',
	},
	{
		title: `${RUN_PREFIX} Taak een dag te laat`,
		offset: -1,
		priority: 'normal',
		label: 'Normal',
		due: '1 day overdue',
	},
	{
		title: `${RUN_PREFIX} Taak over twee dagen`,
		offset: 2,
		priority: 'low',
		label: 'Low',
		due: '2 days remaining',
	},
	{
		title: `${RUN_PREFIX} Taak over een week B`,
		offset: 7,
		priority: 'urgent',
		label: 'Urgent',
		due: '',
	},
	{
		title: `${RUN_PREFIX} Taak twee dagen te laat`,
		offset: -2,
		priority: 'urgent',
		label: 'Urgent',
		due: '2 days overdue',
	},
	{
		title: `${RUN_PREFIX} Taak morgen`,
		offset: 1,
		priority: 'normal',
		label: 'Normal',
		due: '1 day remaining',
	},
]

let api: APIRequestContext
let caseTypeId = ''
let token: string

/**
 * A day `offset` days from today, in UTC.
 *
 * @param offset Whole days from today; negative is past.
 * @return The date as YYYY-MM-DD.
 */
function day(offset: number): string {
	const date = new Date()
	date.setUTCDate(date.getUTCDate() + offset)
	return date.toISOString().slice(0, 10)
}

/**
 * One widget's panel on the Nextcloud Dashboard, by its title.
 *
 * @param page  The page.
 * @param title The widget title.
 * @return The panel.
 */
function panel(page: Page, title: string): Locator {
	return page
		.locator('.panel')
		.filter({ has: page.locator('.panel--header', { hasText: title }) })
}

/**
 * The titles a widget's list draws, top to bottom.
 *
 * @param list   The widget's list.
 * @param titles Every title this spec seeded, to name each row by.
 * @return The row titles, a row nothing seeded by its whole text.
 */
async function rowTitles(list: Locator, titles: string[]): Promise<string[]> {
	const rows = await bodyRows(list).allInnerTexts()
	return rows.map(
		(text) => titles.find((title) => text.includes(title)) ?? text.trim(),
	)
}

/**
 * A widget list's drawn rows, without its header row.
 *
 * @param list The widget's list.
 * @return The rows.
 */
function bodyRows(list: Locator): Locator {
	return list.locator('tbody').getByRole('row')
}

/**
 * What the theme's error text token resolves to on this page.
 *
 * @param page The page.
 * @return The computed colour.
 */
async function errorColour(page: Page): Promise<string> {
	return page.evaluate(() => {
		const probe = document.createElement('span')
		probe.style.color = 'var(--color-text-error, var(--color-error-text))'
		document.body.appendChild(probe)
		const colour = getComputedStyle(probe).color
		probe.remove()
		return colour
	})
}

/**
 * The warning colour the theme resolves, the colour a case due within three
 * days reads in.
 *
 * @param page The page.
 * @return The computed `rgb(...)` colour.
 */
async function warningColour(page: Page): Promise<string> {
	return page.evaluate(() => {
		const probe = document.createElement('span')
		probe.style.color = 'var(--color-text-warning, var(--color-warning-text))'
		document.body.appendChild(probe)
		const colour = getComputedStyle(probe).color
		probe.remove()
		return colour
	})
}

test.describe("the order of dossiq's signal widgets on the Nextcloud Dashboard", () => {
	test.setTimeout(180_000)

	let handlerPage: Page

	test.beforeAll(async ({ playwright, baseURL, browser }) => {
		test.setTimeout(180_000)
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', HANDLER, PASSWORD)
		await provisioning.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const caseType = await createObject(api, token, 'caseType', {
			title: CASE_TYPE,
			identifier: `${RUN_PREFIX.toLowerCase()}-signaalvolgorde`,
			description: 'Case type seeded by the signal widget order e2e spec.',
			isDraft: false,
		})
		caseTypeId = objectId(caseType)
		const status = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Open`,
			caseType: caseTypeId,
			order: 1,
			isFinal: false,
		})
		await updateObject(api, token, 'caseType', caseTypeId, {
			initialStatus: objectId(status),
		})

		for (const seeded of CASES) {
			const created = await seedCase(api, token, {
				title: seeded.title,
				caseType: caseTypeId,
				deadline: day(seeded.offset),
				assignee: HANDLER,
			})
			seeded.id = objectId(created)
			seeded.identifier = String(
				(created as { identifier?: string }).identifier ?? '',
			)
			expect(seeded.identifier, `${seeded.title} has a case number`).not.toBe(
				'',
			)
		}
		// Every task hangs off the handler's nearest late case.
		const parent = CASES.find((seeded) => seeded.offset === -1) as SeededCase
		for (const task of TASKS) {
			await seedFlowTask(api, token, {
				title: task.title,
				objectUuid: parent.id,
				assignee: HANDLER,
				priority: task.priority,
				dueAt: `${day(task.offset)}T12:00:00Z`,
			})
		}

		// The handler's own Dashboard layout, written as the handler. Basic auth
		// up front: OCS answers 401 without a challenge.
		const handlerApi = await playwright.request.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
		})
		const written = await handlerApi.post(LAYOUT_API, {
			headers: {
				'OCS-APIRequest': 'true',
				'Content-Type': 'application/json',
				Authorization: `Basic ${Buffer.from(`${HANDLER}:${PASSWORD}`).toString('base64')}`,
			},
			data: { layout: [DEADLINES, REMINDERS, OVERVIEW] },
		})
		expect(
			written.ok(),
			`write the handler's layout -> ${written.status()} ${await written.text()}`,
		).toBe(true)
		await handlerApi.dispose()

		const statePath = storageStatePath(HANDLER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: HANDLER,
			password: PASSWORD,
			statePath,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: statePath,
		})
		handlerPage = await context.newPage()
		await handlerPage.goto(NC_DASHBOARD_URL, PAGE_LOAD)
	})

	test.afterAll(async () => {
		await handlerPage?.context().close()
		await cleanupFlowTasks(api, token)
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-001a-cases-approaching-deadline-within-warning-threshold
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-001b-overdue-cases-displayed-above-at-risk-cases
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-015c-overdue-cases-in-the-deadline-signals-widget
	test('Deadline signals lists the late cases first, the latest on top, then the near ones, nearest first, and not the far one', async () => {
		const page = handlerPage
		const deadlines = panel(page, 'Deadline signals')
		const list = deadlines.getByTestId('cn-nc-dashboard-list')
		await expect(bodyRows(list).first()).toBeVisible({ timeout: 60_000 })

		const expected = CASES.filter((seeded) => seeded.due !== '').sort(
			(a, b) => a.offset - b.offset,
		)
		await expect
			.poll(
				() =>
					rowTitles(
						list,
						CASES.map((seeded) => seeded.title),
					),
				{ timeout: 30_000 },
			)
			.toEqual(expected.map((seeded) => seeded.title))

		const red = await errorColour(page)
		const amber = await warningColour(page)
		for (const seeded of expected) {
			const row = bodyRows(list).filter({ hasText: seeded.title })
			// Board DqNextcloudDashboard: "#number · case type" under the title,
			// how late or near in words at the end. The handler is in no dossiq
			// group and so reads no case type: the line holds the number alone.
			// The case type beside it is asserted for the administrator in
			// nc-dashboard-signal-widgets.spec.ts.
			await expect(row.getByTestId('cn-cell-secondary')).toHaveText(
				new RegExp(`^#${seeded.identifier}(\\s·\\s${CASE_TYPE})?$`),
			)
			await expect(row).toContainText(seeded.due)
			const words = row.getByText(seeded.due, { exact: true })
			if (seeded.offset < 0) {
				await expect(
					words,
					`${seeded.title} is late, in the error colour`,
				).toHaveCSS('color', red)
			} else {
				await expect(
					words,
					`${seeded.title} is not late, not in the error colour`,
				).not.toHaveCSS('color', red)
				await expect(
					words,
					`${seeded.title} is due within three days, in the warning colour`,
				).toHaveCSS('color', amber)
			}
		}
		await expect(
			list.getByText(`${RUN_PREFIX} Termijn over vijf dagen`),
		).toHaveCount(0)
		await expect(
			deadlines.getByTestId('cn-nc-dashboard-list-error'),
		).toHaveCount(0)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-002a-tasks-approaching-due-date
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-002b-overdue-tasks-shown-with-error-indicator
	test('Task reminders lists the late tasks above the ones due within three days, by due date, and leaves out next week', async () => {
		const page = handlerPage
		const reminders = panel(page, 'Task reminders')
		const list = reminders.getByTestId('cn-nc-dashboard-list')
		await expect(bodyRows(list).first()).toBeVisible({ timeout: 60_000 })

		const parent = CASES.find((seeded) => seeded.offset === -1) as SeededCase
		const expected = TASKS.filter((task) => task.due !== '').sort(
			(a, b) => a.offset - b.offset,
		)
		await expect
			.poll(
				() =>
					rowTitles(
						list,
						TASKS.map((task) => task.title),
					),
				{ timeout: 30_000 },
			)
			.toEqual(expected.map((task) => task.title))

		const red = await errorColour(page)
		for (const task of expected) {
			const row = bodyRows(list).filter({ hasText: task.title })
			// Board DqNextcloudDashboard: "Case number · priority" under the title.
			await expect(row.getByTestId('cn-cell-secondary')).toHaveText(
				`Case ${parent.identifier} · ${task.label}`,
			)
			const words = row.getByText(task.due, { exact: true })
			await expect(words).toBeVisible()
			if (task.offset < 0) {
				await expect(
					words,
					`${task.title} is late, in the error colour`,
				).toHaveCSS('color', red)
			} else {
				await expect(
					words,
					`${task.title} is not late, not in the error colour`,
				).not.toHaveCSS('color', red)
			}
		}
		for (const task of TASKS.filter((seeded) => seeded.due === '')) {
			await expect(list.getByText(task.title)).toHaveCount(0)
		}
		await expect(
			reminders.getByTestId('cn-nc-dashboard-list-error'),
		).toHaveCount(0)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-015a-cases-overview-widget
	test("Cases overview is offered on the Dashboard, lists the reader's open cases nearest deadline first, opens one and View all opens All cases", async () => {
		const page = handlerPage
		await page.goto(NC_DASHBOARD_URL, PAGE_LOAD)

		// Offered for selection in the Dashboard's own Customize dialog.
		await page.getByRole('button', { name: /^Customize$/ }).click()
		const dialog = page.getByRole('dialog')
		await expect(
			dialog.getByRole('checkbox', { name: 'Cases overview' }),
		).toBeVisible({ timeout: 30_000 })
		await page.keyboard.press('Escape')
		await expect(dialog).toBeHidden()

		const overview = panel(page, 'Cases overview')
		const list = overview.getByTestId('cn-nc-dashboard-list')
		await expect(bodyRows(list).first()).toBeVisible({ timeout: 60_000 })
		// Every open case of the reader, the far one too, nearest deadline first.
		const expected = [...CASES].sort((a, b) => a.offset - b.offset)
		await expect
			.poll(
				() =>
					rowTitles(
						list,
						CASES.map((seeded) => seeded.title),
					),
				{ timeout: 30_000 },
			)
			.toEqual(expected.map((seeded) => seeded.title))
		for (const seeded of expected) {
			// The case number is the row's trailing cell.
			await expect(
				bodyRows(list)
					.filter({ hasText: seeded.title })
					.getByRole('cell')
					.last(),
			).toHaveText(`#${seeded.identifier}`)
		}

		const first = expected[0]
		await bodyRows(list).filter({ hasText: first.title }).click()
		await expect(page).toHaveURL(new RegExp(`/apps/dossiq/cases/${first.id}`), {
			timeout: 30_000,
		})
		await expect(page.getByText(first.title).first()).toBeVisible({
			timeout: 30_000,
		})

		await page.goto(NC_DASHBOARD_URL, PAGE_LOAD)
		await expect(bodyRows(list).first()).toBeVisible({ timeout: 60_000 })
		await overview.getByTestId('cn-nc-dashboard-list-view-all').click()
		await expect(page).toHaveURL(/\/apps\/dossiq\/cases\/?(\?.*)?$/, {
			timeout: 30_000,
		})
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-015c-overdue-cases-in-the-deadline-signals-widget
	test('Deadline signals stops at ten rows, the late ones still on top', async () => {
		const page = handlerPage
		// Six more due within three days: eleven in reach, one more than fits.
		const near = CASES.filter((seeded) => seeded.due !== '').length
		const extra = LIST_LIMIT + 1 - near
		for (let i = 0; i < extra; i++) {
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Termijn extra ${i + 1}`,
				caseType: caseTypeId,
				deadline: day(2),
				assignee: HANDLER,
			})
		}

		await page.goto(NC_DASHBOARD_URL, PAGE_LOAD)
		const list = panel(page, 'Deadline signals').getByTestId(
			'cn-nc-dashboard-list',
		)
		await expect(bodyRows(list).first()).toBeVisible({ timeout: 60_000 })
		await expect(bodyRows(list)).toHaveCount(LIST_LIMIT, { timeout: 30_000 })
		const late = CASES.filter((seeded) => seeded.offset < 0).sort(
			(a, b) => a.offset - b.offset,
		)
		for (const [index, seeded] of late.entries()) {
			await expect(bodyRows(list).nth(index)).toContainText(seeded.title)
		}
	})
})
