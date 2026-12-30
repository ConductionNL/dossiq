/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The simple structure, in a browser: nine entries, the first group bare and
 * two under a caption, and the pages that left the menu one link away.
 *
 * The CI instance runs on the full structure (tests/e2e/ci-seed.sh sets it),
 * so this spec turns the setting to `simple` through the same endpoint the
 * admin tab uses, and puts back what it found. The suite runs one worker,
 * serially, so no other spec sees the menu change under it.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON, and what stops it. A menu
 * that failed to build renders nothing, and "the retired entries are absent"
 * holds on an empty navigation. So the nine entries are asserted PRESENT and
 * in order first, and absence is only read after that.
 */

import { expect, test } from '@playwright/test'
import {
	captureStorageState,
	ensureUser,
	provisioningContext,
	storageStatePath,
} from './helpers/auth.ts'
import { getRequestToken, RUN_PREFIX } from './helpers/fixtures.ts'

const SETTINGS_API = '/index.php/apps/dossiq/api/settings'

/** A handler in no group, for what the menu leaves out for a non-administrator. */
const HANDLER = `e2e-menu-${RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]/g, '')}`
const HANDLER_PASSWORD = 'e2e-Menu-handler-2026!'

/**
 * Advanced's settings, as the simple profile's Advanced foldout lists them
 * for every reader (REQ-DASH-014b names these four first).
 */
const ADVANCED = ['Personal settings', 'Case types', 'Attributes', 'Templates']

/**
 * The nine entries, in order, each in English and in Dutch, as
 * src/menu-layout.simple.json declares them. The procedure-named Woo requests
 * entry is gone (decision 182: code and menus are generic); Objects
 * (CaseObjectsMenu) holds its place, and the queue and the board carry the
 * layout's own labels.
 */
const ENTRIES: RegExp[] = [
	/^Dashboard$/i,
	/^(My work|Mijn werk)$/i,
	/^(Queue|Wachtrij)$/i,
	/^(All cases|Alle zaken)$/i,
	/^(Work board|Werkbord)$/i,
	/^(Tasks|Taken)$/i,
	/^(Objects|Objecten)$/i,
	/^(Contacts|Contacten)$/i,
	/^(Organisations|Organisaties)$/i,
]

/**
 * The caption nextcloud-vue puts above a person's own saved views (My views).
 * What sits under it is that person's data, not the app's structure.
 */
const MY_VIEWS_CAPTION = '[data-testid="cn-nav-caption-saved-views-caption"]'

test.describe('The simple structure', () => {
	test.setTimeout(300_000)

	let before = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: 'tests/e2e/.auth/user.json',
		})
		const current = await api.get(SETTINGS_API, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(current.status(), 'GET /api/settings').toBe(200)
		const body = await current.json()
		before = String((body.config ?? body).menu_structure ?? '')

		const saved = await api.post(SETTINGS_API, {
			headers: {
				requesttoken: await getRequestToken(api),
				'Content-Type': 'application/json',
			},
			data: { menu_structure: 'simple' },
		})
		expect(saved.status(), 'POST /api/settings menu_structure=simple').toBe(200)
		expect((await saved.json()).config.menu_structure).toBe('simple')
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: 'tests/e2e/.auth/user.json',
		})
		await api.post(SETTINGS_API, {
			headers: {
				requesttoken: await getRequestToken(api),
				'Content-Type': 'application/json',
			},
			// An instance that never set the key gets `simple` back, which is
			// what an unset key reads as.
			data: { menu_structure: before === 'full' ? 'full' : 'simple' },
		})
		await api.dispose()
	})

	// @e2e openspec/specs/nav-dedup-and-grouping/spec.md#a-case-handler-opens-dossiq-on-a-new-instance
	// Two captions since d5252bdbd: the first group (Dashboard, My work, Team
	// queue) has no caption, as on DqSidebar, and Cases and Relations keep
	// theirs. The StartCaption this asserted is the one that commit removed.
	test('the menu shows nine entries, the first group bare and two under a caption', async ({
		page,
	}) => {
		await page.goto('/apps/dossiq/')

		const nav = page.locator('#app-navigation-vue, .app-navigation').first()
		await expect(nav).toBeVisible({ timeout: 60_000 })

		for (const id of ['CasesCaption', 'RelationsCaption']) {
			await expect(
				nav.getByTestId(`cn-nav-caption-${id}`),
				`the caption ${id} must be in the menu`,
			).toBeVisible({ timeout: 30_000 })
		}
		await expect(
			nav.getByTestId('cn-nav-caption-StartCaption'),
			'the first group carries no caption',
		).toHaveCount(0)

		// The main list only: the footer and the settings foldout are separate
		// regions and keep their own entries. A person's own saved views follow
		// under My views (another spec in the same run may have pinned one), so
		// counting stops at that caption.
		const names = await nav
			.locator('.app-navigation__list')
			.first()
			.evaluate((list, myViews) => {
				const out: string[] = []
				for (const node of Array.from(
					list.querySelectorAll(`.app-navigation-entry__name, ${myViews}`),
				)) {
					if (node.matches(myViews)) {
						break
					}
					out.push((node.textContent ?? '').trim())
				}
				return out
			}, MY_VIEWS_CAPTION)
		expect(
			names,
			'the main menu must hold exactly the nine entries',
		).toHaveLength(ENTRIES.length)
		ENTRIES.forEach((pattern, index) => {
			expect(names[index], `entry ${index + 1}`).toMatch(pattern)
		})
	})

	// @e2e openspec/specs/nav-dedup-and-grouping/spec.md#a-page-that-left-the-menu-is-one-link-away
	test('your queue is one link away from My work, and its page still opens by address', async ({
		page,
	}) => {
		await page.goto('/apps/dossiq/')
		// REQ-PNDG-009: My work offers LINKS to the pages that left the menu.
		const link = page.getByRole('link', {
			name: /^(Your queue|Jouw wachtrij)$/i,
		})
		await expect(link.first()).toBeVisible({ timeout: 60_000 })
		await link.first().click()
		await expect(page).toHaveURL(/\/my-queue/, { timeout: 30_000 })

		// The deep link works without the menu entry.
		await page.goto('/apps/dossiq/end-of-day')
		await expect(page).toHaveURL(/\/end-of-day/)
		await expect(
			page
				.getByText(
					/Close out your day|Close the day|Sluit je dag af|Sluit de dag af/i,
				)
				.first(),
		).toBeVisible({ timeout: 60_000 })
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-014b-navigation-header
	test('on the dashboard the menu marks Dashboard current, has no Decisions entry, and Advanced at its foot holds the settings, Admin settings for an administrator only', async ({
		page,
		browser,
		baseURL,
		playwright,
	}) => {
		/**
		 * Read the navigation's entries after opening Advanced.
		 *
		 * @param target The page, signed in as the reader.
		 * @return Every entry name, top to bottom.
		 */
		async function entriesWithAdvancedOpen(
			target: typeof page,
		): Promise<string[]> {
			await target.goto('/apps/dossiq/dashboard')
			const nav = target
				.locator('#app-navigation-vue, .app-navigation')
				.first()
			const dashboard = nav.getByRole('link', { name: /^Dashboard$/ })
			await expect(dashboard).toBeVisible({ timeout: 60_000 })
			await expect(
				dashboard,
				'the Dashboard entry is the current page',
			).toHaveAttribute('aria-current', 'page')
			await expect(
				nav.locator('[aria-current="page"]'),
				'one current entry',
			).toHaveCount(1)

			// Help and guidance, then Advanced, at the foot, below the main list.
			const help = nav.getByRole('link', { name: /^Help and guidance$/ })
			const advanced = nav.getByText('Advanced', { exact: true })
			await expect(help).toBeVisible()
			await expect(advanced).toBeVisible()
			const [mainBox, helpBox, advancedBox] = await Promise.all([
				nav.getByRole('link', { name: /^Organisations$/ }).boundingBox(),
				help.boundingBox(),
				advanced.boundingBox(),
			])
			expect(
				helpBox!.y,
				'Help and guidance sits below the main list',
			).toBeGreaterThan(mainBox!.y)
			expect(
				advancedBox!.y,
				'Advanced sits below Help and guidance',
			).toBeGreaterThan(helpBox!.y)

			await advanced.click()
			await expect(
				nav.getByRole('link', { name: /^Personal settings$/ }),
			).toBeVisible({ timeout: 30_000 })
			return (await nav.locator('a').allInnerTexts())
				.map((text) => text.trim())
				.filter(Boolean)
		}

		// The administrator: Advanced holds the settings and Admin settings.
		const admin = await entriesWithAdvancedOpen(page)
		for (const name of [...ADVANCED, 'Admin settings']) {
			expect(admin, `Advanced holds ${name} for an administrator`).toContain(
				name,
			)
		}
		expect(
			admin.filter((name) => /^(Decisions|Besluiten)$/i.test(name)),
			'no Decisions entry',
		).toEqual([])

		// A handler: the same foot, without Admin settings.
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', HANDLER, HANDLER_PASSWORD)
		await provisioning.dispose()
		const statePath = storageStatePath(HANDLER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: HANDLER,
			password: HANDLER_PASSWORD,
			statePath,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: statePath,
		})
		const handler = await entriesWithAdvancedOpen(await context.newPage())
		expect(handler, 'Advanced holds Personal settings for a handler').toContain(
			'Personal settings',
		)
		expect(handler, 'Admin settings is for an administrator only').not.toContain(
			'Admin settings',
		)
		expect(
			handler.filter((name) => /^(Decisions|Besluiten)$/i.test(name)),
			'no Decisions entry',
		).toEqual([])
		await context.close()
	})
})
