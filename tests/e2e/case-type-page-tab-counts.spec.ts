/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "The case type page tabs carry their counts", scenario "A permit
 * case type with six tasks, three rules and two languages": the tab strip
 * reads "Fasen en taken 6", "Regels 3" and "Vertalingen 2".
 *
 * 🔴 The counts are read on the live page from a case type seeded with six
 * workflow steps over its statuses (one more switched off, which the case
 * type does not run) and three rules, in the dossiq register kept in Dutch
 * and English: a tab that counted the switched-off step, dropped a count or
 * counted something else fails.
 *
 * The admin reads the page in Dutch for this file only (provisioning API,
 * put back after). Seeded names carry RUN_PREFIX.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	patchObject,
	RUN_PREFIX,
	seedStateMachine,
	updateObject,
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
let registerLanguages: string[] = []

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

/**
 * Every tab of the case type page, the ones under Meer included, by its text.
 *
 * @param page The page.
 * @return The tab and menu item labels.
 */
async function tabLabels(page: Page): Promise<string[]> {
	const strip = page.getByRole('tablist', { name: /Onderdelen van het zaaktype/ })
	await expect(strip).toBeVisible({ timeout: 60_000 })
	const visible = await strip.getByRole('tab').allInnerTexts()
	await strip.getByRole('tab', { name: /^Meer$/ }).click()
	const more = await page.getByRole('menuitem').allInnerTexts()
	await page.keyboard.press('Escape')
	return [...visible, ...more].map((label) => label.replace(/\s+/g, ' ').trim())
}

test.describe('The case type page tabs carry their counts', () => {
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

		const register = await api.get('/apps/openregister/api/registers/dossiq', {
			headers: { Accept: 'application/json' },
		})
		registerLanguages = (await register.json())?.languages ?? []

		const m = await seedStateMachine(api, token)
		caseTypeId = m.caseTypeId
		const step = (n: number, status: string, enabled = true) => ({
			id: `step-${n}`,
			title: `${RUN_PREFIX} Taak ${n}`,
			status,
			order: n,
			...(enabled ? {} : { task: { enabled: false } }),
		})
		await patchObject(api, token, 'workflowTemplate', m.workflowTemplateId, {
			steps: JSON.stringify([
				step(1, m.statusReceived),
				step(2, m.statusReceived),
				step(3, m.statusInProgress),
				step(4, m.statusInProgress),
				step(5, m.statusInProgress),
				step(6, m.statusDone),
				// Switched off: the case type does not run it, so it is not counted.
				step(7, m.statusDone, false),
			]),
		})
		const rule = (id: string) => ({
			id,
			enabled: true,
			when: { event: 'saved' },
			conditions: [{ kind: 'fieldPresent', field: 'description' }],
			actions: [{ action: 'addTask', title: `${RUN_PREFIX} ${id}` }],
		})
		await updateObject(api, token, 'caseType', caseTypeId, {
			title: `${RUN_PREFIX} Omgevingsvergunning`,
			rules: [rule('een'), rule('twee'), { ...rule('drie'), enabled: false }],
		})
	})

	test.afterAll(async () => {
		await setLanguage(languageBefore)
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::a-permit-case-type-with-six-tasks-three-rules-and-two-languages
	test('the tabs read Fasen en taken 6, Regels 3 and Vertalingen 2', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		expect(
			registerLanguages,
			'the dossiq register is kept in Dutch and English',
		).toEqual(['nl', 'en'])
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		await expect
			.poll(() => tabLabels(page), { timeout: 60_000 })
			.toEqual(
				expect.arrayContaining([
					'Fasen en taken 6',
					'Regels 3',
					'Vertalingen 2',
				]),
			)
	})
})
