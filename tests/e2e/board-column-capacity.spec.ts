/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * status-transition-engine REQ-STE-42, "The board shows the count against the
 * limit": a status with a capacity draws its column header as the count of
 * the limit, and a card dropped on a full column goes back to its own column
 * with a message naming the status and the limit.
 *
 * The board is the Cases list in board view, narrowed to one case type: merged
 * across case types a column carries no limit (manifest `mergedNote`). The
 * limit is the seeded status type's own `capacity`, and the refusal is the
 * real one; the case's stored status is read back afterwards, because a board
 * that says "full" and moves the card anyway is the failure this guards.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let caseTypeId = ''
let capped = ''
let received = ''
let waiting = ''
let cappedName = ''
let receivedName = ''

/**
 * Open the Cases board narrowed to this run's case type.
 *
 * @param page The page.
 */
async function openBoard(page: Page) {
	await page.goto(
		`/apps/dossiq/cases?_view=board&caseType=${caseTypeId}`,
		PAGE_LOAD,
	)
	await dismissSupportDialog(page)
	const board = page.getByRole('list', { name: 'Board' })
	await expect(board).toBeVisible(PAGE_LOAD)
	return board
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(240_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const machine = await seedStateMachine(api, token)
	caseTypeId = machine.caseTypeId
	capped = machine.statusInProgress
	received = machine.statusReceived
	cappedName = String((await showObject(api, 'statusType', capped)).name)
	receivedName = String((await showObject(api, 'statusType', received)).name)

	await updateObject(api, token, 'statusType', capped, { capacity: 3 })
	for (const n of [1, 2]) {
		// The move out of the capped status guards `description`; a case without
		// one would be refused for that rule, not for the limit.
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Vol ${n}`,
			description: 'Capaciteit',
			caseType: caseTypeId,
			status: capped,
		})
	}
	waiting = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Wacht`,
			description: 'Capaciteit',
			caseType: caseTypeId,
			status: received,
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('The board shows the count against the limit', () => {
	test.setTimeout(180_000)

	// @e2e status-transition-engine::the-column-header-carries-the-number
	test('a status with a capacity of 3 holding two cases is headed "2 / 3"; a status without one shows its count', async ({
		page,
	}) => {
		const board = await openBoard(page)
		await expect(
			board.getByRole('heading', { level: 2, name: `${cappedName} 2 / 3` }),
		).toBeVisible(PAGE_LOAD)
		await expect(
			board.getByRole('heading', { level: 2, name: `${receivedName} 1` }),
		).toBeVisible()
	})

	// @e2e status-transition-engine::the-card-does-not-land-in-a-full-column
	test('a card dropped on a full column goes back to its own column, and the message names the status and the limit', async ({
		page,
	}) => {
		// GIVEN a full column.
		await updateObject(api, token, 'statusType', capped, { capacity: 2 })
		const board = await openBoard(page)
		await expect(
			board.getByRole('heading', { level: 2, name: `${cappedName} 2 / 2` }),
		).toBeVisible(PAGE_LOAD)

		// WHEN a handler drags a card onto it.
		const card = board
			.getByRole('list', { name: receivedName })
			.getByRole('listitem')
			.filter({ hasText: `${RUN_PREFIX} Wacht` })
		await card.dragTo(board.getByRole('list', { name: cappedName }))

		// THEN the message names the status and the limit ...
		const refusal = page.getByTestId('cn-board-refusal')
		await expect(refusal).toBeVisible(PAGE_LOAD)
		await expect(refusal).toHaveText(`${cappedName} is full: 2 of 2.`)
		// ... and the card is back in its own column, the full one unchanged.
		await expect(
			board
				.getByRole('list', { name: receivedName })
				.getByText(`${RUN_PREFIX} Wacht`),
		).toBeVisible()
		await expect(
			board
				.getByRole('list', { name: cappedName })
				.getByText(`${RUN_PREFIX} Wacht`),
		).toHaveCount(0)
		await expect(
			board.getByRole('heading', { level: 2, name: `${cappedName} 2 / 2` }),
		).toBeVisible()
		expect(String((await showObject(api, 'case', waiting)).status)).toBe(
			received,
		)
	})
})
