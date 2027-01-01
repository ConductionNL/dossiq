/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A view on my own cases reads "Mijn zaken" (board DqPersonalSettings): the
 * Cases page's `filterLabels.assignee` names the value `@me` "My cases" on its
 * own (`valuesAlone`), and `filterLabels.deadline` names a range from today in
 * words (`relative`). So a saved view "Termijn deze week" (handler is me,
 * deadline from today to seven days ahead) reads, for a Dutch reader, under its
 * name in the Views tab: "Mijn zaken, termijn binnen 7 dagen", not
 * "Behandelaar jij" or the raw `deadline[lt]` key.
 *
 * WHERE THE SUMMARY IS. The board draws it in the personal settings dialog,
 * under "Views in my menu" (nextcloud-vue CnSavedViewMenuSettings, which
 * summarises a view with the page's `filterLabels`). The view is put in the
 * menu the way a handler does it, with Add to menu in the Views tab of the
 * Cases list, and the summary is read in that dialog. The Views tab's own
 * second line uses the Active line's words, and since nextcloud-vue#3513 it
 * honours `valuesAlone` as well: "Mijn zaken, Termijn: binnen 7 dagen", not
 * "Behandelaar: Mijn zaken" (cov-pw-r2 note).
 *
 * The view is created through OpenRegister's views API as the signed-in admin
 * and deleted afterwards; the admin's menu preference is written back as it
 * was, and the admin reads Dutch for the run and gets the earlier language
 * back.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken, REGISTER, RUN_PREFIX } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASES_URL = `/apps/${REGISTER}/cases`
const VIEWS_API = '/index.php/apps/openregister/api/views'
const USER_API = '/ocs/v2.php/cloud/users'
const MENU_PREFERENCE = `/index.php/apps/${REGISTER}/api/preferences/cn_saved_view_menu`
const VIEW_NAME = `${RUN_PREFIX} Termijn deze week`

let api: APIRequestContext
let token = ''
let languageBefore = ''
let viewId = ''
let menuBefore: string | null = null

/**
 * Set the signed-in account's language.
 *
 * @param value A Nextcloud language code.
 */
async function setLanguage(value: string): Promise<void> {
	const res = await api.put(`${USER_API}/admin?format=json`, {
		headers: { 'OCS-APIRequest': 'true', requesttoken: token },
		form: { key: 'language', value },
	})
	expect(
		res.ok(),
		`PUT ${USER_API}/admin language=${value} -> ${res.status()}`,
	).toBeTruthy()
}

/**
 * Open the Cases list's Views tab.
 *
 * @param page The page.
 */
async function openViewsTab(page: Page): Promise<Locator> {
	await page.goto(CASES_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	const sidebar = page.locator('.cn-index-sidebar-panel')
	if (!(await sidebar.isVisible())) {
		await page.getByTestId('cn-actions-bar-filter-button').click()
	}
	await expect(sidebar).toBeVisible({ timeout: 30_000 })
	await sidebar.locator('#tab-button-filters-tab').click()
	const panel = page.getByTestId('cn-saved-views-panel')
	await expect(panel).toBeVisible({ timeout: 15_000 })
	return panel
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const me = await api.get(`${USER_API}/admin?format=json`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(me.ok()).toBeTruthy()
	languageBefore = String((await me.json())?.ocs?.data?.language ?? '')
	await setLanguage('nl')

	const stored = await api.get(MENU_PREFERENCE, {
		headers: { requesttoken: token },
	})
	if (stored.ok()) {
		const value = (await stored.json())?.value
		menuBefore = typeof value === 'string' ? value : null
	}

	const res = await api.post(VIEWS_API, {
		headers: { requesttoken: token },
		data: {
			name: VIEW_NAME,
			description: '',
			isPublic: false,
			isDefault: false,
			query: {
				filters: {
					assignee: '@me',
					'deadline[gte]': '@today',
					'deadline[lt]': '@today+7d',
				},
				scope: `${REGISTER}/case`,
				registers: [REGISTER],
				schemas: ['case'],
			},
		},
	})
	expect(
		res.status(),
		`creating the saved view: ${await res.text()}`,
	).toBeLessThan(300)
	viewId = String((await res.json()).view.id)
})

test.afterAll(async () => {
	if (viewId !== '') {
		await api.delete(`${VIEWS_API}/${viewId}`, {
			headers: { requesttoken: token },
		})
	}
	await api
		.put(MENU_PREFERENCE, {
			headers: { requesttoken: token },
			data: { value: menuBefore ?? '' },
		})
		.catch(() => undefined)
	await setLanguage(languageBefore !== '' ? languageBefore : 'en')
	await api.dispose()
})

test.describe('a view on my own cases reads "Mijn zaken"', () => {
	test.setTimeout(180_000)

	test('the Views tab line under the view reads "Mijn zaken" alone, not "Case handler: My cases"', async ({
		page,
	}) => {
		const panel = await openViewsTab(page)
		const row = panel.locator(
			`[data-testid="cn-saved-views-item"][data-view-id="${viewId}"]`,
		)
		await expect(row).toBeVisible({ timeout: 30_000 })
		const line = row.locator('.cn-saved-views-panel__subline')
		await expect(line).toContainText(/^Mijn zaken, /, { timeout: 30_000 })
		await expect(line).not.toContainText('Behandelaar')
	})

	// @e2e case-management::termijn-deze-week
	test('the saved view "Termijn deze week" reads "Mijn zaken, termijn binnen 7 dagen" under Views in my menu', async ({
		page,
	}) => {
		// Put the view in the menu, as a handler does.
		const panel = await openViewsTab(page)
		const row = panel.locator(
			`[data-testid="cn-saved-views-item"][data-view-id="${viewId}"]`,
		)
		await expect(row).toBeVisible({ timeout: 30_000 })
		await panel
			.locator(
				`[data-testid="cn-saved-views-manage"][data-view-id="${viewId}"]`,
			)
			.locator('button')
			.first()
			.click()
		const add = page.locator(
			`[data-testid="cn-saved-views-menu"][data-view-id="${viewId}"]`,
		)
		await expect(add).toContainText(/Toevoegen aan menu/, { timeout: 10_000 })
		await add.click()
		await expect(
			page.getByTestId(`cn-nav-entry-saved-view-${viewId}`),
		).toBeVisible({ timeout: 20_000 })

		// The personal settings dialog names the view and what it shows.
		await page.goto(`/apps/${REGISTER}/#user-settings`, PAGE_LOAD)
		const settings = page.getByTestId('cn-saved-view-menu-settings')
		await expect(settings).toBeVisible(PAGE_LOAD)
		const entry = settings
			.locator('li, [role="listitem"], [class*="item"]')
			.filter({ hasText: VIEW_NAME })
			.last()
		await expect(entry).toBeVisible({ timeout: 30_000 })
		await expect(entry).toContainText('Mijn zaken, termijn binnen 7 dagen', {
			timeout: 30_000,
		})
		await expect(entry).not.toContainText('Behandelaar')
		await expect(entry).not.toContainText('deadline')
	})
})
