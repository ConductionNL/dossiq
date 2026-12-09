/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The task list sits under My work in the full menu structure, not beside it,
 * and /tasks still opens the Tasks index by address.
 *
 * The structure is pinned to `full` (src/menu-layout.json relocates Tasks into
 * the My work group) and put back afterwards. The menu is asserted PRESENT
 * before any absence is read: an empty navigation holds "no top-level Tasks"
 * too.
 *
 * @spec openspec/specs/task-management/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken } from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

const TASKS = /^(Tasks|Taken)$/i
const MY_WORK = /^(My work|Mijn werk)$/i

let before: 'full' | 'simple' = 'full'

/**
 * The app navigation of the page.
 *
 * @param page The page.
 * @return The navigation root.
 */
function nav(page: Page): Locator {
	return page.locator('#app-navigation-vue, .app-navigation').first()
}

/**
 * The names of the top-level entries of the main menu, in order.
 *
 * @param page The page.
 * @return One name per top-level entry.
 */
async function topLevelNames(page: Page): Promise<string[]> {
	return nav(page).locator('.app-navigation__list').first().evaluate((list) => {
		const out: string[] = []
		for (const item of Array.from(list.children)) {
			const name = item.querySelector(':scope > .app-navigation-entry .app-navigation-entry__name, :scope .app-navigation-entry__name')
			if (name) {
				out.push((name.textContent ?? '').trim())
			}
		}
		return out
	})
}

test.describe('Tasks are reached through My work', () => {
	test.setTimeout(180_000)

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

	// @e2e task-management::tasks-does-not-appear-as-a-top-level-menu-item
	test('the main menu has My work and no Tasks entry of its own', async ({ page }) => {
		await page.goto('/index.php/apps/dossiq/', PAGE_LOAD)
		await expect(nav(page)).toBeVisible(PAGE_LOAD)
		await expect(nav(page).getByText(MY_WORK).first()).toBeVisible({ timeout: 30_000 })

		const names = await topLevelNames(page)
		expect(names.some((name) => MY_WORK.test(name)), `My work is a top-level entry: ${names.join(', ')}`).toBe(true)
		expect(names.filter((name) => TASKS.test(name)), 'Tasks is not a top-level entry').toEqual([])
	})

	// @e2e task-management::task-list-is-reachable-from-mijn-werk
	test('My work holds a Tasks entry that opens the task list', async ({ page }) => {
		await page.goto('/index.php/apps/dossiq/', PAGE_LOAD)
		const group = nav(page).locator('li').filter({ has: page.locator('.app-navigation-entry__name', { hasText: MY_WORK }) }).first()
		await expect(group).toBeVisible(PAGE_LOAD)

		// The group opens collapsed; its toggle is the entry's own button.
		const link = group.getByRole('link', { name: TASKS })
		if (!(await link.isVisible())) {
			await group.locator('button.button-vue').first().click()
		}
		await expect(link, 'Tasks sits inside My work').toBeVisible({ timeout: 10_000 })
		await expect(link).toBeInViewport()

		await link.click()
		await expect(page).toHaveURL(/\/apps\/dossiq\/tasks(\?|$)/, { timeout: 30_000 })
		await expect(page.getByTestId('cn-page-title')).toHaveText(TASKS, { timeout: 30_000 })
	})

	// @e2e task-management::existing-tasks-deep-links-continue-to-resolve
	test('/tasks opened by address is the Tasks index, not a redirect or a 404', async ({ page }) => {
		const response = await page.goto('/index.php/apps/dossiq/tasks', PAGE_LOAD)
		expect(response?.status(), 'the address answers 200').toBe(200)
		// The page title is drawn visually hidden (board DqTasks); its text names the page.
		await expect(page.getByTestId('cn-page-title')).toHaveText(TASKS, { timeout: 30_000 })
		await expect(page.getByTestId('cn-page-title')).toHaveCount(1)
		await expect(page.getByRole('table').or(page.getByText(/No tasks|Geen taken/i)).first()).toBeVisible({ timeout: 30_000 })
		expect(new URL(page.url()).pathname, 'no redirect away from /tasks').toBe('/index.php/apps/dossiq/tasks')
		await expect(page.getByText(/Page not found|Pagina niet gevonden/i)).toHaveCount(0)
	})
})
