/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A reader who may read none of the cases on the instance meets the Dashboard
 * the simple profile draws (REQ-DASH-009, DASH-009b): every KPI card reads 0,
 * the charts draw no bar, and the cards say what is empty in their own words
 * ("No open cases on your name", "You have no open tasks", "Nothing is waiting
 * for your teams") while an open case of the administrator's stands on the
 * same instance. There is no page-level message, and a first visit offers the
 * getting-started tour ("Welcome to Dossiq", step 1 of 6).
 *
 * The same page answers DASH-008c's visible half: the subtitle names the
 * team scope ("How the team is doing · <month>, all teams you are in") and
 * the page offers no personal/team/all switch.
 *
 * The profile is pinned to `simple` for the run (the suite's baseline is
 * `full`) and put back afterwards: the texts above are the simple profile's
 * Dashboard overlay (src/menu-layout.simple.json).
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-009-empty-state-mvp
 * @spec openspec/specs/dashboard/spec.md#req-dash-008-dashboard-data-scope-mvp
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
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = '/apps/dossiq/dashboard'

const READER = 'e2e-empty-noor'
const PASSWORD = 'e2e-Empty-noor-2026!'

const ADMINS_CASE = `${RUN_PREFIX} Open zaak die Noor niet mag lezen`

let api: APIRequestContext
let token: string
let menuBefore: 'full' | 'simple' = 'full'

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
 * The figure a KPI card in the header row draws. The simple profile lays the
 * KPI cards out as the page's `kpiRow`, outside the grid, so a card is found
 * by its title.
 *
 * @param page  The page.
 * @param title The card's title.
 * @return The value element.
 */
function figure(page: Page, title: string): Locator {
	return page
		.locator('.cn-dashboard-page__kpi-cell')
		.filter({
			has: page.locator('.cn-kpi-card__title-text', {
				hasText: new RegExp(`^\\s*${title}\\s*$`),
			}),
		})
		.locator('.cn-kpi-card__value')
}

/**
 * Open the Dashboard on a hard load and wait for the KPI row to draw a number.
 *
 * @param page The page.
 */
async function openDashboard(page: Page): Promise<void> {
	await page.goto(DASHBOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(figure(page, 'Open cases')).toHaveText(/\d/, { timeout: 30_000 })
}

test.describe('the Dashboard of a reader who may read no case', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', READER, PASSWORD)
		await provisioning.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		menuBefore = await pinMenuStructure(api, token, 'simple')

		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Leeg dashboard`,
			identifier: `${RUN_PREFIX.toLowerCase()}-leeg-dashboard`,
			description: 'Case type seeded by the Dashboard empty state e2e spec.',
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
		// An open, late case on the instance that the reader may not read.
		await seedCase(api, token, {
			title: ADMINS_CASE,
			caseType: caseTypeId,
			deadline: '2001-01-01',
		})
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, menuBefore)
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-009b-cases-exist-but-user-has-no-access
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-008c-team-scope
	test('zeros, each card names what is empty, the subtitle names the teams, and the tour is offered', async ({
		browser,
		baseURL,
	}) => {
		const statePath = storageStatePath(READER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: READER,
			password: PASSWORD,
			statePath,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: statePath,
			viewport: { width: 1440, height: 1000 },
		})
		const page = await context.newPage()

		await openDashboard(page)

		// DASH-008c: the subtitle says whose cases these are, read as the month.
		await expect(
			page.getByText(/How the team is doing · .+, all teams you are in/),
		).toBeVisible()
		// ... and the page offers no personal / team / all switch.
		await expect(page.getByRole('radiogroup')).toHaveCount(0)
		await expect(
			page.getByRole('tab', {
				name: /^(Personal|Team|All|Mine|Persoonlijk|Alles)$/,
			}),
		).toHaveCount(0)
		await expect(
			page.getByRole('button', { name: /^(Personal|Team|All)$/ }),
		).toHaveCount(0)

		// DASH-009b: zero values while the administrator's open, late case exists.
		for (const title of [
			'Open cases',
			'Late',
			'Completed this month',
			'My tasks',
		]) {
			await expect(figure(page, title), `${title} reads 0`).toHaveText(
				/^\s*0\s*$/,
			)
		}
		for (const id of ['cases-by-status', 'cases-by-type']) {
			await expect(
				widget(page, id).locator('.cn-chart-widget__bar-row'),
				`${id} draws no bar`,
			).toHaveCount(0)
		}
		await expect(page.getByText(ADMINS_CASE)).toHaveCount(0)

		// Each card says what is empty in its own words.
		const myWork = widget(page, 'my-open-work')
		await expect(myWork).toContainText('My open work')
		await expect(myWork).toContainText('No open cases on your name')
		await expect(myWork).toContainText('You have no open tasks')
		const queue = widget(page, 'teams-queue-signal')
		await expect(queue).toContainText("Your teams' queue")
		await expect(queue).toContainText('Nothing is waiting for your teams')
		await expect(queue.getByRole('button', { name: 'Pick up' })).toHaveCount(0)

		// No page-level message stands in for the cards, and nothing failed.
		await expect(
			page.getByText(/no cases (yet|found)|nothing to show|geen zaken/i),
		).toHaveCount(0)
		await expect(
			page.getByText(
				/could not be (read|loaded)|unable to load|kon niet worden/i,
			),
		).toHaveCount(0)

		// A first visit offers the getting-started tour. The captured session
		// seeds the tour's browser-local seen marker; take it away to be the
		// first visit the scenario describes. The account outlives a run, and a
		// tour an earlier run left open is stored server-side as paused progress
		// (useWalkthrough), which stops it opening again: PUT with an empty value
		// deletes that preference and the completed version alike
		// (PreferencesController::setPreference).
		await page.evaluate(async () => {
			try {
				window.localStorage.removeItem('cn-walkthrough-seen:dossiq')
				for (const key of Object.keys(window.localStorage)) {
					if (key.startsWith('cn-walkthrough-progress:')) {
						window.localStorage.removeItem(key)
					}
				}
			} catch {
				/* blocked storage */
			}
			const requestToken =
				(window as unknown as { OC?: { requestToken?: string } }).OC
					?.requestToken ?? ''
			for (const key of [
				'walkthrough_completed_version',
				'walkthrough_completed_version-progress',
			]) {
				await fetch(`/index.php/apps/dossiq/api/preferences/${key}`, {
					method: 'PUT',
					headers: {
						'Content-Type': 'application/json',
						requesttoken: requestToken,
					},
					body: JSON.stringify({ value: '' }),
				})
			}
		})
		await page.reload(PAGE_LOAD)
		const tour = page
			.getByRole('dialog')
			.filter({ hasText: 'Welcome to Dossiq' })
		await expect(tour.first()).toBeVisible({ timeout: 20_000 })
		await expect(tour.first()).toContainText(/\b1\b.*\b(?:of|van) 6\b/s)
		await context.close()
	})
})
