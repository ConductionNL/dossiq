/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "The Rules tab reads side by side": opening the Rules tab of a
 * case type starts every read it needs (the rule vocabulary, the case schema,
 * the rule inventory, the case type and its blueprint) before any of them
 * answers, and its rows
 * show only once the slowest has answered.
 *
 * 🔴 Every one of those reads is held at the network until all of them have
 * been sent. A tab that waited for one answer before asking the next sends
 * one read and stalls, and the test fails on the count of reads under way;
 * a tab that drew its rows before the last read answered fails on the
 * spinner check while they are held.
 *
 * Seeded names carry RUN_PREFIX and are removed afterwards.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const ADMIN = process.env.ADMIN_USER ?? 'admin'

/**
 * The reads the tab must have under way at once, by what they read. The
 * document type, message template and role lists go through the object
 * store, which can answer them from what it already holds without a request,
 * so they are not counted here.
 */
const READS: Record<string, RegExp> = {
	vocabulary: /\/apps\/openregister\/api\/(v1\/)?rules\/vocabulary(\?|$)/,
	schema: /\/apps\/openregister\/api\/(v1\/)?schemas\/[^/?]+(\?|$)/,
	inventory: /\/apps\/openregister\/api\/(v1\/)?schemas\/[^/?]+\/rules(\?|$)/,
	caseType:
		/\/apps\/openregister\/api\/(v1\/)?objects\/[^/?]+\/[^/?]+\/[0-9a-f-]{36}(\?|$)/,
	blueprint: /\/apps\/dossiq\/api\/case-types\/[^/?]+\/blueprint(\?|$)/,
}

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseTypeId = ''

/**
 * Which read a url is, or '' when it is none of them.
 *
 * @param url The request url.
 * @return The read's name.
 */
function readOf(url: string): string {
	return Object.keys(READS).find((name) => READS[name].test(url)) ?? ''
}

test.describe('The Rules tab reads side by side', () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: ADMIN,
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		structureBefore = await pinMenuStructure(api, token, 'simple')
		caseTypeId = (await seedStateMachine(api, token)).caseTypeId
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::rules-tab-reads-side-by-side
	test('every read of the Rules tab is under way before any answers, and the rows wait for the slowest', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const more = page.getByRole('tab', { name: /^(More|Meer)$/ })
		await expect(more).toBeVisible({ timeout: 60_000 })

		// From here on each read is held until every one of them has been sent
		// (or 15 seconds have passed), and three seconds more, so the tab can be
		// read while nothing has answered.
		const sent = new Set<string>()
		let arrive: () => void = () => {}
		const allSent = new Promise<void>((resolve) => {
			arrive = resolve
		})
		const timer = setTimeout(() => arrive(), 15_000)
		const gate = allSent.then(
			() => new Promise<void>((resolve) => setTimeout(resolve, 3_000)),
		)
		let released = false
		void gate.then(() => {
			released = true
		})
		await page.route(/\/apps\/(openregister|dossiq)\/api\//, async (route) => {
			const name = readOf(route.request().url())
			if (name === '' || released) {
				await route.continue()
				return
			}
			sent.add(name)
			if (sent.size === Object.keys(READS).length) {
				arrive()
			}
			await gate
			await route.continue().catch(() => {})
		})

		await more.click()
		await page.getByRole('menuitem', { name: /^(Rules|Regels)\b/ }).click()
		const panel = page.getByRole('tabpanel', { name: /^(Rules|Regels)/ })

		// While the reads are held the tab shows its spinner, not its rows.
		await expect(
			panel
				.locator('.loading-icon, .material-design-icon.loading-icon')
				.first(),
		).toBeVisible({ timeout: 10_000 })
		await expect(panel.getByTestId('rules-row')).toHaveCount(0)

		await allSent
		clearTimeout(timer)
		expect(released, 'nothing has answered yet').toBe(false)
		expect([...sent].sort(), 'reads under way before the first answer').toEqual(
			Object.keys(READS).sort(),
		)

		// Once the slowest has answered the rows show.
		await expect(panel.getByTestId('rules-row').first()).toBeVisible({
			timeout: 60_000,
		})
		await page.unrouteAll({ behavior: 'ignoreErrors' })
	})
})
