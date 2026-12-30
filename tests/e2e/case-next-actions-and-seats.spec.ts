/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two cards of the simple case layout (switched for the run, restored
 * after): the Tasks tab's "What comes next" lists the planned actions by
 * date with their count in the title row (board DqCaseTasks Wat hierna
 * komt), and the Parties tab's Seats card reads No / Nobody for a case
 * nobody is handing over (board DqCaseParties Zetels).
 *
 * The later action is seeded FIRST, so a card that listed in creation order
 * reads them the wrong way round.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

let api: APIRequestContext
let token: string
let caseId: string
let menuBefore = ''

/**
 * Save the app's menu structure.
 *
 * @param value `simple` or `full`.
 */
async function saveMenuStructure(value: string): Promise<void> {
	const saved = await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: value },
	})
	expect(saved.status(), `POST /api/settings menu_structure=${value}`).toBe(200)
}

/**
 * A card on the case page, found by its subtitle or title text.
 *
 * @param page The page.
 * @param text Text only that card carries.
 * @return The card.
 */
async function cardWith(page: Page, text: string) {
	const card = page
		.locator('section, article, .cn-card, [class*="card"]')
		.filter({ has: page.getByText(text, { exact: true }) })
		.last()
	await expect(card).toBeVisible({ timeout: 60_000 })
	return card
}

/**
 * A planned action on the seeded case.
 *
 * @param label What is planned.
 * @param daysAhead How many days from now.
 */
async function plan(label: string, daysAhead: number): Promise<void> {
	await createObject(api, token, 'plannedAction', {
		case: caseId,
		label: `${RUN_PREFIX} ${label}`,
		owner: 'admin',
		plannedBy: 'admin',
		state: 'planned',
		actionType: 'task',
		plannedFor: new Date(Date.now() + daysAhead * 86_400_000)
			.toISOString()
			.slice(0, 10),
	})
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Wat hierna komt`,
			caseType: objectId(await ensureCaseType(api, token)),
			assignee: 'admin',
		}),
	)
	await plan('Hoorzitting', 20)
	await plan('Advies opvragen', 5)

	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token, ['plannedAction', 'case'])
	await api.dispose()
})

test.describe('the case page cards', () => {
	test.setTimeout(180_000)

	// @e2e case-page::two-planned-actions
	test('What comes next counts the planned actions and lists the soonest first', async ({
		page,
	}) => {
		await page.goto(`${APP_URL}cases/${caseId}#case-tasks-card`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const card = await cardWith(page, 'What comes next')
		await expect(card).toContainText('2 planned')
		const text = (await card.innerText()).replace(/\s+/g, ' ')
		const soonest = text.indexOf(`${RUN_PREFIX} Advies opvragen`)
		const later = text.indexOf(`${RUN_PREFIX} Hoorzitting`)
		expect(soonest, 'the soonest action is listed').toBeGreaterThan(-1)
		expect(later, 'the later action is listed').toBeGreaterThan(-1)
		expect(soonest, 'the soonest action comes first').toBeLessThan(later)
	})

	// @e2e case-page::no-hand-over
	test('the Seats card reads No and Nobody when nobody is handing the case over', async ({
		page,
	}) => {
		await page.goto(`${APP_URL}cases/${caseId}#case-parties-card`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const card = await cardWith(page, 'Who does the work and who answers for it')
		await expect(card).toContainText(/Waiting to be picked up\s*No/)
		await expect(card).toContainText(/Handed on to\s*Nobody/)
	})
})
