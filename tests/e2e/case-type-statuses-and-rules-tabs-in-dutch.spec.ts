/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Statussen and Regels tabs of a case type, read in Dutch as the boards
 * DqCaseTypeStatuses and DqCaseTypeRules draw them (case-types, "The Statuses
 * table writes the list colour as a word", "Status and result names are strong
 * text, a status with its colour dot", "The Rules tab lists rules as rows",
 * "Every Rules tab row reads in Dutch").
 *
 * - Statussen: the card's line under its title, "Status toevoegen", the colour
 *   column as plain words (Blauw, Oranje, Paars, Groenblauw, Groen, Rood), a
 *   blue dot before "Ontvangen", a result kept ten years as "10 jaar" with its
 *   archival action "Vernietigen", and the blueprint card's counts
 *   ("6, waarvan 2 eindstatussen", "3").
 * - Regels: "Regels op de zaak" with the line under it and "Regel toevoegen"
 *   with its plus, and the calculated row "Dagen te laat" with "Berekend uit
 *   de zaak, bij elk opslaan." under it, never "Days overdue".
 *
 * The admin reads the page in Dutch for this file only: the language is set
 * through the provisioning API in beforeAll and given back in afterAll. The
 * case type, its six statuses and three results carry the run prefix and are
 * removed afterwards.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	RUN_PREFIX,
	seedStateMachine,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const ADMIN = process.env.ADMIN_USER ?? 'admin'

let api: APIRequestContext
let token = ''
let languageBefore = ''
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

/**
 * Open the case type's page.
 *
 * @param page The page under test.
 */
async function openCaseType(page: Page): Promise<void> {
	await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
}

test.describe('Statussen and Regels read as the boards draw them, in Dutch', () => {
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

		// Three statuses from the fixture, three more so the colour column
		// carries all six words the board lists; two of the six are final.
		const m = await seedStateMachine(api, token)
		caseTypeId = m.caseTypeId
		await updateObject(api, token, 'statusType', m.statusReceived, {
			colour: 'blue',
		})
		await updateObject(api, token, 'statusType', m.statusInProgress, {
			colour: 'orange',
		})
		await updateObject(api, token, 'statusType', m.statusDone, {
			colour: 'green',
			order: 5,
		})
		await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Advies gevraagd`,
			caseType: caseTypeId,
			order: 3,
			isFinal: false,
			colour: 'purple',
		})
		await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Besluitvorming`,
			caseType: caseTypeId,
			order: 4,
			isFinal: false,
			colour: 'teal',
		})
		await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Ingetrokken`,
			caseType: caseTypeId,
			order: 6,
			isFinal: true,
			colour: 'red',
		})
		for (const [name, period, action] of [
			['Verleend', 'P10Y', 'vernietigen'],
			['Geweigerd', 'P5Y', 'vernietigen'],
			['Buiten behandeling', 'P1Y', 'bewaren'],
		]) {
			await createObject(api, token, 'resultType', {
				name: `${RUN_PREFIX} ${name}`,
				caseType: caseTypeId,
				archivalPeriod: period,
				archivalAction: action,
			})
		}
	})

	test.afterAll(async () => {
		await setLanguage(languageBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::statuses-tab-line-under-the-title-and-result-retention
	// @e2e case-types::statuses-tab-blueprint-card-counts
	// @e2e case-types::statuses-colour-as-a-word
	// @e2e case-types::status-names-strong-with-a-colour-dot
	test('Statussen: the line under the title, Status toevoegen, colours as words, a blue dot, 10 jaar and Vernietigen', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await openCaseType(page)
		await page
			.getByRole('tab', { name: /^Statussen/ })
			.first()
			.click()

		const panel = page.getByRole('tabpanel', { name: /^Statussen/ })
		await expect(
			panel.getByRole('heading', { name: 'Statussen', exact: true, level: 2 }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			panel.getByText(
				'Volgorde, kleur en wat de aanvrager ziet. Sleep om de volgorde te wijzigen.',
				{ exact: true },
			),
		).toBeVisible()
		await expect(
			panel.getByRole('button', { name: 'Status toevoegen' }),
		).toBeVisible()
		const statuses = panel.getByRole('region', {
			name: 'Statussen',
			exact: true,
		})

		// The colour column, top to bottom, as plain Dutch words.
		const rows = statuses.locator('tbody tr')
		await expect(rows).toHaveCount(6, { timeout: 30_000 })
		const colours: string[] = []
		for (let i = 0; i < 6; i++) {
			colours.push((await rows.nth(i).locator('td').nth(1).innerText()).trim())
		}
		expect(colours).toEqual([
			'Blauw',
			'Oranje',
			'Paars',
			'Groenblauw',
			'Groen',
			'Rood',
		])
		await expect(statuses.locator('tbody')).not.toContainText(
			/\b(blue|orange|purple|teal|green|red)\b/,
		)

		// "Ontvangen" opens its row with a dot in the status colour.
		const received = rows.filter({ hasText: `${RUN_PREFIX} Ontvangen` })
		const dot = received.locator('.cn-cell-renderer__swatch-dot')
		await expect(dot).toBeVisible()
		const blue = await page.evaluate(() => {
			const probe = document.createElement('span')
			probe.style.backgroundColor = 'var(--nl-color-blue, #0b71ab)'
			document.body.appendChild(probe)
			const value = getComputedStyle(probe).backgroundColor
			probe.remove()
			return value
		})
		await expect(dot).toHaveCSS('background-color', blue)

		// The results: the archival action in sentence case, ten years as "10 jaar".
		await expect(
			panel.getByText(
				'Hoe een zaak eindigt, en wat er daarna met het dossier gebeurt',
				{ exact: true },
			),
		).toBeVisible()
		const results = panel.getByRole('region', {
			name: 'Resultaten',
			exact: true,
		})
		const granted = results
			.locator('tbody tr')
			.filter({ hasText: `${RUN_PREFIX} Verleend` })
		await expect(granted).toBeVisible({ timeout: 30_000 })
		await expect(granted.locator('td').nth(1)).toHaveText('Vernietigen')
		await expect(granted.locator('td').nth(2)).toHaveText('10 jaar')

		// The blueprint card counts six statuses, two of them final, and three results.
		const summary = page
			.getByTestId('case-type-blueprint-summary')
			.filter({ visible: true })
		await expect(summary).toContainText('6, waarvan 2 eindstatussen', {
			timeout: 30_000,
		})
		await expect(
			summary
				.locator('div')
				.filter({ hasText: /^Resultaten/ })
				.locator('dd'),
		).toHaveText('3')
	})

	// @e2e case-types::rules-tab-heading-and-regel-toevoegen
	// @e2e case-types::rules-tab-rows-in-dutch
	test('Regels: Regels op de zaak with Regel toevoegen, and Dagen te laat with its Dutch line', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await openCaseType(page)
		const more = page.getByRole('tab', { name: /^Meer$/ })
		await expect(more).toBeVisible({ timeout: 30_000 })
		await more.click()
		await page.getByRole('menuitem', { name: /^Regels\b/ }).click()

		const panel = page.getByRole('tabpanel', { name: /^Regels/ })
		await expect(
			panel.getByRole('heading', {
				name: 'Regels op de zaak',
				exact: true,
				level: 2,
			}),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			panel.getByText(
				'Alles wat het platform controleert bij het opslaan van een zaak, in de volgorde waarin het dat doet.',
				{ exact: true },
			),
		).toBeVisible()
		const add = panel
			.getByRole('region', { name: 'Regels op de zaak' })
			.getByTestId('rules-add')
		await expect(add).toHaveText('Regel toevoegen')
		await expect(add.locator('svg')).toHaveCount(1)

		const overdue = panel
			.getByTestId('rules-row')
			.filter({ hasText: 'Dagen te laat' })
		await expect(overdue).toHaveCount(1, { timeout: 60_000 })
		await expect(overdue).toContainText('Berekend uit de zaak, bij elk opslaan.')
		await expect(overdue.getByTestId('rules-pill')).toHaveText('Berekend')
		await expect(page.getByText('Days overdue')).toHaveCount(0)
	})
})
