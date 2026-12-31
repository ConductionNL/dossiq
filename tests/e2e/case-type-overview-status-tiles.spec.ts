/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Statuses card on a case type's Overview draws the statuses as coloured
 * tiles in their order (case-types "The Overview draws a case type's statuses
 * as coloured tiles", scenario "A permit case type").
 *
 * A run case type with five statuses: the first with role intake, the second
 * waiting on the applicant, the last two final. Its Overview lists them in
 * order, each with a dot in its own colour; the intake tile ends in "Start",
 * the waiting one in "Term suspended", the last two in "End", the one in
 * between in nothing; and the card closes with the line saying where colour
 * and order apply.
 *
 * Hermetic: the case type and its statuses carry the run prefix and are
 * removed afterwards; the menu structure is restored.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	RUN_PREFIX,
	seedStateMachine,
	updateObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseTypeId = ''

/** The tiles top to bottom: name, colour key, the flag it ends in. */
const TILES: Array<[string, string, string]> = [
	[`${RUN_PREFIX} Ontvangen`, 'blue', 'Start'],
	[`${RUN_PREFIX} Wacht op aanvulling`, 'purple', 'Term suspended'],
	[`${RUN_PREFIX} In behandeling`, 'orange', ''],
	[`${RUN_PREFIX} Afgehandeld`, 'green', 'End'],
	[`${RUN_PREFIX} Ingetrokken`, 'red', 'End'],
]

const COLOURS: Record<string, string> = {
	blue: 'var(--nl-color-blue, #0b71ab)',
	purple: 'var(--nl-color-purple, #762f8e)',
	orange: 'var(--nl-color-orange, #e17000)',
	green: 'var(--nl-color-green, #39870c)',
	red: 'var(--nl-color-red, #d52b1e)',
}

test.describe('The Overview draws the statuses as coloured tiles', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: process.env.ADMIN_USER ?? 'admin',
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		structureBefore = await pinMenuStructure(api, token, 'simple')

		const m = await seedStateMachine(api, token)
		caseTypeId = m.caseTypeId
		await updateObject(api, token, 'statusType', m.statusReceived, {
			colour: 'blue',
			role: 'intake',
			order: 1,
		})
		await createObject(api, token, 'statusType', {
			name: TILES[1][0],
			caseType: caseTypeId,
			order: 2,
			isFinal: false,
			colour: 'purple',
			waitingOn: 'applicant',
		})
		await updateObject(api, token, 'statusType', m.statusInProgress, {
			colour: 'orange',
			order: 3,
		})
		await updateObject(api, token, 'statusType', m.statusDone, {
			colour: 'green',
			order: 4,
		})
		await createObject(api, token, 'statusType', {
			name: TILES[4][0],
			caseType: caseTypeId,
			order: 5,
			isFinal: true,
			colour: 'red',
		})
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::overview-status-tiles-mark-start-and-end
	test('the intake tile ends in Start, the last two in End, each in its status colour', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const card = page
			.getByRole('region', { name: 'Statuses', exact: true })
			.filter({ has: page.getByTestId('cn-record-list') })
		const tiles = card.getByTestId('cn-record-list-item')
		await expect(tiles).toHaveCount(TILES.length, { timeout: 30_000 })

		for (const [i, [name, colour, flag]] of TILES.entries()) {
			const tile = tiles.nth(i)
			await expect(tile.locator('.cn-record-list__title')).toHaveText(name)
			const expected = await page.evaluate((value) => {
				const probe = document.createElement('span')
				probe.style.backgroundColor = value
				document.body.appendChild(probe)
				const rgb = getComputedStyle(probe).backgroundColor
				probe.remove()
				return rgb
			}, COLOURS[colour])
			await expect(
				tile.getByTestId('cn-record-list-dot'),
				`${name} is ${colour}`,
			).toHaveCSS('background-color', expected)
			if (flag) {
				await expect(tile.getByTestId('cn-record-list-flag')).toHaveText(
					flag,
				)
			} else {
				await expect(tile.getByTestId('cn-record-list-flag')).toHaveCount(0)
			}
		}

		await expect(card.getByTestId('cn-record-list-footnote').first()).toHaveText(
			/^Colour and order apply in lists, on the workboard and in the portal/,
		)
	})
})
