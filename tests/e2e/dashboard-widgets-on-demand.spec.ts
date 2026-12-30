/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * dossiq's Nextcloud Dashboard widgets load their code, the library
 * stylesheet and dossiq's translations only when the Dashboard draws a dossiq
 * widget (openspec/specs/dashboard-widgets-on-demand).
 *
 * The unit tests pin what the boot script registers. Whether the Dashboard
 * then requests the heavy chunks is a property of the page in a browser, so
 * these tests read the network log of a real Dashboard load.
 *
 * The admin user's Dashboard layout and language are set with occ and put
 * back afterwards.
 */

import type { Page, Request } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

const USER = process.env.ADMIN_USER ?? 'admin'
const DOSSIQ_WIDGET = 'procest_cases_overview_widget'
/** A layout without any dossiq widget: Nextcloud's own recommended files. */
const OTHER_WIDGET = 'recommendations'

/**
 * The widgets module and the library stylesheet. The spec still names the
 * shared chunks dossiq-shared-nc-vue.js / dossiq-shared-vendor.js; the build
 * no longer emits those for the Dashboard, the widgets and the library they
 * use ship as the dashboard-widgets-app chunk.
 */
const WIDGETS_MODULE = /\/apps\/dossiq\/js\/dossiq-dashboard-widgets-app\.js/
const LIBRARY_CSS = /\/apps\/dossiq\/css\/nextcloud-vue\.css/
const HEAVY = [WIDGETS_MODULE, LIBRARY_CSS]
const CATALOGUE_NL = /\/apps\/dossiq\/l10n\/nl\.js/

let layoutBefore = ''
let langBefore = ''

/**
 * Read one user setting, '' when unset.
 *
 * @param app The app of the setting.
 * @param key The key.
 * @return The value.
 */
async function getSetting(app: string, key: string): Promise<string> {
	const { code, output } = await occRun(['user:setting', USER, app, key])
	return code === 0 ? output.trim() : ''
}

/**
 * Write one user setting, or delete it for ''.
 *
 * @param app   The app of the setting.
 * @param key   The key.
 * @param value The value.
 */
async function setSetting(app: string, key: string, value: string): Promise<void> {
	const args =
		value === ''
			? ['user:setting', USER, app, key, '--delete']
			: ['user:setting', USER, app, key, value]
	const { code, output } = await occRun(args)
	expect(code, `occ ${args.join(' ')}: ${output}`).toBe(0)
}

/**
 * Open the Dashboard and collect every request it makes once its panels show.
 *
 * @param page The page.
 * @return The requests.
 */
async function loadDashboard(page: Page): Promise<Request[]> {
	const requests: Request[] = []
	page.on('request', (request) => requests.push(request))
	await page.goto('/apps/dashboard/', {
		...PAGE_LOAD,
		waitUntil: 'domcontentloaded',
	})
	// The Dashboard draws its panels once the layout is read; a widget's code
	// would be asked for as it mounts. A page never goes network-idle on
	// Nextcloud (ADR-074), so the absence check waits a fixed moment after the
	// panels appear instead.
	await expect(page.locator('#app-dashboard .panel').first()).toBeVisible({
		timeout: 30_000,
	})
	await page.waitForTimeout(3_000)
	return requests
}

/**
 * The requests whose URL matches.
 *
 * @param requests The requests.
 * @param pattern  The URL pattern.
 * @return The matching ones.
 */
function matching(requests: Request[], pattern: RegExp): Request[] {
	return requests.filter((request) => pattern.test(request.url()))
}

test.describe('A Dashboard loads dossiq widget code only for a dossiq widget', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		layoutBefore = await getSetting('dashboard', 'layout')
		langBefore = await getSetting('core', 'lang')
		await setSetting('core', 'lang', 'nl')
	})

	test.afterAll(async () => {
		await setSetting('dashboard', 'layout', layoutBefore)
		await setSetting('core', 'lang', langBefore)
	})

	// @e2e openspec/specs/dashboard-widgets-on-demand/spec.md#no-dossiq-widget-on-the-layout-loads-no-widget-code
	// @e2e openspec/specs/dashboard-widgets-on-demand/spec.md#no-dossiq-widget-on-the-layout-loads-no-translations
	test('a layout without a dossiq widget requests no widget code and no catalogue', async ({
		page,
	}) => {
		await setSetting('dashboard', 'layout', OTHER_WIDGET)
		const requests = await loadDashboard(page)

		expect(
			requests.some((request) => /\/apps\/dashboard\//.test(request.url())),
			'the Dashboard loaded',
		).toBe(true)
		for (const pattern of HEAVY) {
			expect(
				matching(requests, pattern),
				`${pattern} is not requested`,
			).toEqual([])
		}
		expect(matching(requests, CATALOGUE_NL), 'nl.js is not requested').toEqual(
			[],
		)
	})

	// @e2e openspec/specs/dashboard-widgets-on-demand/spec.md#a-dossiq-widget-on-the-layout-loads-its-code-once
	// @e2e openspec/specs/dashboard-widgets-on-demand/spec.md#a-dossiq-widget-on-the-layout-loads-its-translations-once
	test('a layout with the cases overview loads its code, stylesheet and catalogue once', async ({
		page,
	}) => {
		await setSetting('dashboard', 'layout', DOSSIQ_WIDGET)
		const requests = await loadDashboard(page)

		const panel = page
			.locator(`#panel-${DOSSIQ_WIDGET}, [data-id="${DOSSIQ_WIDGET}"]`)
			.first()
		await expect(panel, 'the cases overview widget is drawn').toBeVisible({
			timeout: 30_000,
		})

		expect(
			matching(requests, WIDGETS_MODULE),
			'the widgets module loads once',
		).toHaveLength(1)
		expect(
			matching(requests, LIBRARY_CSS),
			'the library stylesheet is requested once',
		).toHaveLength(1)
		expect(
			await page
				.locator('link[href*="/dossiq/css/nextcloud-vue.css"]')
				.count(),
			'and linked once',
		).toBe(1)
		expect(
			matching(requests, CATALOGUE_NL),
			'nl.js is requested once',
		).toHaveLength(1)
	})
})
