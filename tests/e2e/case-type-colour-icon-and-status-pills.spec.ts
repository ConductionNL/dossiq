/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pills above a case's title and a pinned case type's menu entry take the
 * colours and icons the case type and its status name (case-types
 * "A case type carries a colour and an icon" and "A shipped status takes the
 * colour its boards draw").
 *
 * - a Woo request: a case of the shipped Woo-verzoek case type (red,
 *   FileDocumentOutline) has a red type pill, and the Woo request view added
 *   to the menu from the Cases list's Views tab draws the document icon.
 * - a case type without them: a case type with no colour and no icon draws
 *   its type pill in the neutral tone, and its menu entry falls back to the
 *   library's filter icon.
 * - a case in progress: a case in the shipped status "In behandeling" has a
 *   purple status pill, in the simple structure (the status pill above the
 *   title) and in the full one (the status chip in the header).
 *
 * The pills are drawn by the simple structure (menu-layout.simple.json
 * `typePill` / `statusPill`); each test pins the structure it reads and puts
 * the instance's choice back afterwards, and the admin's menu preference is
 * restored too. Hermetic: cases and the colourless case type carry the run
 * prefix and are removed afterwards.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

/** The shipped Woo-verzoek case type (lib/Settings, woo package) and its "In behandeling" status. */
const WOO_CASE_TYPE = '3c0f5a00-0000-4000-a000-00000000a002'
const WOO_IN_PROGRESS = '3c0f5a00-0000-4000-a000-00000000b012'

/** The Woo request view the manifest delta offers (CaseTypeViews::WOO_VIEW). */
const WOO_VIEW = `default:case-type-${WOO_CASE_TYPE}`

/** The admin's left-menu views, and the case types the admin pinned (MenuCaseTypesService::USER_KEY). */
const MENU_PREFERENCE = '/index.php/apps/dossiq/api/preferences/cn_saved_view_menu'
const PINNED_KEY = 'menu_case_types'

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'
let menuBefore: unknown = null
let pinnedBefore = ''

/**
 * The admin's stored pinned case types, '' when none is stored.
 *
 * @return The stored JSON list.
 */
async function readPinned(): Promise<string> {
	const result = await occRun(['user:setting', 'admin', 'dossiq', PINNED_KEY])
	return result.code === 0 ? result.output.trim() : ''
}

/**
 * Open a case's page.
 *
 * @param page The page.
 * @param id   The case's uuid.
 */
async function openCase(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/dossiq/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
}

/**
 * Put a case type's view in the left menu from the Cases list's Views tab,
 * the way a reader does: side panel, Views, More default views, Manage, Add to menu.
 *
 * @param page The page.
 * @param id   The view's id (`default:<slug>`).
 * @return The view's menu entry.
 */
async function addViewToMenu(page: Page, id: string): Promise<Locator> {
	await page.goto('/apps/dossiq/cases', PAGE_LOAD)
	await dismissSupportDialog(page)
	const sidebar = page.locator('.cn-index-sidebar-panel')
	if (!(await sidebar.isVisible())) {
		await page.getByTestId('cn-actions-bar-filter-button').click()
	}
	await expect(sidebar).toBeVisible({ timeout: 30_000 })
	await sidebar.locator('#tab-button-filters-tab').click()
	const panel = page.getByTestId('cn-saved-views-panel')
	await expect(panel).toBeVisible({ timeout: 15_000 })

	// Case type views are secondary: they sit behind "More default views".
	const manage = panel.locator(
		`[data-testid="cn-saved-views-manage"][data-view-id="${id}"]`,
	)
	if (!(await manage.isVisible())) {
		await panel
			.getByRole('button', {
				name: /^(More default views|Meer standaardweergaven)$/i,
			})
			.click()
	}
	await expect(manage).toBeVisible({ timeout: 15_000 })
	await manage.locator('button').first().click()
	await page
		.locator(`[data-testid="cn-saved-views-menu"][data-view-id="${id}"]`)
		.click()

	const entry = page.getByTestId(`cn-nav-entry-saved-view-${id}`)
	await expect(entry, 'the view stands in the left menu').toBeVisible({
		timeout: 20_000,
	})
	return entry
}

test.describe('Case type colour and icon, and the shipped status colour', () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: process.env.ADMIN_USER ?? 'admin',
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		structureBefore = await pinMenuStructure(api, token, 'simple')
		const menu = await api.get(MENU_PREFERENCE, {
			headers: { requesttoken: token },
		})
		menuBefore = (await menu.json())?.value ?? null
		pinnedBefore = await readPinned()
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, structureBefore)
		await api
			.put(MENU_PREFERENCE, {
				headers: { requesttoken: token },
				data: {
					value:
						menuBefore === null
							? ''
							: typeof menuBefore === 'string'
								? menuBefore
								: JSON.stringify(menuBefore),
				},
			})
			.catch(() => undefined)
		if (pinnedBefore === '') {
			await occRun([
				'user:setting',
				'--delete',
				'admin',
				'dossiq',
				PINNED_KEY,
			]).catch(() => undefined)
		} else {
			await occRun([
				'user:setting',
				'admin',
				'dossiq',
				PINNED_KEY,
				pinnedBefore,
			]).catch(() => undefined)
		}
		await cleanupRunObjects(api, token, ['case', 'caseType'])
		await api.dispose()
	})

	test.beforeEach(async () => {
		// Each test reads the menu it builds, not one a test before it left.
		await api.put(MENU_PREFERENCE, {
			headers: { requesttoken: token },
			data: { value: '' },
		})
	})

	// @e2e case-types::a-woo-request
	test('a Woo request case has a red type pill, and the Woo request menu entry shows the document icon', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const woo = await seedCase(api, token, {
			title: `${RUN_PREFIX} Woo-verzoek pil`,
			caseType: WOO_CASE_TYPE,
		})

		await openCase(page, objectId(woo))
		const typePill = page.getByTestId('cn-detail-page-pill-type')
		await expect(typePill).toHaveText(/Woo (request|verzoek)/i, {
			timeout: 30_000,
		})
		// Red is the library badge's `error` tone (STATUS_COLOUR_BADGE_VARIANTS).
		await expect(typePill).toHaveClass(/cn-status-badge--error/)

		const entry = await addViewToMenu(page, WOO_VIEW)
		await expect(entry.locator('.app-navigation-entry__name')).toHaveText(
			/Woo (request|verzoek)/i,
		)
		await expect(
			entry.locator('.app-navigation-entry-icon .material-design-icon'),
		).toHaveClass(/file-document-outline-icon/)
		await expect(
			entry.locator('.app-navigation-entry-icon .material-design-icon'),
		).not.toHaveClass(/filter-variant-icon/)
	})

	// @e2e case-types::a-case-type-without-them
	test('a case type with no colour and no icon draws a neutral type pill and a filter icon in the menu', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const title = `${RUN_PREFIX} Kleurloos zaaktype`
		const caseType = await createObject(api, token, 'caseType', {
			title,
			identifier: `${RUN_PREFIX.toLowerCase()}-kleurloos`,
			description: 'A case type with no colour and no icon (e2e).',
			isDraft: false,
		})
		const caseTypeId = objectId(caseType)
		expect(caseType.colour ?? null, 'the case type names no colour').toBeNull()
		expect(caseType.icon ?? null, 'the case type names no icon').toBeNull()
		const kase = await seedCase(api, token, {
			title: `${RUN_PREFIX} Zaak zonder kleur`,
			caseType: caseTypeId,
		})

		await openCase(page, objectId(kase))
		const typePill = page.getByTestId('cn-detail-page-pill-type')
		await expect(typePill).toHaveText(title, { timeout: 30_000 })
		await expect(typePill).toHaveClass(/cn-status-badge--default/)

		// Pinned, the case type becomes a view of the case list (case-type-pins-are-views).
		const pinned = await occRun([
			'user:setting',
			'admin',
			'dossiq',
			PINNED_KEY,
			JSON.stringify([WOO_CASE_TYPE, caseTypeId]),
		])
		expect(pinned.code, pinned.output).toBe(0)
		const entry = await addViewToMenu(page, `default:case-type-${caseTypeId}`)
		await expect(entry.locator('.app-navigation-entry__name')).toHaveText(title)
		await expect(
			entry.locator('.app-navigation-entry-icon .material-design-icon'),
		).toHaveClass(/filter-variant-icon/)
	})

	// @e2e case-types::a-case-in-progress
	test('a case in the shipped status In behandeling has a purple status pill, in both structures', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const kase = await seedCase(api, token, {
			title: `${RUN_PREFIX} In behandeling paars`,
			caseType: WOO_CASE_TYPE,
			status: WOO_IN_PROGRESS,
		})
		expect(kase.status).toBe(WOO_IN_PROGRESS)

		await openCase(page, objectId(kase))
		const statusPill = page.getByTestId('cn-detail-page-pill-status')
		await expect(statusPill).toHaveText(/In (progress|behandeling)/i, {
			timeout: 30_000,
		})
		await expect(statusPill).toHaveClass(/cn-status-badge--purple/)

		await saveMenuStructure(api, token, 'full')
		try {
			await openCase(page, objectId(kase))
			const chip = page
				.getByTestId('cn-detail-header-chip-status')
				.locator('.cn-status-badge')
			await expect(chip).toHaveClass(/cn-status-badge--purple/, {
				timeout: 30_000,
			})
		} finally {
			await saveMenuStructure(api, token, 'simple')
		}
	})
})
