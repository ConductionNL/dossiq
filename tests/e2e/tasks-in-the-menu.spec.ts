/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where the task list stands in the menu, in a browser: under the Cases
 * caption in the simple structure, inside the My work group in the full one,
 * one link away from My work, and still at /tasks for a bookmark.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON, and what stops it. A menu
 * that failed to build holds no Tasks entry anywhere, so "Tasks is not a
 * top-level entry" would pass on an empty navigation. Every test therefore
 * finds the Tasks entry PRESENT first, and reads its place only after that.
 * The place is read from the DOM order of the captions and entries, so an
 * entry that moved one group up or down fails, not just one that vanished.
 *
 * The structure profile is pinned per describe and put back afterwards
 * (helpers/menu-structure.ts); the suite runs one worker, serially, so no
 * other spec sees the menu change under it.
 *
 * @spec openspec/specs/task-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken } from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

/** The Tasks entry's name, in both languages. */
const TASKS = /^(Tasks|Taken)$/i

/** The caption nextcloud-vue puts above a person's own saved views. */
const MY_VIEWS_CAPTION = 'cn-nav-caption-saved-views-caption'

/** One row of the main menu list, in DOM order: a caption or an entry name. */
interface MenuRow {
	kind: 'caption' | 'entry'
	text: string
	/** The entry's group: the name of the parent entry it is nested under, '' at the top level. */
	parent: string
}

/**
 * Read the main menu list in DOM order, captions and entries together, up to
 * a person's own saved views (their data, not the app's structure).
 *
 * @param page A page showing dossiq.
 * @return The rows, in order.
 */
async function readMenu(page: Page): Promise<MenuRow[]> {
	const nav = page.locator('#app-navigation-vue, .app-navigation').first()
	await expect(nav).toBeVisible(PAGE_LOAD)
	await expect(
		nav.locator('.app-navigation-entry__name').filter({ hasText: TASKS }).first(),
		'the Tasks entry must be in the menu at all',
	).toBeAttached({ timeout: 60_000 })

	return nav.locator('.app-navigation__list').first().evaluate((list, myViews) => {
		const out: { kind: 'caption' | 'entry', text: string, parent: string }[] = []
		const nodes = Array.from(list.querySelectorAll('[data-testid^="cn-nav-caption-"], .app-navigation-entry__name'))
		for (const node of nodes) {
			if (node.getAttribute('data-testid') === myViews) {
				break
			}
			if (node.matches('[data-testid^="cn-nav-caption-"]')) {
				out.push({ kind: 'caption', text: String(node.getAttribute('data-testid')).replace('cn-nav-caption-', ''), parent: '' })
				continue
			}
			// The entry's own <li>, then the <li> of the entry it is nested under.
			const own = node.closest('li')
			const outer = own?.parentElement?.closest('li')
			const parentName = outer && list.contains(outer)
				? (outer.querySelector('.app-navigation-entry__name')?.textContent ?? '').trim()
				: ''
			out.push({ kind: 'entry', text: (node.textContent ?? '').trim(), parent: parentName })
		}
		return out
	}, MY_VIEWS_CAPTION)
}

test.describe('Tasks in the simple menu', () => {
	test.setTimeout(180_000)

	let before: 'full' | 'simple' = 'simple'

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		before = await pinMenuStructure(api, await getRequestToken(api), 'simple')
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		await saveMenuStructure(api, await getRequestToken(api), before)
		await api.dispose()
	})

	// @e2e task-management::tasks-stands-under-cases-in-the-simple-menu
	test('Tasks stands under the Cases caption, after All cases and the board and before Objects', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/dossiq/', PAGE_LOAD)
		const rows = await readMenu(page)

		const tasksAt = rows.findIndex((row) => row.kind === 'entry' && TASKS.test(row.text))
		expect(tasksAt, `Tasks in ${JSON.stringify(rows)}`).toBeGreaterThan(-1)

		// The nearest caption above Tasks is Cases.
		const captionAbove = rows.slice(0, tasksAt).reverse().find((row) => row.kind === 'caption')
		expect(captionAbove?.text, 'the caption Tasks stands under').toBe('CasesCaption')

		// Inside that group: All cases and the board before it, Objects right after it.
		const casesAt = rows.findIndex((row) => row.kind === 'caption' && row.text === 'CasesCaption')
		const groupBefore = rows.slice(casesAt + 1, tasksAt).map((row) => row.text)
		expect(groupBefore, 'All cases and the board come first').toEqual([
			expect.stringMatching(/^(All cases|Alle zaken)$/i),
			expect.stringMatching(/^(Work board|Werkbord)$/i),
		])
		expect(rows[tasksAt + 1]?.text, 'Objects follows Tasks').toMatch(/^(Objects|Objecten)$/i)

		// And not in the first, captionless group beside Dashboard, My work and the queue.
		const firstCaption = rows.findIndex((row) => row.kind === 'caption')
		const firstGroup = rows.slice(0, firstCaption).map((row) => row.text)
		expect(firstGroup, 'the first group holds Dashboard and My work').toEqual(
			expect.arrayContaining([expect.stringMatching(/^Dashboard$/i), expect.stringMatching(/^(My work|Mijn werk)$/i)]),
		)
		expect(firstGroup.filter((name) => TASKS.test(name)), 'no Tasks in the first group').toEqual([])
	})

	// @e2e task-management::existing-tasks-deep-links-continue-to-resolve
	test('a bookmark to /tasks opens the Tasks index itself, with no redirect', async ({ page }) => {
		const response = await page.goto('/index.php/apps/dossiq/tasks', PAGE_LOAD)
		expect(response?.status(), 'the address answers').toBe(200)

		// The SPA's own router resolves it: the Tasks index page renders its
		// table, and the address is still /tasks afterwards.
		await expect(page.getByTestId('cn-index-page')).toBeVisible({ timeout: 60_000 })
		await expect(page).toHaveURL(/\/apps\/dossiq\/tasks\/?(\?.*)?$/)
		await expect(
			page.locator('.app-navigation-entry.active, .app-navigation-entry--active, [aria-current="page"]')
				.filter({ hasText: TASKS })
				.first(),
			'the menu marks Tasks as the current page',
		).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText(/^(Page not found|Pagina niet gevonden)$/i)).toHaveCount(0)
	})

	// @e2e task-management::task-list-is-reachable-from-mijn-werk
	test('My work offers a Tasks link above the fold that opens /tasks', async ({ page }) => {
		await page.goto('/index.php/apps/dossiq/', PAGE_LOAD)

		// In the page, not the menu: the menu's own entry is not the affordance.
		const content = page.locator('#app-content-vue, #app-content, .app-content').first()
		const link = content.getByRole('link', { name: TASKS }).first()
		await expect(link, 'My work names the task list').toBeVisible({ timeout: 60_000 })

		const box = await link.boundingBox()
		const viewport = page.viewportSize()
		expect(box, 'the link has a box').not.toBeNull()
		expect((box?.y ?? 0) + (box?.height ?? 0), 'the link sits above the fold').toBeLessThanOrEqual(viewport?.height ?? 0)

		await link.click()
		await expect(page).toHaveURL(/\/apps\/dossiq\/tasks\/?(\?.*)?$/, { timeout: 30_000 })
		await expect(page.getByTestId('cn-index-page')).toBeVisible({ timeout: 60_000 })
	})
})

test.describe('Tasks in the full menu', () => {
	test.setTimeout(180_000)

	let before: 'full' | 'simple' = 'simple'

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		before = await pinMenuStructure(api, await getRequestToken(api), 'full')
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		await saveMenuStructure(api, await getRequestToken(api), before)
		await api.dispose()
	})

	// @e2e task-management::tasks-stands-under-my-work-in-the-full-menu
	test('Tasks is a child of the My work group, not a top-level entry', async ({ page }) => {
		await page.goto('/index.php/apps/dossiq/', PAGE_LOAD)
		const rows = await readMenu(page)

		const tasks = rows.filter((row) => row.kind === 'entry' && TASKS.test(row.text))
		expect(tasks, `Tasks once in ${JSON.stringify(rows)}`).toHaveLength(1)
		expect(tasks[0].parent, 'the group Tasks is nested under').toMatch(/^(My work|Mijn werk)$/i)

		// Nothing named Tasks among the top-level entries.
		const topLevel = rows.filter((row) => row.kind === 'entry' && row.parent === '').map((row) => row.text)
		expect(topLevel, 'the top level holds My work').toEqual(
			expect.arrayContaining([expect.stringMatching(/^(My work|Mijn werk)$/i)]),
		)
		expect(topLevel.filter((name) => TASKS.test(name)), 'no flat Tasks entry').toEqual([])
	})
})
