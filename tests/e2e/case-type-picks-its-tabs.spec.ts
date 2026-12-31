/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type picks the tabs of its cases (case-type-picks-its-tabs).
 *
 * The case page reads `caseType.tabs` through nextcloud-vue `tabsFrom`. The
 * vitest suite proves the manifest wiring; this spec proves the round trip on
 * a running instance: an administrator sets the tabs in the case type's Case
 * page card, and a case of that type then shows exactly those tabs, in that
 * order, while a case of a type that lists none still shows every tab.
 *
 * The case type is a throwaway one seeded by this run: a seeded case type's
 * tabs are not ours to change. The cases cannot be deleted (the `case` schema
 * is archival), so the run's sweep leaves them, as every case spec does.
 *
 * The Case page card and the case-type tab strip are drawn in the simple
 * structure only (`menu-layout.simple.json`); the suite's baseline is the full
 * one (ci-seed.sh), so this spec turns the setting to `simple` for its run and
 * puts back what it found, as case-access-card.spec.ts does.
 *
 * @spec openspec/changes/archive/2026-11-30-case-type-picks-its-tabs/specs/case-page/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	adoptableCaseTypes,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'

/** The admin settings endpoint that holds `menu_structure`. */
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

/** The four tabs of the spec's Inschrijving scenario, by id and by label. */
const PICKED = ['overview', 'case-files', 'case-tasks-card', 'case-timeline-panel']
const PICKED_LABELS = [
	/^(Overview|Overzicht)/,
	/^(Files|Bestanden)/,
	/^(Tasks|Taken)/,
	/^(History|Historie|Geschiedenis)/,
]

/**
 * The labels of the case page's tabs, in order: the ones on the strip, then
 * the ones folded under its last tab, "More". The board strip keeps to one
 * line (nextcloud-vue CnTabs `fitWidth`), so a tab that does not fit the
 * width is still a tab of the case, listed in More's menu.
 *
 * @param page The page with a case open.
 */
async function stripLabels(page: Page): Promise<string[]> {
	const strip = page.locator('.cn-tabs-widget').first()
	await expect(strip).toBeVisible({ timeout: 30_000 })
	await expect(strip.getByRole('tab').first()).toBeVisible({ timeout: 15_000 })
	const clean = (label: string): string => label.replace(/\s+\d+$/, '').trim()
	const shown = await strip
		.getByRole('tab')
		.filter({ visible: true })
		.evaluateAll((tabs) =>
			tabs
				.filter(
					(tab) =>
						(tab as HTMLElement).dataset.testid !== 'cn-tabs-fit-more',
				)
				.map((tab) => (tab as HTMLElement).innerText),
		)
	const more = strip.getByTestId('cn-tabs-fit-more')
	if ((await more.count()) === 0 || !(await more.first().isVisible())) {
		return shown.map(clean)
	}
	const chevron = strip.getByTestId('cn-tabs-fit-more-chevron')
	await ((await chevron.count()) > 0 ? chevron.first() : more.first()).click()
	const items = page.getByTestId('cn-tabs-fit-more-item')
	await expect(items.first()).toBeVisible({ timeout: 10_000 })
	const folded = await items.allInnerTexts()
	await page.keyboard.press('Escape')
	return [...shown, ...folded].map(clean)
}

/**
 * A published throwaway case type.
 *
 * @param api   Authenticated request context.
 * @param token CSRF request-token.
 * @param label What tells this type apart in its title.
 */
async function seedType(
	api: APIRequestContext,
	token: string,
	label: string,
): Promise<string> {
	const created = await createObject(api, token, 'caseType', {
		title: `${RUN_PREFIX} Tabs ${label}`,
		identifier: `${RUN_PREFIX.toLowerCase()}-tabs-${label}`,
		description: 'Throwaway case type whose case page tabs this run sets.',
		isDraft: false,
	})
	return objectId(created)
}

test.describe('a case type picks the tabs of its cases', () => {
	// The second test opens a case of the type the first one edits.
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	let pickingType = ''
	let pickingCase = ''
	let plainCase = ''
	let menuBefore = ''

	/**
	 * Store the menu structure the instance runs on.
	 *
	 * @param api   Authenticated request context.
	 * @param token CSRF request-token.
	 * @param value `simple` or `full`.
	 */
	async function saveMenuStructure(
		api: APIRequestContext,
		token: string,
		value: string,
	): Promise<void> {
		const saved = await api.post(SETTINGS_API, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { menu_structure: value },
		})
		expect(saved.status(), `POST /api/settings menu_structure=${value}`).toBe(
			200,
		)
	}

	test.beforeAll(async ({ playwright, baseURL }, testInfo) => {
		const storageState = testInfo.project.use.storageState as string | undefined
		const api = await playwright.request.newContext({
			baseURL,
			storageState,
			extraHTTPHeaders: { 'Accept-Language': 'en-US,en' },
		})
		const token = await getRequestToken(api)
		const today = new Date().toISOString().slice(0, 10)

		pickingType = await seedType(api, token, 'picked')
		pickingCase = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} picks its tabs`,
				caseType: pickingType,
				startDate: today,
			}),
		)

		const plainType = (await adoptableCaseTypes(api)).find(
			(type: any) => !Array.isArray(type.tabs) || type.tabs.length === 0,
		)
		const plainTypeId = plainType
			? objectId(plainType)
			: await seedType(api, token, 'plain')
		plainCase = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} keeps every tab`,
				caseType: plainTypeId,
				startDate: today,
			}),
		)

		const current = await api.get(SETTINGS_API, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		const body = await current.json()
		menuBefore = String((body.config ?? body).menu_structure ?? '')
		await saveMenuStructure(api, token, 'simple')

		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }, testInfo) => {
		const storageState = testInfo.project.use.storageState as string | undefined
		const api = await playwright.request.newContext({ baseURL, storageState })
		await saveMenuStructure(
			api,
			await getRequestToken(api),
			menuBefore === 'full' ? 'full' : 'simple',
		)
		await api.dispose()
	})

	// @e2e openspec/specs/case-page/spec.md#an-administrator-sets-the-tabs
	test("an administrator sets the tabs in the case type's Case page card", async ({
		page,
		request,
	}) => {
		await page.goto(`/apps/${REGISTER}/settings/case-types/${pickingType}`)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})

		// The Case page card is an overflow tab of the case type page: the
		// strip's Actions menu lists it beside Portal and Properties.
		await page
			.locator('.cn-tabs-widget')
			.first()
			.getByRole('button', { name: /^(Actions|Acties)$/ })
			.click()
		await page
			.getByRole('menuitem', { name: /^(Case page|Zaakpagina)$/ })
			.click()

		// The card edits each key in place: Edit opens a tag select in the
		// cell, Save writes the one key.
		const edit = page.getByRole('button', {
			name: /Edit Tabs on the case page|Tabs op de zaakpagina bewerken/,
		})
		await expect(edit).toBeVisible({ timeout: 15_000 })
		await edit.click()
		const field = page
			.locator(
				'input[aria-label="Tabs on the case page"], input[aria-label="Tabs op de zaakpagina"]',
			)
			.first()
		await expect(field).toBeVisible({ timeout: 15_000 })
		for (const id of PICKED) {
			await field.fill(id)
			await field.press('Enter')
		}
		const saved = page.waitForResponse(
			(response) =>
				response.request().method() === 'PATCH'
				&& response.url().includes(`/caseType/${pickingType}`),
		)
		const cell = field.locator(
			'xpath=ancestor::*[contains(@class, "cn-object-data-widget__cell")][1]',
		)
		await cell.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
		expect((await saved).ok()).toBe(true)

		const stored = await showObject(request, 'caseType', pickingType)
		expect(stored.tabs).toEqual(PICKED)
	})

	// @e2e openspec/specs/case-page/spec.md#an-inschrijving-shows-its-own-tabs
	test('a case of that type shows those tabs, in that order, and no other', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${pickingCase}`)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		const labels = await stripLabels(page)
		expect(labels).toHaveLength(PICKED_LABELS.length)
		PICKED_LABELS.forEach((label, index) => expect(labels[index]).toMatch(label))
		await expect(
			page
				.locator('.cn-tabs-widget')
				.first()
				.getByRole('button', { name: /^(More|Meer)/ }),
		).toHaveCount(0)
	})

	// @e2e openspec/specs/case-page/spec.md#a-case-type-without-tabs
	test('a case of a type that lists no tabs keeps every tab', async ({ page }) => {
		await page.goto(`/apps/${REGISTER}/cases/${plainCase}`)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		// Every tab the case page offers by default, more than the four picked
		// ones, among them the Contact and Email tabs the picked type drops.
		const labels = await stripLabels(page)
		expect(labels.length).toBeGreaterThan(PICKED_LABELS.length)
		expect(labels.some((label) => /^(Contact)/.test(label))).toBe(true)
		// Email is an overflow panel (board DqCaseMore). Where it is listed
		// depends on the width: the strip's Actions menu, or, once the strip
		// folds its own tabs under a "More" tab, that tab's menu. openCaseTab
		// looks in each and opens it, which is what "keeps the tab" means.
		await openCaseTab(page, /^(Email|E-mail)\b/)
	})
})
