/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types REQ-CTPT-01 and REQ-CTPT-02: the case type page's Phases and
 * tasks tab says how a case of the type is handled (the "How a case is
 * handled" card, from GET /api/case-types/{id}/handling) and who reaches its
 * cases in the portal (the "Reachable in the portal" card, from the type's
 * `portalIdentityKind`).
 *
 * The run seeds its own case type naming a handling group (a Nextcloud group
 * it creates) and no default handler, and leaves `portalIdentityKind` empty.
 * The tab lives in the simple profile (src/menu-layout.simple.json
 * CaseTypeDetail), which is pinned for the run and put back after.
 *
 * Controls are found by `data-testid`, by text this spec seeded (every name
 * carries RUN_PREFIX), or by an accessible name matched in English and Dutch.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureTeam,
	getRequestToken,
	objectId,
	removeTeams,
	RUN_PREFIX,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { openCaseTypeTab } from './helpers/nav.ts'

const TITLE = `${RUN_PREFIX} Omgevingsvergunning regulier`

let api: APIRequestContext
let token = ''
let profileBefore: 'full' | 'simple' = 'full'
let team = { id: '', name: '' }

/**
 * Open the case type's Phases and tasks tab, from the strip or its More menu.
 *
 * @param page The Playwright page.
 */
async function openPhasesTab(page: Page): Promise<void> {
	await openCaseTypeTab(page, TITLE, /^(Overview|Overzicht)/)
	const phases = /^(Phases and tasks|Fasen en taken)/
	// The strip settles after its tabs are measured, and a click on More
	// before that opens nothing: try again until the item shows.
	await expect(async () => {
		const inStrip = page.getByRole('tablist').getByRole('tab', { name: phases })
		if (
			await inStrip
				.first()
				.isVisible()
				.catch(() => false)
		) {
			await inStrip.first().click()
			return
		}
		const item = page.getByRole('menuitem', { name: phases })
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
 * The value of one row of a facts card, found by the card's title and the
 * row's label.
 *
 * @param page  The Playwright page.
 * @param card  The card's title.
 * @param label The row's label.
 * @return The row's value cell.
 */
function factValue(page: Page, card: RegExp, label: RegExp): Locator {
	const widget = page.locator('.cn-widget-wrapper').filter({
		has: page.getByRole('heading', { name: card }),
	})
	return widget
		.locator('.cn-facts-widget__row')
		.filter({ has: page.locator('.cn-facts-widget__label', { hasText: label }) })
		.locator('.cn-facts-widget__value')
}

test.describe('The Phases and tasks tab says how a case is handled and who reaches it', () => {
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

		team = await ensureTeam(api, token, 'Toezicht')
		await createObject(api, token, 'caseType', {
			title: TITLE,
			identifier: `${RUN_PREFIX.toLowerCase()}-handling-cards`,
			description:
				'Throwaway caseType for case-type-handling-and-portal-reach-cards.',
			isDraft: false,
			handling: { defaultGroup: team.id },
		}).then(objectId)
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token)
		await removeTeams(api)
		await api.dispose()
	})

	// @e2e case-types::a-case-type-with-a-handling-group-and-no-handler
	test('a type with a handling group and no handler: the group, and nobody it falls to', async ({
		page,
	}) => {
		await openPhasesTab(page)
		const card = /^(How a case is handled|Afhandeling)$/
		await expect(
			factValue(page, card, /^(Handling group|Behandelende groep)$/),
		).toHaveText(team.name, { timeout: 30_000 })
		await expect(factValue(page, card, /^(Falls to|Valt toe aan)$/)).toHaveText(
			/^(Nobody: the group picks it up from the queue|Niemand: de groep pakt op uit de wachtrij)$/,
		)
	})

	// @e2e case-types::a-type-without-reference-access
	test('a type without reference access says when a case number and e-mail address will do', async ({
		page,
	}) => {
		await openPhasesTab(page)
		const card = /^(Reachable in the portal|Bereikbaar in het portaal)$/
		const reference = factValue(
			page,
			card,
			/^(With a case number and an e-mail address|Met een zaaknummer en een e-mailadres)$/,
		)
		await expect(reference).toHaveCount(1, { timeout: 30_000 })
		await expect(reference).toHaveText(
			/^(Available once the portal checks the address against the case\.|Beschikbaar zodra het portaal controleert of het adres bij de zaak hoort\.)$/,
		)
		await expect(reference).not.toHaveText(/^(Allowed|Toegestaan)$/)
	})
})
