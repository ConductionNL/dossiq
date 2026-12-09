/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A user who is not an administrator gets `setup_status` preloaded as
 * `{forbidden: true}` and the shell never asks the admin-only setup status
 * route; an administrator's page carries no preload and the shell reads the
 * live status.
 *
 * Both halves are read in a real browser: the initial state is the hidden
 * input Nextcloud renders for `IInitialState`, and the requests are the ones
 * the page actually made while it settled. The administrator half is the
 * control: without it "no request was seen" also passes on a shell that never
 * reads the status at all.
 *
 * The ordinary account is the seeded `e2euser` (tests/e2e/ci-seed.sh).
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser, login, provisioningContext } from './helpers/auth.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

const USER = process.env.E2E_USER_NAME ?? 'e2euser'
const USER_PASS = process.env.E2E_USER_PASS ?? 'e2e-user-pass'

const STATUS_ROUTE = /\/apps\/dossiq\/api\/setup\/status/

/**
 * Open the dossiq Tasks page and collect every request to the setup status
 * route made while it settles.
 *
 * @param page The signed-in page.
 * @return The URLs of the setup status requests.
 */
async function openAndWatch(page: Page): Promise<string[]> {
	const asked: string[] = []
	page.on('request', (request) => {
		if (STATUS_ROUTE.test(request.url())) {
			asked.push(request.url())
		}
	})
	await page.goto('/index.php/apps/dossiq/tasks', PAGE_LOAD)
	await expect(page.getByTestId('cn-page-title')).toHaveText(/^(Tasks|Taken)$/, PAGE_LOAD)
	await page.waitForLoadState('networkidle', { timeout: 30_000 }).catch(() => undefined)
	return asked
}

/**
 * The decoded `setup_status` initial state, or null when the page carries none.
 *
 * @param page The page.
 * @return The parsed value or null.
 */
async function preloadedStatus(page: Page): Promise<unknown> {
	return page.evaluate(() => {
		const input = document.getElementById('initial-state-dossiq-setup_status') as HTMLInputElement | null
		return input ? JSON.parse(atob(input.value)) : null
	})
}

test.describe('The setup status is preloaded for users and read live by administrators', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const admin = await provisioningContext(playwright, String(baseURL))
		await ensureUser(admin, '', USER, USER_PASS)
		await admin.dispose()
	})

	// @e2e first-time-setup::a-user-opens-dossiq
	test('a user who is not an administrator gets {forbidden: true} and no status request', async ({
		browser,
		baseURL,
	}) => {
		const context = await browser.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		await login(page, USER, USER_PASS)

		const asked = await openAndWatch(page)
		expect(await preloadedStatus(page), 'the page preloads the status as forbidden').toEqual({ forbidden: true })
		expect(asked, 'the shell does not ask the admin-only route').toEqual([])
		await context.close()
	})

	// @e2e first-time-setup::an-administrator-opens-dossiq
	test('an administrator gets no preload and the shell reads the live status', async ({ page }) => {
		const answered = page.waitForResponse((response) => STATUS_ROUTE.test(response.url()), PAGE_LOAD)
		const asked = await openAndWatch(page)
		expect(await preloadedStatus(page), 'no setup_status initial state').toBeNull()
		const response = await answered
		expect(response.status(), 'the live status answers the administrator').toBe(200)
		expect(asked.length, 'the shell read the live status').toBeGreaterThan(0)
	})
})
