/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Cases board (`/cases?_view=board`, board DqWorkBoard) beyond the move
 * itself, which kanban-board-keyboard-status-transition.spec.ts covers: what a
 * card says, that a click opens the case, that a status nobody is in still has
 * its column, and that a card's menu offers only what the engine offers.
 *
 * The run seeds its own case type with four non-final statuses, all named
 * with RUN_PREFIX so the board's merge-by-name puts no other case in their
 * columns:
 *
 *   Ontvangen  -> Beoordelen   (no guard)
 *   Ontvangen  -> Besluit      (guard: the case needs a description)
 *   Leeg                       (nothing reaches it and nothing is in it)
 *
 * The menu case has no description, so /api/case/{id}/available-transitions
 * offers Beoordelen, lists Besluit as held by its guard, and offers nothing
 * else.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-v1-006-workflow-board-view-v1
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const BOARD_URL = '/index.php/apps/dossiq/cases?_view=board'

const STATUS = {
	received: `${RUN_PREFIX} Ontvangen`,
	review: `${RUN_PREFIX} Beoordelen`,
	decision: `${RUN_PREFIX} Besluit`,
	empty: `${RUN_PREFIX} Leeg`,
}

const TYPE_TITLE = `${RUN_PREFIX} Bordzaak`
const CARD_TITLE = `${RUN_PREFIX} Kaart Bakkersdijk 12`
const MENU_TITLE = `${RUN_PREFIX} Kaart menu`

let api: APIRequestContext
let token: string
let cardId: string
let cardIdentifier: string

/**
 * The board column whose header names a status.
 *
 * @param page The page.
 * @param name The status name.
 * @return The column.
 */
function column(page: Page, name: string): Locator {
	return page.locator('[data-testid="cn-board-column"]').filter({
		has: page.locator('.cn-board-view__column-title', { hasText: name }),
	})
}

/**
 * A seeded card in a column, opening "Show more" until it is drawn.
 *
 * @param page  The page.
 * @param name  The column's status name.
 * @param title The card's title.
 * @return The card.
 */
async function card(page: Page, name: string, title: string): Promise<Locator> {
	const found = column(page, name).locator('[data-testid="cn-board-card"]', {
		hasText: title,
	})
	await expect
		.poll(
			async () => {
				const more = column(page, name).locator(
					'[data-testid="cn-board-show-more"]',
				)
				if ((await more.count()) > 0) {
					await more.first().click()
				}
				return found.count()
			},
			{
				message: `the card ${title} should be drawn in ${name}`,
				timeout: 30_000,
			},
		)
		.toBe(1)
	return found
}

/**
 * Open the Cases board.
 *
 * @param page The page.
 */
async function openBoard(page: Page): Promise<void> {
	await page.goto(BOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.locator('[data-testid="cn-board-view"]')).toBeVisible({
		timeout: 30_000,
	})
	await expect(column(page, STATUS.received)).toBeVisible({ timeout: 30_000 })
}

test.describe('the Cases board: cards, columns and the card menu', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(180_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const caseType = await createObject(api, token, 'caseType', {
			title: TYPE_TITLE,
			identifier: `${RUN_PREFIX.toLowerCase()}-bordzaak`,
			description: 'Case type seeded by the Cases board e2e spec.',
			isDraft: false,
		})
		const caseTypeId = objectId(caseType)
		const ids: Record<string, string> = {}
		for (const [index, [key, name]] of Object.entries(STATUS).entries()) {
			ids[key] = objectId(
				await createObject(api, token, 'statusType', {
					name,
					caseType: caseTypeId,
					order: index + 1,
					isFinal: false,
				}),
			)
		}
		await updateObject(api, token, 'caseType', caseTypeId, {
			initialStatus: ids.received,
		})
		await createObject(api, token, 'workflowTemplate', {
			title: `${RUN_PREFIX} Bordworkflow`,
			caseType: caseTypeId,
			isActive: true,
			isDraft: false,
			version: 1,
			transitions: JSON.stringify([
				{
					id: 'to-review',
					label: 'Beoordelen',
					fromStatus: ids.received,
					toStatus: ids.review,
					guards: [],
				},
				{
					id: 'to-decision',
					label: 'Besluiten',
					fromStatus: ids.received,
					toStatus: ids.decision,
					guards: [{ type: 'requiredField', field: 'description' }],
				},
			]),
		})

		const shown = await seedCase(api, token, {
			title: CARD_TITLE,
			caseType: caseTypeId,
			assignee: 'admin',
			deadline: new Date(Date.now() + 10 * 86_400_000)
				.toISOString()
				.slice(0, 10),
			description: 'Seeded with a description.',
		})
		cardId = objectId(shown)
		cardIdentifier = String(shown.identifier)
		await seedCase(api, token, { title: MENU_TITLE, caseType: caseTypeId })
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'workflowTemplate',
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-006b-case-cards-show-key-information
	test('a card shows the case number, title, owner and deadline', async ({
		page,
	}) => {
		await openBoard(page)
		const shown = await card(page, STATUS.received, CARD_TITLE)
		await expect(shown).toContainText(cardIdentifier)
		await expect(
			shown.locator('[data-testid="cn-board-card-open"]'),
		).toContainText(CARD_TITLE)
		await expect(
			shown.locator('[data-testid="cn-board-card-owner"]'),
		).toBeVisible()
		await expect(
			shown
				.locator(
					'[data-testid="cn-board-card-due"], [data-testid="cn-board-due"]',
				)
				.first(),
		).toBeVisible()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-006d-click-on-case-card-navigates-to-detail
	test('clicking a card opens the case', async ({ page }) => {
		await openBoard(page)
		const shown = await card(page, STATUS.received, CARD_TITLE)
		await shown.locator('[data-testid="cn-board-card-open"]').click()
		await expect(page).toHaveURL(new RegExp(`/cases/(split/)?${cardId}`), {
			timeout: 30_000,
		})
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-006e-empty-column
	test('a status with no cases still has its column, counted 0, with an empty placeholder', async ({
		page,
	}) => {
		await openBoard(page)
		const empty = column(page, STATUS.empty)
		await expect(empty).toHaveCount(1, { timeout: 30_000 })
		await expect(empty.locator('[data-testid="cn-board-count"]')).toHaveText(
			/^\s*0\b/,
		)
		await expect(
			empty.locator('[data-testid="cn-board-column-empty"]'),
		).toBeVisible()
		await expect(empty.locator('[data-testid="cn-board-card"]')).toHaveCount(0)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-006h-the-card-menu-says-what-the-case-can-reach-new
	test("the card menu offers only the engine's transitions and says why a guarded one is held", async ({
		page,
	}) => {
		await openBoard(page)
		const shown = await card(page, STATUS.received, MENU_TITLE)
		await shown.locator('[data-testid="cn-board-card-menu"]').click()
		const menu = shown.locator('[data-testid="cn-board-card-menu-list"]')
		await expect(menu).toBeVisible({ timeout: 15_000 })

		const item = (name: string): Locator =>
			menu.locator('[data-testid="cn-board-menu-move"]', { hasText: name })
		// The menu draws before the engine's offer arrives, with every target
		// still enabled. The guarded target turning disabled with its reason
		// is what proves the offer has landed; only then is "Beoordelen still
		// enabled" a statement about the offer rather than about the wait.
		const held = item(STATUS.decision)
		await expect(held).toHaveAttribute('aria-disabled', 'true', {
			timeout: 15_000,
		})
		await expect(
			held.locator('[data-testid="cn-board-menu-reason"]'),
		).not.toBeEmpty()

		await expect(item(STATUS.review)).toBeVisible()
		await expect(item(STATUS.review)).not.toHaveAttribute(
			'aria-disabled',
			'true',
		)

		await expect(item(STATUS.empty)).toHaveAttribute('aria-disabled', 'true')
		await expect(
			item(STATUS.empty).locator('[data-testid="cn-board-menu-reason"]'),
		).toHaveCount(0)

		// A held item does nothing when chosen.
		await held.click({ force: true })
		await expect(page).toHaveURL(/\/cases\?_view=board/)
		await expect(await card(page, STATUS.received, MENU_TITLE)).toBeVisible()
	})
})
