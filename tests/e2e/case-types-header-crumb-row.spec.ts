/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types-header-crumb-row "The case types list keeps its count in the
 * breadcrumb row", scenario "Case types header": on the simple profile's Case
 * types list "Instellingen / Zaaktypen · N zaaktypen · S meegeleverd, E eigen"
 * stands straight under the title, with no count subtitle between them.
 *
 * 🔴 Read on the live page: a header that moved the count into a subtitle
 * line, dropped the shipped/own split, or counted shipped and own so they do
 * not add up to the total fails. Two own case types are seeded so the own
 * count is never zero.
 *
 * The admin reads the page in Dutch for this file only (provisioning API,
 * put back after). Seeded names carry RUN_PREFIX.
 *
 * @spec openspec/specs/case-types-header-crumb-row/spec.md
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

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const ADMIN = process.env.ADMIN_USER ?? 'admin'

let api: APIRequestContext
let token = ''
let languageBefore = ''
let structureBefore: 'full' | 'simple' = 'simple'

/**
 * Set the admin's language through the provisioning API.
 *
 * @param language The language code, '' for the instance default.
 */
async function setLanguage(language: string): Promise<void> {
	const res = await api.put(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
		headers: { ...OCS, requesttoken: token },
		form: { key: 'language', value: language },
	})
	expect(res.ok(), `set language ${language} -> ${res.status()}`).toBeTruthy()
}

test.describe('The case types list keeps its count in the breadcrumb row', () => {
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
		const me = await api.get(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
			headers: OCS,
		})
		languageBefore = (await me.json())?.ocs?.data?.language ?? ''
		await setLanguage('nl')
		structureBefore = await pinMenuStructure(api, token, 'simple')
		await seedStateMachine(api, token)
		await seedStateMachine(api, token)
	})

	test.afterAll(async () => {
		await setLanguage(languageBefore)
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types-header-crumb-row::case-types-header
	test('Instellingen / Zaaktypen · N zaaktypen · S meegeleverd, E eigen stands straight under the title', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await page.goto('/apps/dossiq/settings/case-types', PAGE_LOAD)
		await dismissSupportDialog(page)

		const title = page.getByRole('heading', { level: 1, name: /^Zaaktypen$/ })
		await expect(title).toBeVisible({ timeout: 60_000 })
		const meta = page.getByText(/^\d+ zaaktypen · \d+ meegeleverd, \d+ eigen$/)
		await expect(meta).toBeVisible({ timeout: 60_000 })

		// The total arrives with the list; the split counts come on their own.
		// Read once both have landed.
		const parse = async () =>
			(
				(await meta.innerText()).match(
					/^(\d+) zaaktypen · (\d+) meegeleverd, (\d+) eigen$/,
				) ?? []
			)
				.slice(1)
				.map(Number)
		await expect
			.poll(async () => (await parse())[0] ?? 0, { timeout: 60_000 })
			.toBeGreaterThan(0)
		const [total, shipped, own] = await parse()
		expect(own, 'the two seeded case types are own').toBeGreaterThanOrEqual(2)
		expect(shipped + own, 'shipped and own add up to the total').toBe(total)

		// One row: the crumbs and the count share a line straight under the
		// title, nothing (no count subtitle) between them.
		const crumb = page
			.getByRole('button', { name: /^Instellingen$/ })
			.filter({ visible: true })
			.first()
		await expect(crumb).toBeVisible()
		const [titleBox, crumbBox, metaBox] = await Promise.all([
			title.boundingBox(),
			crumb.boundingBox(),
			meta.boundingBox(),
		])
		expect(
			titleBox && crumbBox && metaBox,
			'title, crumb and count are drawn',
		).toBeTruthy()
		const midline = (b: { y: number; height: number }) => b.y + b.height / 2
		expect(
			Math.abs(midline(crumbBox!) - midline(metaBox!)),
			'crumbs and count on one line',
		).toBeLessThanOrEqual(4)
		expect(metaBox!.x, 'the count follows the crumbs').toBeGreaterThan(
			crumbBox!.x,
		)
		expect(
			Math.abs(crumbBox!.x - titleBox!.x),
			'the row starts under the title',
		).toBeLessThanOrEqual(2)
		const gap = crumbBox!.y - (titleBox!.y + titleBox!.height)
		expect(gap, 'straight under the title').toBeGreaterThanOrEqual(0)
		expect(gap, 'no subtitle line between title and crumbs').toBeLessThanOrEqual(
			16,
		)
		await expect(page.getByText(/^\d+ zaaktypen$/)).toHaveCount(0)
	})
})
