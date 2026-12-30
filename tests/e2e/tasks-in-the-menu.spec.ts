/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where the task list stands, and that it is still where links point.
 *
 * REQ-TASK nav placement: Tasks is not a top-level entry. In the simple
 * structure it stands under the Cases caption, after All cases and the work
 * board and before Objects; in the full structure it is a child of the My work
 * group. My work itself offers the way to the whole list, and an old /tasks
 * link still opens the Tasks page.
 *
 * The suite runs on the full structure; the simple test switches the setting
 * through the endpoint the admin tab uses and the spec puts back what it found.
 * A menu that failed to build would pass every "is not at the top" check, so
 * each test first reads the entries that ARE there.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken } from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const TASKS = /^(Tasks|Taken)$/

/** The main menu's entries and captions, in the order they are drawn. */
async function menuInOrder(page: Page): Promise<string[]> {
	const list = page.locator('[id^="app-navigation"] .app-navigation__list').first()
	await expect(list).toBeVisible({ timeout: 60_000 })
	await expect(list.locator('.app-navigation-entry__name').first()).toBeVisible({
		timeout: 30_000,
	})
	return list.evaluate((root) =>
		Array.from(
			root.querySelectorAll(
				'[data-testid^="cn-nav-caption-"], .app-navigation-entry__name',
			),
		).map((node) => {
			const caption = node.getAttribute('data-testid')
			return caption
				? `#${caption.replace('cn-nav-caption-', '')}`
				: (node.textContent ?? '').trim()
		}),
	)
}

/** Each top-level entry of the main menu with the names of its children. */
async function menuTree(
	page: Page,
): Promise<Array<{ name: string; children: string[] }>> {
	const list = page.locator('[id^="app-navigation"] .app-navigation__list').first()
	await expect(list.locator('.app-navigation-entry__name').first()).toBeVisible({
		timeout: 60_000,
	})
	return list.evaluate((root) =>
		Array.from(root.children)
			.map((item) => ({
				name: (
					item.querySelector('.app-navigation-entry__name')?.textContent
					?? ''
				).trim(),
				children: Array.from(
					item.querySelectorAll(
						'.app-navigation-entry__children .app-navigation-entry__name',
					),
				).map((node) => (node.textContent ?? '').trim()),
			}))
			.filter((entry) => entry.name !== ''),
	)
}

test.describe.serial('Tasks in the menu', () => {
	test.setTimeout(180_000)

	let before: 'full' | 'simple' = 'full'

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
	test('in the full structure Tasks is a child of My work, not a top-level entry', async ({
		page,
	}) => {
		// On the Tasks page its group is open, so the entry the page lit up is read where it stands.
		await page.goto('/index.php/apps/dossiq/tasks', PAGE_LOAD)
		await dismissSupportDialog(page)

		const tree = await menuTree(page)
		const myWork = tree.find((entry) => /^(My work|Mijn werk)$/.test(entry.name))
		expect(
			myWork,
			`a My work group among ${tree.map((entry) => entry.name).join(' | ')}`,
		).toBeTruthy()
		expect(
			myWork!.children.some((name) => TASKS.test(name)),
			`Tasks among ${myWork!.children.join(', ')}`,
		).toBe(true)
		expect(
			tree.filter((entry) => TASKS.test(entry.name)),
			'no top-level Tasks entry',
		).toHaveLength(0)
	})

	// @e2e task-management::task-list-is-reachable-from-mijn-werk
	test('My work offers View all on its tasks, above the fold, and it opens /tasks', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/dossiq/', PAGE_LOAD)
		await dismissSupportDialog(page)

		const viewAll = page
			.locator('a[href$="/apps/dossiq/tasks"]')
			.filter({ hasText: /^(View all|Alles bekijken|Bekijk alles)$/ })
			.first()
		await expect(viewAll).toBeVisible({ timeout: 30_000 })
		const box = await viewAll.boundingBox()
		const viewport = page.viewportSize()
		expect(
			box && viewport && box.y + box.height <= viewport.height,
			'the link is above the fold',
		).toBeTruthy()

		await viewAll.click()
		await expect(page).toHaveURL(/\/apps\/dossiq\/tasks(\?|$)/)
		await expect(
			page.locator('[id^="app-navigation"] a[aria-current="page"]').first(),
			'the menu lights up Tasks',
		).toHaveText(TASKS, { timeout: 30_000 })
		await expect(page.getByRole('table')).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByRole('columnheader', { name: /^(Task|Taak)$/ }),
		).toBeVisible()
	})

	// @e2e task-management::existing-tasks-deep-links-continue-to-resolve
	test('an old /tasks link opens the Tasks list itself, with no redirect', async ({
		page,
	}) => {
		const response = await page.goto('/index.php/apps/dossiq/tasks', PAGE_LOAD)
		expect(response?.status()).toBe(200)
		await dismissSupportDialog(page)

		await expect(
			page.locator('[id^="app-navigation"] a[aria-current="page"]').first(),
			'the menu lights up Tasks',
		).toHaveText(TASKS, { timeout: 30_000 })
		await expect(page.getByRole('table')).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByRole('columnheader', { name: /^(Task|Taak)$/ }),
		).toBeVisible()
		await expect(page.getByRole('table')).toBeVisible({ timeout: 30_000 })
		expect(new URL(page.url()).pathname).toBe('/index.php/apps/dossiq/tasks')
		await expect(
			page.getByText(/^(Page not found|Pagina niet gevonden)$/),
		).toHaveCount(0)
	})

	// @e2e task-management::tasks-stands-under-cases-in-the-simple-menu
	test('in the simple structure Tasks stands under Cases, after the board and before Objects', async ({
		page,
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		await saveMenuStructure(api, await getRequestToken(api), 'simple')
		await api.dispose()

		await page.goto('/index.php/apps/dossiq/', PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByTestId('cn-nav-caption-CasesCaption')).toBeVisible({
			timeout: 30_000,
		})

		const order = await menuInOrder(page)
		const at = (pattern: RegExp) => order.findIndex((name) => pattern.test(name))
		const caption = at(/^#CasesCaption$/)
		const allCases = at(/^(All cases|Alle zaken)$/)
		const board = at(/^(Work board|Werkbord)$/)
		const tasks = at(TASKS)
		const objects = at(/^(Objects|Objecten)$/)
		const seen = order.join(' | ')

		for (const [label, index] of Object.entries({
			caption,
			allCases,
			board,
			tasks,
			objects,
		})) {
			expect(index, `${label} is in the menu: ${seen}`).toBeGreaterThan(-1)
		}
		expect(
			caption,
			`the Cases caption comes before Tasks: ${seen}`,
		).toBeLessThan(tasks)
		expect(allCases, `All cases comes before Tasks: ${seen}`).toBeLessThan(tasks)
		expect(board, `the work board comes before Tasks: ${seen}`).toBeLessThan(
			tasks,
		)
		expect(tasks, `Tasks comes before Objects: ${seen}`).toBeLessThan(objects)
		const firstCaption = order.findIndex((name) => name.startsWith('#'))
		expect(tasks, 'Tasks is not in the captionless first group').toBeGreaterThan(
			firstCaption,
		)
	})
})
