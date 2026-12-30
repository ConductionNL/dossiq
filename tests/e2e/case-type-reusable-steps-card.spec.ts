/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "a step used by two case types": the Reusable steps card on a
 * case type's Phases and tasks tab lists the shared steps the type references
 * (caseType.reusableSteps), each with a line naming its lead time and the case
 * types that use it, and a pill counting them (GET
 * /api/case-types/{id}/reusable-steps, CaseTypePhaseCards::reusableStepsFor).
 *
 * The run seeds one reusable step with a lead time of 10 working days and two
 * case types that both reference it, and a second step only the first type
 * uses, so the card has to tell the two apart. The card lives in the simple
 * profile (src/menu-layout.simple.json CaseTypeDetail), which is pinned for
 * the run and put back after.
 *
 * Controls are found by text this spec seeded (every name carries
 * RUN_PREFIX), or by an accessible name matched in English and Dutch.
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
	tryDeleteObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { openCaseTypeTab } from './helpers/nav.ts'

const REGULIER = `${RUN_PREFIX} Omgevingsvergunning regulier`
const UITGEBREID = `${RUN_PREFIX} Omgevingsvergunning uitgebreid`
const SHARED = `${RUN_PREFIX} Welstandsadvies vragen`
const OWN = `${RUN_PREFIX} Brandveiligheid toetsen`

let api: APIRequestContext
let token = ''
let profileBefore: 'full' | 'simple' = 'full'
const steps: string[] = []

/**
 * Open the case type's Phases and tasks tab, from the strip or its More menu.
 *
 * @param page  The Playwright page.
 * @param title The case type's title.
 */
async function openPhasesTab(page: Page, title: string): Promise<void> {
	await openCaseTypeTab(page, title, /^(Overview|Overzicht)/)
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
 * The Reusable steps card.
 *
 * @param page The Playwright page.
 * @return The card.
 */
function reusableCard(page: Page): Locator {
	return page.locator('.cn-widget-wrapper').filter({
		has: page.getByRole('heading', {
			name: /^(Reusable steps|Herbruikbare stappen)$/,
		}),
	})
}

/**
 * Escape a string for use inside a regular expression.
 *
 * @param text The literal text.
 * @return The escaped text.
 */
function literal(text: string): string {
	return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

test.describe('The Reusable steps card names who else uses a step', () => {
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

		const shared = objectId(
			await createObject(api, token, 'reusableStep', {
				name: SHARED,
				leadTimeDays: 10,
			}),
		)
		const own = objectId(
			await createObject(api, token, 'reusableStep', { name: OWN }),
		)
		steps.push(shared, own)
		await createObject(api, token, 'caseType', {
			title: REGULIER,
			identifier: `${RUN_PREFIX.toLowerCase()}-reusable-regulier`,
			description: 'Throwaway caseType for case-type-reusable-steps-card.',
			isDraft: false,
			reusableSteps: [shared, own],
		})
		await createObject(api, token, 'caseType', {
			title: UITGEBREID,
			identifier: `${RUN_PREFIX.toLowerCase()}-reusable-uitgebreid`,
			description: 'Throwaway caseType for case-type-reusable-steps-card.',
			isDraft: false,
			reusableSteps: [shared],
		})
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token)
		// reusableStep is not a fixture schema: the case types that pointed at
		// these steps are gone now, so the steps can go too.
		for (const id of steps) {
			await tryDeleteObject(api, token, 'reusableStep', id)
		}
		await api.dispose()
	})

	// @e2e case-types::a-step-used-by-two-case-types
	test('a step two case types use reads its lead time, both users and "2 case types"', async ({
		page,
	}) => {
		await openPhasesTab(page, REGULIER)
		const card = reusableCard(page)
		await expect(card).toHaveCount(1, { timeout: 30_000 })

		const sharedRow = card
			.locator('li, [role="listitem"], .cn-record-list__row')
			.filter({ hasText: SHARED })
			.last()
		await expect(sharedRow).toBeVisible({ timeout: 30_000 })
		const a = literal(REGULIER)
		const b = literal(UITGEBREID)
		await expect(sharedRow).toContainText(
			new RegExp(
				'(Reusable · lead time 10 working days · used by '
					+ `(${a} and ${b}|${b} and ${a})`
					+ '|Herbruikbaar · doorlooptijd 10 werkdagen · gebruikt door '
					+ `(${a} en ${b}|${b} en ${a}))`,
			),
		)
		await expect(sharedRow).toContainText(/(2 case types|2 zaaktypen)/)

		// The step only this type uses: no lead time, one user, "1 case type".
		const ownRow = card
			.locator('li, [role="listitem"], .cn-record-list__row')
			.filter({ hasText: OWN })
			.last()
		await expect(ownRow).toContainText(
			new RegExp(
				`(Reusable · used by ${a}|Herbruikbaar · gebruikt door ${a})`,
			),
		)
		await expect(ownRow).not.toContainText(/(lead time|doorlooptijd)/)
		await expect(ownRow).toContainText(/(1 case type|1 zaaktype)/)
		await expect(ownRow).not.toContainText(/(2 case types|2 zaaktypen)/)
	})
})
