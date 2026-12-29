/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "Editing the raw terms": the Terms card on the Phases and tasks
 * tab carries an Edit button, and Edit opens the case type's Edit dialog over
 * the tab (an `edit-record` action, src/menu-layout.simple.json
 * `case-type-terms-written`). Before dossiq#9621 it switched the page to an
 * overflow Properties tab, which the board does not draw.
 *
 * 🔴 THE TAB IS CHECKED TO STAY, not only the dialog to open: the defect was a
 * tab switch, and a dialog opened on a Properties tab would pass a test that
 * looked at the dialog alone. The value typed is read back from the store and
 * from the card's own sentence, so a dialog that only looked right fails too.
 *
 * The tab lives in the simple profile, which is pinned for the run and put
 * back after. Labels are matched in English and Dutch; seeded names carry
 * RUN_PREFIX.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	showObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { openCaseTypeTab } from './helpers/nav.ts'

const TITLE = `${RUN_PREFIX} Omgevingsvergunning termijnen`
const PHASES = /^(Phases and tasks|Fasen en taken)/

let api: APIRequestContext
let token = ''
let profileBefore: 'full' | 'simple' = 'full'
let typeId = ''
let penaltyTypeId = ''
const PENALTY_TITLE = `${RUN_PREFIX} Omgevingsvergunning dwangsom`

/**
 * Open the case type's Phases and tasks tab, from the strip or its More menu.
 *
 * @param page The Playwright page.
 */
async function openPhasesTab(page: Page, title = TITLE): Promise<void> {
	await openCaseTypeTab(page, title, /^(Overview|Overzicht)/)
	// The strip settles after its tabs are measured, and a click on More
	// before that opens nothing: try again until the item shows.
	await expect(async () => {
		const inStrip = page.getByRole('tablist').getByRole('tab', { name: PHASES })
		if (
			await inStrip
				.first()
				.isVisible()
				.catch(() => false)
		) {
			await inStrip.first().click()
			return
		}
		const item = page.getByRole('menuitem', { name: PHASES })
		if (!(await item.isVisible().catch(() => false))) {
			await page.keyboard.press('Escape')
			await page
				.getByRole('tablist')
				.getByRole('tab', { name: /^(More|Meer)$/ })
				.click()
		}
		await item.click({ timeout: 5_000 })
	}).toPass({ timeout: 60_000 })
}

/**
 * The Terms card.
 *
 * @param page The Playwright page.
 * @return The card.
 */
function termsCard(page: Page): Locator {
	return page.locator('.cn-widget-wrapper').filter({
		has: page.getByRole('heading', { name: /^(Terms|Termijnen)$/ }),
	})
}

/**
 * Whatever the page shows as its active tab: the selected tab of the strip,
 * or, when that tab sits in the More menu, the More tab's own label.
 *
 * @param page The Playwright page.
 * @return The selected tab's text.
 */
async function selectedTab(page: Page): Promise<string> {
	return (
		await page
			.getByRole('tablist')
			.getByRole('tab', { selected: true })
			.first()
			.innerText()
	).trim()
}

test.describe('The Terms card on Phases and tasks edits the terms in place', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		profileBefore = await pinMenuStructure(api, token, 'simple')

		typeId = objectId(
			await createObject(api, token, 'caseType', {
				title: TITLE,
				identifier: `${RUN_PREFIX.toLowerCase()}-terms-card-edit`,
				description: 'Throwaway caseType for case-type-terms-card-edit.',
				isDraft: false,
				processingDeadline: 'P56D',
			}),
		)
		penaltyTypeId = objectId(
			await createObject(api, token, 'caseType', {
				title: PENALTY_TITLE,
				identifier: `${RUN_PREFIX.toLowerCase()}-terms-card-penalty`,
				description:
					'Throwaway caseType with a penalty on a late decision, for case-type-terms-card-edit.',
				isDraft: false,
				processingDeadline: 'P56D',
				penaltyOnLateDecision: true,
			}),
		)
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::editing-the-raw-terms
	test('Edit on the Terms card opens the terms for editing over Phases and tasks, and no Properties tab opens', async ({
		page,
	}) => {
		await openPhasesTab(page)
		const card = termsCard(page)
		await expect(card).toBeVisible({ timeout: 30_000 })
		const tabBefore = await selectedTab(page)
		const urlBefore = page.url()

		await card.getByRole('button', { name: /^\s*(Edit|Bewerken)\s*$/ }).click()

		// The terms open for editing: the dialog asks the processing deadline
		// and the switches the card's sentences read.
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.locator('[data-cn-field="processingDeadline"]') })
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		for (const key of [
			'serviceTarget',
			'suspensionAllowed',
			'extensionAllowed',
			'penaltyOnLateDecision',
		]) {
			await expect(
				dialog.locator(`[data-cn-field="${key}"]`),
				`the terms dialog asks ${key}`,
			).toHaveCount(1)
		}
		await expect(card).toContainText(/(?<!\d)8\s+(weeks|weken)/)
		const deadline = dialog.locator('[data-cn-field="processingDeadline"]')
		await expect(deadline.locator('input[type="number"]')).toHaveValue('56')

		// No Properties tab opened behind it: the page stays on Phases and tasks.
		await expect(
			page.getByRole('tab', {
				name: /^(Properties|Eigenschappen)$/,
				selected: true,
			}),
		).toHaveCount(0)
		expect(await selectedTab(page)).toBe(tabBefore)
		expect(page.url().split('#')[0]).toBe(urlBefore.split('#')[0])

		// And what is typed there is what the type stores and the card says.
		await deadline.locator('input[type="number"]').fill('42')
		await dialog.getByRole('button', { name: /^\s*(Save|Opslaan)\s*$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		await expect
			.poll(
				async () =>
					(await showObject(api, 'caseType', typeId)).processingDeadline,
				{ timeout: 30_000 },
			)
			.toBe('P42D')
		await expect(
			page.getByRole('tab', {
				name: /^(Properties|Eigenschappen)$/,
				selected: true,
			}),
		).toHaveCount(0)
		// The card writes the term as a sentence: 56 days read as 8 weeks,
		// 42 days as 6 weeks.
		await page.reload()
		await openPhasesTab(page)
		await expect(termsCard(page)).toContainText(/(?<!\d)6\s+(weeks|weken)/, {
			timeout: 30_000,
		})
	})
	// @e2e case-types::terms-card-says-a-late-decision-costs-a-penalty
	// @e2e case-types::termijnen-card-in-board-order
	test('a case type whose late decision costs a penalty says so on its Terms card', async ({
		page,
	}) => {
		expect(
			(await showObject(api, 'caseType', penaltyTypeId)).penaltyOnLateDecision,
		).toBe(true)
		await openPhasesTab(page, PENALTY_TITLE)
		const card = termsCard(page)
		await expect(card).toBeVisible({ timeout: 30_000 })
		// The row names the penalty and answers it as the sentence the terms
		// endpoint writes, naming the notice of default it waits on.
		await expect(card).toContainText(
			/(Dwangsom bij niet tijdig beslissen|Penalty for a late decision)\s*:?\s*(Ja, na een ingebrekestelling|Yes, after a notice of default)/,
			{ timeout: 30_000 },
		)

		// And the card's rows are the decision term, the penalty and suspending.
		for (const label of [
			/(Beslistermijn|Decision term)/,
			/(Dwangsom bij niet tijdig beslissen|Penalty for a late decision)/,
			/(Opschorten|Suspension)/,
		]) {
			await expect(card).toContainText(label)
		}
		// ... in the board's order: term, penalty, suspending.
		const text = await card.innerText()
		const at = [
			/(Beslistermijn|Decision term)/,
			/(Dwangsom bij niet tijdig beslissen|Penalty for a late decision)/,
			/(Opschorten|Suspension)/,
		].map((label) => text.search(label))
		expect(
			at,
			`board order Beslistermijn, Dwangsom, Opschorten in: ${text}`,
		).toEqual([...at].sort((a, b) => a - b))

		// The case type without the flag does not read Yes.
		await openPhasesTab(page)
		const plain = termsCard(page)
		await expect(plain).toBeVisible({ timeout: 30_000 })
		await expect(plain).not.toContainText(
			/(Ja, na een ingebrekestelling|Yes, after a notice of default)/,
		)
	})
})
