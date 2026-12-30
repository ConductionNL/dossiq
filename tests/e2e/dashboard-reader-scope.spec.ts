/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard counts what the READER may read, nothing more (REQ-DASH-008):
 * a handler who may read none of the cases on the instance sees zeros on
 * every KPI card and no bar in either chart, with no error and no misleading
 * sub-label, while an open case the administrator holds stands on the same
 * instance. Assigning one open, late case to that handler makes Open cases
 * and Overdue read 1 on the next load, the same count OpenRegister's case
 * list answers the handler.
 *
 * The same zero state is how a reader with nothing visible meets the KPI row
 * (DASH-001f) and the Completed this month card with nothing closed
 * (DASH-001g): "0" and no "days on average" line rather than "0 days".
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-008-dashboard-data-scope-mvp
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-001-kpi-cards-row-mvp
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
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = '/apps/dossiq/dashboard'
const CASE_LIST = '/index.php/apps/openregister/api/objects/dossiq/case?_limit=50'

const HANDLER = 'e2e-scope-jan'
const PASSWORD = 'e2e-Scope-jan-2026!'

// A controller: the SLA Compliance tile's role (kpi-sla-compliance `roles`),
// who may read no case either.
const CONTROLLER = 'e2e-scope-carla'
const CONTROLLER_PASSWORD = 'e2e-Scope-carla-2026!'
const CONTROLLERS = 'controllers'

const ADMINS_CASE = `${RUN_PREFIX} Zaak van een ander`
const JANS_CASE = `${RUN_PREFIX} Te late zaak voor Jan`

let api: APIRequestContext
let token: string
let caseTypeId = ''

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
 * The figure a KPI card draws.
 *
 * @param page The page.
 * @param id   The KPI widget id.
 * @return The value element.
 */
function figure(page: Page, id: string): Locator {
	return widget(page, id).locator('.cn-kpi-card__value')
}

/**
 * Open the Dashboard on a hard load and wait for the KPI row to draw a number.
 *
 * @param page The page.
 */
async function openDashboard(page: Page): Promise<void> {
	await page.goto(DASHBOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(figure(page, 'kpi-open-cases')).toHaveText(/\d/, {
		timeout: 30_000,
	})
}

test.describe('the Dashboard counts what its reader may read', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', HANDLER, PASSWORD)
		await ensureUser(provisioning, '', CONTROLLER, CONTROLLER_PASSWORD)
		// 102 (the group exists) is as good as 100 (created).
		const group = await provisioning.post(
			'/ocs/v2.php/cloud/groups?format=json',
			{
				headers: { 'OCS-APIRequest': 'true' },
				form: { groupid: CONTROLLERS },
			},
		)
		const groupStatus = Number(
			(await group.json().catch(() => ({})))?.ocs?.meta?.statuscode ?? -1,
		)
		expect(
			[100, 200, 102],
			`creating group ${CONTROLLERS}: OCS ${groupStatus}`,
		).toContain(groupStatus)
		const member = await provisioning.post(
			`/ocs/v2.php/cloud/users/${CONTROLLER}/groups?format=json`,
			{
				headers: { 'OCS-APIRequest': 'true' },
				form: { groupid: CONTROLLERS },
			},
		)
		expect(
			member.ok(),
			`adding ${CONTROLLER} to ${CONTROLLERS}: ${member.status()}`,
		).toBeTruthy()
		await provisioning.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Leesrecht`,
			identifier: `${RUN_PREFIX.toLowerCase()}-leesrecht`,
			description: 'Case type seeded by the Dashboard reader scope e2e spec.',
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
		// An open, late case on the instance that the handler may not read.
		await seedCase(api, token, {
			title: ADMINS_CASE,
			caseType: caseTypeId,
			deadline: '2001-01-01',
		})
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-008a-dashboard-respects-user-permissions
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-001f-zero-values-in-kpi-cards
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-001g-no-average-when-nothing-closed-this-month
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-011b-no-completed-cases-this-month
	test('a handler who reads no case sees zeros, and 1 open and 1 late once a late case is theirs', async ({
		browser,
		baseURL,
	}) => {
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
			viewport: { width: 1440, height: 1000 },
		})
		const page = await context.newPage()

		// The administrator's open, late case is there, and the handler sees none of it.
		await openDashboard(page)
		for (const id of [
			'kpi-open-cases',
			'kpi-overdue',
			'kpi-completed',
			'kpi-my-tasks',
		]) {
			await expect(figure(page, id), `${id} reads 0`).toHaveText(/^\s*0\s*$/)
		}
		await expect(widget(page, 'kpi-open-cases')).toContainText('0 today')
		// Completed this month: "0", and no average line without a number.
		await expect(widget(page, 'kpi-completed')).not.toContainText(
			/days? on average/,
		)
		await expect(widget(page, 'kpi-completed')).toHaveText(
			/^\s*Completed this month\s*0\s*$/,
		)
		for (const id of ['cases-by-status', 'cases-by-type']) {
			await expect(
				widget(page, id).locator('.cn-chart-widget__bar-row'),
				`${id} draws no bar`,
			).toHaveCount(0)
		}
		await expect(page.getByText(ADMINS_CASE)).toHaveCount(0)
		await expect(
			page.getByText(/could not be (read|loaded)|kon niet worden/i),
		).toHaveCount(0)

		// One open, late case becomes the handler's.
		await seedCase(api, token, {
			title: JANS_CASE,
			caseType: caseTypeId,
			deadline: '2001-01-01',
			assignee: HANDLER,
		})

		await openDashboard(page)
		await expect(figure(page, 'kpi-open-cases')).toHaveText(/^\s*1\s*$/, {
			timeout: 30_000,
		})
		await expect(figure(page, 'kpi-overdue')).toHaveText(/^\s*1\s*$/)

		// The same count OpenRegister's case list answers the handler.
		const requestToken = await page.evaluate(
			() => (window as any).OC?.requestToken ?? '',
		)
		const listed = await page.request.get(CASE_LIST, {
			headers: { requesttoken: requestToken, 'OCS-APIRequest': 'true' },
		})
		expect(listed.status(), await listed.text()).toBe(200)
		const body = await listed.json()
		const titles = (body.results ?? []).map(
			(item: Record<string, unknown>) => item.title,
		)
		expect(titles).toEqual([JANS_CASE])
		await context.close()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-012c-no-completed-cases-for-sla
	test('a controller with no case closed this month reads No data on SLA Compliance, never 0%', async ({
		browser,
		baseURL,
	}) => {
		const statePath = storageStatePath(CONTROLLER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: CONTROLLER,
			password: CONTROLLER_PASSWORD,
			statePath,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: statePath,
			viewport: { width: 1440, height: 1000 },
		})
		const page = await context.newPage()

		await openDashboard(page)
		// The tile is the controller's (it is not drawn for a plain handler) ...
		const sla = widget(page, 'kpi-sla-compliance')
		await expect(sla).toBeVisible({ timeout: 30_000 })
		// ... and with nothing closed this month it says so rather than 0%.
		await expect(sla).toContainText('No data')
		await expect(sla).not.toContainText(/\d\s*%/)
		await expect(sla.locator('.cn-kpi-card__value')).not.toHaveText(/\d/)
		await context.close()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-008b-admin-sees-all-cases
	test("the administrator's cards count cases on someone else's name too", async ({
		page,
	}) => {
		// Counted as a difference: the instance may hold other runs' cases.
		await openDashboard(page)
		const openBefore = Number(
			(await figure(page, 'kpi-open-cases').innerText()).trim(),
		)
		const lateBefore = Number(
			(await figure(page, 'kpi-overdue').innerText()).trim(),
		)

		// Two open cases on the handler's name, one of them late; none is the administrator's.
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Voor Jan, te laat`,
			caseType: caseTypeId,
			deadline: '2001-01-01',
			assignee: HANDLER,
		})
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Voor Jan, op tijd`,
			caseType: caseTypeId,
			deadline: '2099-12-31',
			assignee: HANDLER,
		})

		await openDashboard(page)
		await expect(figure(page, 'kpi-open-cases')).toHaveText(
			new RegExp(`^\\s*${openBefore + 2}\\s*$`),
			{ timeout: 30_000 },
		)
		await expect(figure(page, 'kpi-overdue')).toHaveText(
			new RegExp(`^\\s*${lateBefore + 1}\\s*$`),
		)
	})
})
