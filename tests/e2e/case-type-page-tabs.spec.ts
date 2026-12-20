/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case type page's tabs, as board DqCaseType draws them (case-types
 * REQ-CT-15, dossiq#2591): Overview, Fields, Statuses, Phases and tasks, Rules,
 * Rights, Privacy, Translations, Versions and History, the ones that do not fit
 * in a More menu, Overview active, Edit and Download in the header; and the
 * Statuses tab lists the type's statuses.
 *
 * WHAT THIS SPEC WRITES: the structure profile, for the length of the spec.
 * The tabs are the default (simple) profile's CaseTypeDetail
 * (src/menu-layout.simple.json, `case-type-panels`); the suite's baseline is
 * the full profile (ci-seed.sh sets `menu_structure=full`), which keeps the
 * titled cards down one grid. So the spec pins `simple` and puts the
 * instance's own profile back afterwards. It reads the first published case
 * type the instance ships.
 *
 * Locale: nothing forces the language of the E2E instance, so every label is
 * matched in English or Dutch (the board's words).
 *
 * @spec openspec/specs/case-types/spec.md#req-ct-15-case-type-admin-ui-tabs
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { STORAGE_STATE } from './helpers/auth.ts'
import {
	adoptableCaseTypes,
	getRequestToken,
	listObjects,
	objectId,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

/** The board's tabs, each in English or the board's Dutch. */
const BOARD_TABS: Record<string, RegExp> = {
	Overview: /^(Overview|Overzicht)/,
	Fields: /^(Fields|Velden)/,
	Statuses: /^(Statuses|Statussen)/,
	'Phases and tasks': /^(Phases and tasks|Fasen en taken)/,
	Rules: /^(Rules|Regels)/,
	Rights: /^(Rights|Permissions|Rechten)/,
	Privacy: /^Privacy/,
	Translations: /^(Translations|Vertalingen)/,
	Versions: /^(Versions|Versies)/,
	History: /^(History|Historie|Geschiedenis)/,
}

const MORE = /^\s*(More|Meer)\s*$/

let api: APIRequestContext
let token = ''
let caseTypeId = ''
let menuBefore: 'full' | 'simple' = 'simple'

/**
 * The labels the page offers as tabs, the More menu's entries included.
 *
 * @param page The page, on a case type.
 * @return The labels, each its first line (a count follows on the next).
 */
async function offeredTabs(page: Page): Promise<string[]> {
	const firstLine = (texts: string[]) =>
		texts.map((text) => text.split('\n')[0].trim()).filter((text) => text !== '')
	const tabs = firstLine(await page.getByRole('tab').allInnerTexts())
	const more = page.getByRole('tab', { name: /^\s*(More|Meer)\s*$/ })
	if ((await more.count()) === 0) {
		return tabs
	}
	await more.first().click()
	const menu = page.getByRole('menuitem')
	await expect(menu.first()).toBeVisible()
	const inMore = firstLine(await menu.allInnerTexts())
	await page.keyboard.press('Escape')
	return [...tabs.filter((label) => !MORE.test(label)), ...inMore]
}

test.describe('Case type page tabs', () => {
	test.setTimeout(120_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		token = await getRequestToken(api)
		menuBefore = await pinMenuStructure(api, token, 'simple')
		const chosen = (await adoptableCaseTypes(api))[0]
		expect(
			chosen,
			'the instance must ship at least one published case type',
		).toBeTruthy()
		caseTypeId = objectId(chosen)
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, menuBefore)
		await api.dispose()
	})

	// @e2e admin-settings::tab-layout
	// @e2e case-types::ct-15a-tab-layout
	// @e2e admin-settings::tab-layout
	test("offers the board's tabs, Overview first, with Edit and Download in the header", async ({
		page,
	}) => {
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`)
		await dismissSupportDialog(page)
		await expect(page.getByRole('tab').first()).toBeVisible({ timeout: 30_000 })

		expect(
			(
				await page.getByRole('tab', { selected: true }).first().innerText()
			).trim(),
		).toMatch(BOARD_TABS.Overview)

		const offered = await offeredTabs(page)
		for (const [name, label] of Object.entries(BOARD_TABS)) {
			expect(
				offered.some((text) => label.test(text)),
				`${name} is offered (got ${offered.join(', ')})`,
			).toBe(true)
		}

		await expect(
			page.getByRole('button', { name: /^(Edit|Bewerken)$/ }).first(),
		).toBeVisible()
		await expect(
			page.getByRole('button', { name: /^(Download|Downloaden)$/ }).first(),
		).toBeVisible()
	})

	// @e2e case-types::ct-15b-the-statuses-tab-lists-the-case-types-statuses
	// @e2e case-types::the-statuses-tab-lists-the-case-types-statuses
	test("the Statuses tab lists the case type's statuses and carries their number", async ({
		page,
	}) => {
		const statuses = await listObjects(api, 'statusType', {
			caseType: caseTypeId,
		})
		expect(statuses.length, 'the case type has statuses').toBeGreaterThan(0)

		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`)
		await dismissSupportDialog(page)
		await expect(page.getByRole('tab').first()).toBeVisible({ timeout: 30_000 })
		// At a narrow width Statuses sits in the More menu; the count goes with it.
		const tab = page.getByRole('tab', { name: /(Statuses|Statussen)/ })
		if ((await tab.count()) > 0) {
			await expect(tab.first()).toContainText(String(statuses.length))
			await tab.first().click()
		} else {
			await page.getByRole('tab', { name: MORE }).first().click()
			const entry = page
				.getByRole('menuitem', { name: /(Statuses|Statussen)/ })
				.first()
			await expect(entry).toContainText(String(statuses.length))
			await entry.click()
		}

		// The tab's first table is the statuses; the results follow in a second one.
		const panel = page.locator('[role="tabpanel"]:visible').first()
		await expect(panel.locator('table').first().locator('tbody tr')).toHaveCount(
			statuses.length,
		)
	})

	// @e2e case-types::the-strip-reads-as-the-board
	test("the strip carries the board's tabs in the board's order, and Portal is an overflow tab", async ({
		page,
	}) => {
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`)
		await dismissSupportDialog(page)
		await expect(page.getByRole('tab').first()).toBeVisible({ timeout: 30_000 })

		// The tabs in the strip, the More tab itself left out.
		const strip = (await page.getByRole('tab').allInnerTexts())
			.map((text) => text.split('\n')[0].trim())
			.filter((text) => text !== '' && !MORE.test(text))

		// Every board tab is offered, and in the board's order: Overview,
		// Fields, Statuses, Phases and tasks, Rules, Rights, Privacy,
		// Translations, Versions, History.
		const offered = await offeredTabs(page)
		const positions = Object.entries(BOARD_TABS).map(([name, label]) => {
			const at = offered.findIndex((text) => label.test(text))
			expect(
				at,
				`${name} is offered (got ${offered.join(', ')})`,
			).toBeGreaterThanOrEqual(0)
			return at
		})
		expect(positions, `the board's order (got ${offered.join(', ')})`).toEqual(
			[...positions].sort((a, b) => a - b),
		)

		// AND Portal is an overflow tab: neither in the strip nor in its More
		// menu, but in the overflow menu beside the strip (`overflow: true`
		// under `overflowMenu: separate`), and choosing it opens its panel.
		expect(
			strip.some((text) => /^Portal\b/.test(text)),
			`Portal is not in the strip (got ${strip.join(', ')})`,
		).toBe(false)
		expect(
			offered.some((text) => /^Portal\b/.test(text)),
			`Portal is not under More (got ${offered.join(', ')})`,
		).toBe(false)
		const panels = page.getByRole('group', { name: 'case-type-panels' })
		await panels.getByRole('button', { name: /^(Actions|Acties)$/ }).click()
		const portal = page.getByRole('menuitem', { name: /^Portal\b/ })
		await expect(portal).toBeVisible()
		await portal.click()
		await expect(page.getByRole('tabpanel', { name: /^Portal\b/ })).toBeVisible({
			timeout: 30_000,
		})
	})
})
