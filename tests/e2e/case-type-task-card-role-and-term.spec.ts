/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "A task card names its role and term, or says what the task is":
 * the case type page's Phases and tasks card draws each task of the active
 * workflow under its phase, and the line under the task's title reads the
 * role and the term for a task with a term, and the task's description for a
 * task without one, never "0 working days".
 *
 * The card is the manifest's `case-type-phase-board` grouped-cards widget, fed
 * by GET /api/case-types/{id}/phases, on the simple profile's Phases and
 * tasks tab (the profile is pinned for the run and put back after). The run seeds its own case type, a role
 * type, and an active workflow template whose two steps sit in the first
 * status: one routed to the role with a term of 5 working days, one with no
 * role, no term and a description.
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
	getRequestToken,
	objectId,
	RUN_PREFIX,
	updateObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { openCaseTypeTab } from './helpers/nav.ts'

const TITLE = `${RUN_PREFIX} Taakkaarten`
const ROLE = `${RUN_PREFIX} Intaker`
const TASK_WITH_TERM = `${RUN_PREFIX} Volledigheid toetsen`
const TASK_WITHOUT_TERM = `${RUN_PREFIX} Ontvangstbevestiging`
const DESCRIPTION = 'Automatisch, bericht aan de aanvrager'

let api: APIRequestContext
let token = ''
let profileBefore: 'full' | 'simple' = 'full'
const ids = { caseType: '', intake: '', progress: '', closed: '', role: '' }

/**
 * Open the Phases and tasks card and return the card of one task.
 *
 * @param page  The Playwright page.
 * @param title The task's title.
 * @return The task's card.
 */
async function taskCard(page: Page, title: string): Promise<Locator> {
	await openCaseTypeTab(page, TITLE, /^(Overview|Overzicht)/)
	// Phases and tasks does not fit the strip at this width: it sits in the
	// strip's More menu, as "Phases and tasks <count>".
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
	const board = page.getByTestId('cn-grouped-cards').filter({
		has: page.getByTestId('cn-grouped-cards-group'),
	})
	const card = board.getByTestId('cn-grouped-cards-item').filter({
		has: page.locator('.cn-grouped-cards__item-title', {
			hasText: new RegExp(`^${title}$`),
		}),
	})
	await expect(card, `the Phases and tasks card lists "${title}"`).toHaveCount(1, {
		timeout: 30_000,
	})
	return card
}

test.describe('A task card names its role and term, or says what the task is', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		// The board draws the Phases and tasks tab in the simple profile
		// (src/menu-layout.simple.json CaseTypeDetail); ci-seed.sh stores full.
		profileBefore = await pinMenuStructure(api, token, 'simple')

		ids.caseType = objectId(
			await createObject(api, token, 'caseType', {
				title: TITLE,
				identifier: `${RUN_PREFIX.toLowerCase()}-task-cards`,
				description:
					'Throwaway caseType for case-type-task-card-role-and-term.',
				isDraft: false,
			}),
		)
		const status = async (
			name: string,
			order: number,
			isFinal = false,
		): Promise<string> =>
			objectId(
				await createObject(api, token, 'statusType', {
					name: `${RUN_PREFIX} ${name}`,
					caseType: ids.caseType,
					order,
					isFinal,
				}),
			)
		ids.intake = await status('Ontvangen', 1)
		ids.progress = await status('In behandeling', 2)
		ids.closed = await status('Afgehandeld', 3, true)
		await updateObject(api, token, 'caseType', ids.caseType, {
			initialStatus: ids.intake,
		})

		ids.role = objectId(
			await createObject(api, token, 'roleType', {
				name: ROLE,
				caseType: ids.caseType,
				genericRole: 'handler',
			}),
		)

		await createObject(api, token, 'workflowTemplate', {
			title: `${RUN_PREFIX} Taakkaarten flow`,
			caseType: ids.caseType,
			isActive: true,
			isDraft: false,
			version: 1,
			steps: JSON.stringify([
				{
					id: 'volledigheid-toetsen',
					title: TASK_WITH_TERM,
					status: ids.intake,
					order: 1,
					routingRule: { roleType: ids.role },
					task: { enabled: true, leadTimeDays: 5 },
				},
				{
					id: 'ontvangstbevestiging',
					title: TASK_WITHOUT_TERM,
					description: DESCRIPTION,
					status: ids.intake,
					order: 2,
					task: { enabled: true },
				},
			]),
			transitions: JSON.stringify([
				{
					id: 't1',
					label: 'In behandeling nemen',
					fromStatus: ids.intake,
					toStatus: ids.progress,
					guards: [],
				},
				{
					id: 't2',
					label: 'Afhandelen',
					fromStatus: ids.progress,
					toStatus: ids.closed,
					guards: [],
				},
			]),
		})
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::a-task-with-a-term
	test('a task routed to a role with a term reads "Intaker · 5 working days"', async ({
		page,
	}) => {
		const card = await taskCard(page, TASK_WITH_TERM)
		const meta = card.locator('.cn-grouped-cards__item-meta')
		await expect(meta).toHaveText(
			new RegExp(`^${ROLE} · 5 (working days|werkdagen)$`),
		)
		// The role stands in for the group: no Nextcloud group id, no description.
		await expect(meta).not.toContainText(DESCRIPTION)
	})

	// @e2e case-types::a-task-without-a-term
	test('a task with no role and no term reads its description, not "0 working days"', async ({
		page,
	}) => {
		const card = await taskCard(page, TASK_WITHOUT_TERM)
		const meta = card.locator('.cn-grouped-cards__item-meta')
		await expect(meta).toHaveText(DESCRIPTION)
		await expect(card).not.toContainText(/0 (working days|werkdagen)/)
	})
})
