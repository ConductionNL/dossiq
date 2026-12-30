/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The SLA Compliance tile (REQ-DASH-012): the share of this month's closed
 * cases that met their deadline, as a percentage, drawn green from 80%,
 * yellow from 60% and red below; a figure that is not there reads No data and
 * carries no colour.
 *
 * First against the real endpoint: two cases closed today, one within its
 * deadline and one past it, so the month has a figure; the tile must say what
 * the endpoint says and be tinted for that figure. Then the bands: the page
 * is served the same answer with `slaCompliance` set to 84, 70, 50 and null,
 * which is the only way to put a figure in each band on an instance whose
 * other closed cases this test does not control.
 *
 * Colours are compared with what the theme's own success, warning and error
 * text tokens resolve to on the same page, not with hard-coded RGB values.
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-012-sla-compliance-widget-v1
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedLinearLifecycle,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = '/apps/dossiq/dashboard'
const KPI_URL = '/index.php/apps/dossiq/api/dashboard/kpis'

/** The theme tokens the tile paints its number with. */
const TOKENS: Record<string, string> = {
	success: 'var(--color-text-success, var(--color-success-text))',
	warning: 'var(--color-element-warning, var(--color-warning-text))',
	error: 'var(--color-text-error, var(--color-error-text))',
}

let api: APIRequestContext
let token: string

/**
 * Today plus an offset, as YYYY-MM-DD.
 *
 * @param offsetDays Days to add.
 * @return The date.
 */
function day(offsetDays = 0): string {
	return new Date(Date.now() + offsetDays * 86_400_000).toISOString().slice(0, 10)
}

/**
 * The SLA Compliance tile.
 *
 * @param page The page.
 * @return The tile.
 */
function tile(page: Page): Locator {
	// The widget wrapper, in either menu profile: a grid item in the full one,
	// a card of the KPI row in the simple (default) one.
	return page.locator('#cn-widget-wrapper-content-kpi-sla-compliance')
}

/**
 * The computed colour of an element and of each status token on this page.
 *
 * @param page    The page.
 * @param element The element.
 * @return Its colour, and the token colours by variant.
 */
async function colours(
	page: Page,
	element: Locator,
): Promise<{ drawn: string; tokens: Record<string, string> }> {
	const drawn = await element.evaluate((el) => getComputedStyle(el).color)
	const tokens = await page.evaluate((map) => {
		const out: Record<string, string> = {}
		for (const [variant, value] of Object.entries(map)) {
			const probe = document.createElement('span')
			probe.style.color = value
			document.body.appendChild(probe)
			out[variant] = getComputedStyle(probe).color
			probe.remove()
		}
		const plain = document.createElement('span')
		document.body.appendChild(plain)
		out.plain = getComputedStyle(plain).color
		plain.remove()
		return out
	}, TOKENS)
	return { drawn, tokens }
}

/**
 * The band a figure falls in.
 *
 * @param value The percentage.
 * @return success, warning or error.
 */
function band(value: number): string {
	if (value >= 80) {
		return 'success'
	}
	return value >= 60 ? 'warning' : 'error'
}

/**
 * Open the Dashboard and wait for the SLA tile to settle on a figure or No data.
 *
 * @param page The page.
 */
async function openDashboard(page: Page): Promise<void> {
	await page.goto(DASHBOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(tile(page)).toContainText(/\d+%|No data/, { timeout: 30_000 })
}

test.describe('the SLA Compliance tile', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseTypeId = objectId(
			await createObject(api, token, 'caseType', {
				title: `${RUN_PREFIX} Termijnnorm`,
				identifier: `${RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]+/g, '-')}-termijnnorm`,
				description: 'Case type seeded by the SLA compliance tile e2e spec.',
				isDraft: false,
			}),
		)
		const open = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Open`,
			caseType: caseTypeId,
			order: 1,
			isFinal: false,
		})
		const done = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Klaar`,
			caseType: caseTypeId,
			order: 2,
			isFinal: true,
		})
		await seedLinearLifecycle(api, token, caseTypeId, [
			objectId(open),
			objectId(done),
		])
		// Closed today: one within its deadline, one past it.
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Op tijd`,
			caseType: caseTypeId,
			status: objectId(done),
			startDate: day(-10),
			deadline: day(5),
			endDate: day(),
		})
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Te laat`,
			caseType: caseTypeId,
			status: objectId(done),
			startDate: day(-30),
			deadline: day(-5),
			endDate: day(),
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

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-012a-sla-compliance-percentage
	test("says this month's share met in time as a percentage, tinted green, yellow or red by band", async ({
		page,
	}) => {
		// The real figure, with this run's two closed cases in it.
		const response = await api.get(KPI_URL, {
			headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
		})
		expect(response.status()).toBe(200)
		const real = (await response.json()).slaCompliance
		expect(
			real,
			'two cases with a deadline closed this month, so there is a figure',
		).not.toBeNull()

		await openDashboard(page)
		const value = tile(page).locator('.cn-kpi-card__value')
		await expect(value).toHaveText(
			new RegExp(`^\\s*${Math.round(Number(real))}\\s*%\\s*$`),
		)
		let seen = await colours(page, value)
		expect(seen.drawn, `${real}% is drawn as ${band(Number(real))}`).toBe(
			seen.tokens[band(Number(real))],
		)

		// Each band, and no figure at all.
		let served: number | null = 0
		// The page asks without index.php where pretty URLs are on, with it elsewhere.
		await page.route(
			/\/apps\/dossiq\/api\/dashboard\/kpis(\?|$)/,
			async (route) => {
				const original = await route.fetch()
				const body = await original.json()
				await route.fulfill({
					response: original,
					json: { ...body, slaCompliance: served },
				})
			},
		)
		for (const [figure, variant] of [
			[84, 'success'],
			[70, 'warning'],
			[50, 'error'],
		] as const) {
			served = figure
			await openDashboard(page)
			await expect(value).toHaveText(new RegExp(`^\\s*${figure}\\s*%\\s*$`))
			seen = await colours(page, value)
			expect(seen.drawn, `${figure}% is drawn as ${variant}`).toBe(
				seen.tokens[variant],
			)
		}

		served = null
		await openDashboard(page)
		await expect(tile(page)).toContainText('No data')
		await expect(tile(page)).not.toContainText(/\b0\s*%/)
		const empty = tile(page).getByText('No data', { exact: true })
		seen = await colours(page, empty)
		for (const variant of ['success', 'warning', 'error']) {
			expect(seen.drawn, `No data carries no ${variant} tint`).not.toBe(
				seen.tokens[variant],
			)
		}
	})
})
