/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * dossiq's two signal widgets on NEXTCLOUD's own Dashboard (`/apps/dashboard/`,
 * board DqNextcloudDashboard): Deadline signals ("Termijnsignalen") lists the
 * open cases past or within three days of their deadline, Task reminders
 * ("Taakherinneringen") lists the reader's own tasks due within three days or
 * late, and leaves out a task that has no due date at all.
 *
 * What is driven here is what a reader sees and clicks: a late case row that
 * opens that case in dossiq, a task with a due date listed while the same
 * reader's task without one is not, and each widget's own quiet message for a
 * colleague with nothing late or near.
 *
 * Both lists are capped at ten rows and sorted by date, so the seeded case and
 * task carry the earliest date on the instance and are the first rows whatever
 * else it holds. The test of the missing due date checks the list is not cut
 * off first: an absent row in a full list proves nothing.
 *
 * The layouts are written through the Dashboard's own OCS endpoint, the
 * administrator's old one is put back afterwards.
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
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	FLOW_TASKS_BASE,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedFlowTask,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const NC_DASHBOARD_URL = '/index.php/apps/dashboard/'
const LAYOUT_API = '/ocs/v2.php/apps/dashboard/api/v3/layout?format=json'
const DEADLINES = 'procest_deadline_alerts_widget'
const REMINDERS = 'procest_task_reminders_widget'

/** Both widgets cap their list at ten rows. */
const LIST_LIMIT = 10

const COLLEAGUE = 'e2e-signals-colleague'
const PASSWORD = 'e2e-Signals-colleague-2026!'

const LATE_CASE = `${RUN_PREFIX} Termijn verlopen`
const DUE_TASK = `${RUN_PREFIX} Herinnering met datum`
const UNDATED_TASK = `${RUN_PREFIX} Herinnering zonder datum`

let api: APIRequestContext
let token: string
let previousLayout: string[] = []
let lateCaseId = ''
let lateCaseIdentifier = ''
const seededTasks: string[] = []

/**
 * A Dashboard layout reader/writer for one request context.
 *
 * @param context The request context, signed in as the layout's owner.
 * @param headers Extra headers a session-bearing write needs.
 * @return Read and write.
 */
function layoutOf(context: APIRequestContext, headers: Record<string, string> = {}) {
	return {
		async read(): Promise<string[]> {
			const res = await context.get(LAYOUT_API, {
				headers: { 'OCS-APIRequest': 'true' },
			})
			expect(
				res.ok(),
				`read layout -> ${res.status()} ${await res.text()}`,
			).toBe(true)
			return (await res.json())?.ocs?.data?.layout ?? []
		},
		async write(layout: string[]): Promise<void> {
			const res = await context.post(LAYOUT_API, {
				headers: {
					'OCS-APIRequest': 'true',
					'Content-Type': 'application/json',
					...headers,
				},
				data: { layout },
			})
			expect(
				res.ok(),
				`write layout -> ${res.status()} ${await res.text()}`,
			).toBe(true)
		},
	}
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
 * Open the Nextcloud Dashboard and wait for one widget to finish loading.
 *
 * @param page  The page.
 * @param title A widget title.
 * @return The panel.
 */
async function openWidget(page: Page, title: string): Promise<Locator> {
	await page.goto(NC_DASHBOARD_URL, PAGE_LOAD)
	const found = panel(page, title)
	await expect(found).toBeVisible({ timeout: 60_000 })
	await expect(found.getByTestId('cn-nc-dashboard-list')).toBeVisible({
		timeout: 60_000,
	})
	return found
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

test.describe("dossiq's signal widgets on the Nextcloud Dashboard", () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(180_000)
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', COLLEAGUE, PASSWORD)
		await provisioning.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		previousLayout = await layoutOf(api, { requesttoken: token }).read()

		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Signalen`,
			identifier: `${RUN_PREFIX.toLowerCase()}-signalen`,
			description:
				'Case type seeded by the Nextcloud Dashboard signal widgets e2e spec.',
			isDraft: false,
		})
		const caseTypeId = objectId(caseType)
		const status = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Open`,
			caseType: caseTypeId,
			order: 1,
			isFinal: false,
		})
		await updateObject(api, token, 'caseType', caseTypeId, {
			initialStatus: objectId(status),
		})
		// The earliest deadline on the instance: the first row of Deadline signals.
		const lateCase = await seedCase(api, token, {
			title: LATE_CASE,
			caseType: caseTypeId,
			deadline: '1999-12-31',
		})
		lateCaseId = objectId(lateCase)
		lateCaseIdentifier = String(
			(lateCase as { identifier?: string }).identifier ?? '',
		)

		// The earliest due date on the instance: the first row of Task reminders.
		seededTasks.push(
			await seedFlowTask(api, token, {
				title: DUE_TASK,
				objectUuid: lateCaseId,
				assignee: 'admin',
				dueAt: '2000-01-01T09:00:00Z',
			}),
		)
		seededTasks.push(
			await seedFlowTask(api, token, {
				title: UNDATED_TASK,
				objectUuid: lateCaseId,
				assignee: 'admin',
			}),
		)
	})

	test.afterAll(async () => {
		await layoutOf(api, { requesttoken: token }).write(previousLayout)
		for (const uuid of seededTasks) {
			await api.delete(`${FLOW_TASKS_BASE}/${uuid}`, {
				headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
			})
		}
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-001d-click-on-alert-row-navigates-to-case-detail
	test('a late case in Deadline signals says how late it is and opens that case in dossiq', async ({
		page,
	}) => {
		await layoutOf(api, { requesttoken: token }).write([
			DEADLINES,
			...previousLayout.filter((id) => id !== DEADLINES),
		])
		const deadlines = await openWidget(page, 'Deadline signals')

		const row = deadlines.getByRole('row').filter({ hasText: LATE_CASE })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText(/\d+ days overdue/)
		// Board DqNextcloudDashboard: "number · case type" under the title, and
		// a late case's "N days overdue" in the error colour.
		expect(lateCaseIdentifier, 'the seeded case has an identifier').not.toBe('')
		await expect(row.getByTestId('cn-cell-secondary')).toHaveText(
			`#${lateCaseIdentifier} · ${RUN_PREFIX} Signalen`,
		)
		await expect(row.getByText(/\d+ days overdue/)).toHaveCSS(
			'color',
			await errorColour(page),
		)

		await row.click()
		await expect(page).toHaveURL(
			new RegExp(`/apps/dossiq/cases/${lateCaseId}`),
			{ timeout: 30_000 },
		)
		await dismissSupportDialog(page)
		await expect(page.getByText(LATE_CASE).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			page.getByText(/Page not found|Pagina niet gevonden/),
		).toHaveCount(0)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-002c-tasks-without-due-dates-excluded
	test("Task reminders lists the reader's task with a due date and leaves out the one without", async ({
		page,
	}) => {
		await layoutOf(api, { requesttoken: token }).write([
			REMINDERS,
			...previousLayout.filter((id) => id !== REMINDERS),
		])
		const reminders = await openWidget(page, 'Task reminders')

		const dated = reminders.getByRole('row').filter({ hasText: DUE_TASK })
		await expect(dated).toHaveCount(1, { timeout: 30_000 })
		await expect(dated).toContainText(/\d+ days overdue/)
		// Board DqNextcloudDashboard: the task's case under its title, and late in red.
		await expect(dated.getByTestId('cn-cell-secondary')).toContainText(
			`Case ${lateCaseIdentifier}`,
		)
		await expect(dated.getByText(/\d+ days overdue/)).toHaveCSS(
			'color',
			await errorColour(page),
		)

		// Only meaningful while the list is not cut off at its limit.
		const shown = await reminders.getByRole('row').count()
		expect(
			shown,
			'Task reminders is full, so a missing row would prove nothing',
		).toBeLessThan(LIST_LIMIT)
		await expect(
			reminders.getByRole('row').filter({ hasText: UNDATED_TASK }),
		).toHaveCount(0)
		await expect(
			reminders.getByTestId('cn-nc-dashboard-list-error'),
		).toHaveCount(0)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-001c-no-deadline-alerts
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-002d-no-task-reminders
	test("a colleague with nothing late or near reads each widget's quiet message, not an error", async ({
		browser,
		baseURL,
		playwright,
	}) => {
		// The colleague's own layout, written as the colleague.
		const colleagueApi = await playwright.request.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
		})
		// Basic auth sent up front: OCS answers 401 without a challenge, so
		// Playwright's httpCredentials would never be offered.
		const basic = `Basic ${Buffer.from(`${COLLEAGUE}:${PASSWORD}`).toString('base64')}`
		await layoutOf(colleagueApi, { Authorization: basic }).write([
			DEADLINES,
			REMINDERS,
		])
		await colleagueApi.dispose()

		const statePath = storageStatePath(COLLEAGUE)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: COLLEAGUE,
			password: PASSWORD,
			statePath,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: statePath,
		})
		const colleague = await context.newPage()

		const deadlines = await openWidget(colleague, 'Deadline signals')
		await expect(deadlines.getByTestId('cn-nc-dashboard-list')).toContainText(
			'No deadline alerts',
			{ timeout: 30_000 },
		)
		await expect(deadlines.getByText(LATE_CASE)).toHaveCount(0)
		await expect(
			deadlines.getByTestId('cn-nc-dashboard-list-error'),
		).toHaveCount(0)

		const reminders = panel(colleague, 'Task reminders')
		await expect(reminders.getByTestId('cn-nc-dashboard-list')).toContainText(
			'No task reminders',
			{ timeout: 30_000 },
		)
		await expect(reminders.getByText(DUE_TASK)).toHaveCount(0)
		await expect(
			reminders.getByTestId('cn-nc-dashboard-list-error'),
		).toHaveCount(0)
		await context.close()
	})
})
