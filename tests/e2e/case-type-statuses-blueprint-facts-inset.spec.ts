/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "The blueprint facts are a two-column list on the card's
 * inset", scenario "Statuses blueprint facts at the card inset": on the
 * Statussen tab "Statussen", "Resultaten" and "Kenmerken" start at the card's
 * inset, as a label column as wide as the longest label, left aligned, with
 * their values beside them, 8px 16px apart.
 *
 * 🔴 Measured on the live page: a list that got an inset of its own, stacked
 * the values under the labels, sized each label column to its own label or
 * lost the 16px gap fails the geometry.
 *
 * The admin reads the page in Dutch for this file only (provisioning API,
 * put back after). Seeded names carry RUN_PREFIX.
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

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const ADMIN = process.env.ADMIN_USER ?? 'admin'

let api: APIRequestContext
let token = ''
let languageBefore = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseTypeId = ''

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

test.describe("The blueprint facts are a two-column list on the card's inset", () => {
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
		caseTypeId = (await seedStateMachine(api, token)).caseTypeId
	})

	test.afterAll(async () => {
		await setLanguage(languageBefore)
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::statuses-blueprint-facts-at-the-card-inset
	test('Statussen, Resultaten and Kenmerken start at the card inset with their values beside them', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await page.getByRole('tab', { name: /^Statussen/ }).click()

		const summary = page
			.getByTestId('case-type-blueprint-summary')
			.filter({ visible: true })
		await expect(summary).toBeVisible({ timeout: 60_000 })
		await expect(summary.locator('dt')).toHaveText([
			'Statussen',
			'Resultaten',
			'Kenmerken',
		])
		await expect(summary.locator('dd').first()).not.toBeEmpty()

		const geometry = await summary.evaluate((dl) => {
			const box = (el: Element) => el.getBoundingClientRect()
			const blueprint = dl.closest(
				'[data-testid="case-type-blueprint"]',
			) as Element
			const content = (blueprint.closest('.cn-widget-wrapper__content')
				?? blueprint.parentElement) as Element
			const inset =
				box(content).left + parseFloat(getComputedStyle(content).paddingLeft)
			const facts = Array.from(dl.querySelectorAll('dt')).map((dt) => {
				const dd = dt.nextElementSibling as Element
				return {
					dt: box(dt),
					dd: box(dd),
					dtWidth: Math.round(box(dt).width),
				}
			})
			return {
				dlLeft: box(dl).left,
				inset,
				dlPadding: getComputedStyle(dl).paddingLeft,
				facts: facts.map((f) => ({
					dtLeft: f.dt.left,
					dtRight: f.dt.right,
					dtTop: f.dt.top,
					ddLeft: f.dd.left,
					ddTop: f.dd.top,
					ddBottom: f.dd.bottom,
					dtWidth: f.dtWidth,
				})),
				longest: Math.max(
					...Array.from(dl.querySelectorAll('dt')).map((dt) => {
						const range = document.createRange()
						range.selectNodeContents(dt)
						return range.getBoundingClientRect().width
					}),
				),
			}
		})

		// No inset of its own: the list starts where the card's content starts.
		expect(geometry.dlPadding).toBe('0px')
		expect(
			Math.abs(geometry.dlLeft - geometry.inset),
			'list left = card inset',
		).toBeLessThanOrEqual(1)
		expect(
			Math.abs(geometry.facts[0].dtLeft - geometry.inset),
			"labels start at the card's inset",
		).toBeLessThanOrEqual(1)
		for (const fact of geometry.facts) {
			// Left aligned in one column, as wide as the longest label.
			expect(
				Math.abs(fact.dtLeft - geometry.facts[0].dtLeft),
			).toBeLessThanOrEqual(1)
			expect(
				Math.abs(fact.ddLeft - geometry.facts[0].ddLeft),
				'values share one column',
			).toBeLessThanOrEqual(1)
			// Beside, not under: the value starts on the label's line, 16px after the label column.
			expect(
				Math.abs(fact.ddTop - fact.dtTop),
				'value beside its label',
			).toBeLessThanOrEqual(2)
			expect(
				Math.round(
					fact.ddLeft - (geometry.facts[0].dtLeft + geometry.longest),
				),
				'column gap',
			).toBe(16)
		}
		// 8px between the rows.
		for (let i = 1; i < geometry.facts.length; i++) {
			expect(
				Math.round(geometry.facts[i].dtTop - geometry.facts[i - 1].ddBottom),
				`row gap ${i}`,
			).toBe(8)
		}
	})
})
