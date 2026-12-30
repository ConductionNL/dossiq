/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "a colour an administrator chose": a shipped status whose colour
 * an administrator set to red on the Statuses tab stays red when dossiq
 * upgrades.
 *
 * The upgrade step is RecolourShippedStatusTypes (post-migration repair): it
 * gives every status dossiq seeded (owner `__system__`) its board colour while
 * the row still holds no colour, the schema's grey or an older shipped colour,
 * and it runs once per version behind `status_types_recoloured`. The spec
 * clears that key and runs `occ maintenance:repair`, which is what an upgrade
 * runs, so the step really walks the rows.
 *
 * A control status proves the step ran: the shipped Woo "Ontvangen" is put back
 * to the schema's grey first, and the same run must give it its board blue. A
 * test that only read red afterwards would also pass with the step never run.
 *
 * Both shipped rows get their colour back in afterAll.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken, showObject, updateObject } from './helpers/fixtures.ts'
import { openCaseTypeTab } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

/** The shipped Woo-verzoek case type (woo package) and two of its statuses. */
const WOO_TITLE = 'Woo-verzoek'
const WOO_RECEIVED = '3c0f5a00-0000-4000-a000-00000000b011'
const WOO_IN_PROGRESS = '3c0f5a00-0000-4000-a000-00000000b012'

/** The app-config key behind which the recolour step runs once per version. */
const DONE_KEY = 'status_types_recoloured'

let api: APIRequestContext
let token = ''
const before: Record<string, string> = {}
let doneBefore = ''

/**
 * One field of a form dialog, by its schema key.
 *
 * @param dialog The form dialog.
 * @param key    The property key.
 * @return The field.
 */
function field(dialog: Locator, key: string): Locator {
	return dialog.locator(`[data-cn-field="${key}"]`)
}

/**
 * The Woo case type's Statuses card.
 *
 * @param page The Playwright page.
 * @return The card.
 */
async function openStatuses(page: Page): Promise<Locator> {
	await openCaseTypeTab(page, WOO_TITLE, /^(Statuses|Statussen)/)
	const list = page.locator('.cn-widget-wrapper').filter({
		has: page.getByRole('button', { name: /^(Add status|Status toevoegen)$/ }),
	})
	await expect(list.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})
	return list
}

/**
 * The row of one status, by its name in either language (shipped names are translated).
 *
 * @param list The Statuses card.
 * @param name The status name, as a whole-text pattern.
 * @return The row.
 */
function statusRow(list: Locator, name: RegExp): Locator {
	return list
		.getByTestId('cn-object-row')
		.filter({ has: list.page().getByText(name) })
}

const IN_PROGRESS = /^\s*(In behandeling|In progress)\s*$/
const RECEIVED = /^\s*(Ontvangen|Received)\s*$/

test.describe('A colour an administrator chose survives the upgrade', () => {
	test.setTimeout(300_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		for (const id of [WOO_RECEIVED, WOO_IN_PROGRESS]) {
			before[id] = String(
				(await showObject(api, 'statusType', id)).colour ?? '',
			)
		}
		doneBefore = (
			await occRun(['config:app:get', 'dossiq', DONE_KEY])
		).output.trim()
	})

	test.afterAll(async () => {
		for (const [id, colour] of Object.entries(before)) {
			await updateObject(api, token, 'statusType', id, { colour }).catch(
				() => undefined,
			)
		}
		if (doneBefore !== '') {
			await occRun([
				'config:app:set',
				'dossiq',
				DONE_KEY,
				'--value',
				doneBefore,
			]).catch(() => undefined)
		}
		await api.dispose()
	})

	// @e2e case-types::a-colour-an-administrator-chose
	test('a shipped status set to red on the Statuses tab is still red after the upgrade step', async ({
		page,
	}) => {
		// The shipped rows are dossiq's own, which is what the step walks.
		const progress = await showObject(api, 'statusType', WOO_IN_PROGRESS)
		expect(progress['@self']?.owner, 'the shipped status is system-owned').toBe(
			'__system__',
		)
		expect(
			progress.colour,
			'the shipped status starts on its board colour',
		).toBe('purple')

		// The control: a shipped status back on the schema's grey.
		await updateObject(api, token, 'statusType', WOO_RECEIVED, {
			colour: 'grey',
		})

		// The administrator picks red for In behandeling on the Statuses tab.
		const list = await openStatuses(page)
		const row = statusRow(list, IN_PROGRESS)
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await row.getByRole('button', { name: /^(Actions|Acties)$/ }).click()
		await page.getByRole('menuitem', { name: /^(Edit|Bewerken)$/ }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.locator('[data-cn-field="publicLabel"]') })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await expect(field(dialog, 'name').getByRole('textbox')).toHaveValue(
			IN_PROGRESS,
		)
		await field(dialog, 'colour').getByRole('combobox').click()
		// By text: NcSelect splits a label in two spans, which breaks name matching.
		await page
			.getByRole('option')
			.filter({ hasText: /^\s*(Red|Rood)\s*$/ })
			.first()
			.click()
		await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		await expect(row).toContainText(/(Red|Rood)/, { timeout: 15_000 })

		const chosen = await showObject(api, 'statusType', WOO_IN_PROGRESS)
		expect(chosen.colour).toBe('red')
		// Still dossiq's row: the step skips rows of other owners, so a save that
		// took the row over would make this test pass without the colour rule.
		expect(chosen['@self']?.owner).toBe('__system__')

		// WHEN dossiq upgrades: the step's once-per-version key cleared, the
		// post-migration repair run.
		await occRun(['config:app:delete', 'dossiq', DONE_KEY])
		const repair = await occRun(['maintenance:repair'])
		expect(repair.code, repair.output.slice(-800)).toBe(0)
		expect(repair.output).toMatch(
			/Dossiq status colours: [1-9]\d* shipped status\(es\) took their board colour/,
		)

		// The step ran: the control took its board colour back.
		expect((await showObject(api, 'statusType', WOO_RECEIVED)).colour).toBe(
			'blue',
		)

		// THEN the status the administrator chose stays red, stored and on screen.
		expect((await showObject(api, 'statusType', WOO_IN_PROGRESS)).colour).toBe(
			'red',
		)
		await page.reload()
		const after = await openStatuses(page)
		await expect(statusRow(after, IN_PROGRESS)).toContainText(/(Red|Rood)/, {
			timeout: 15_000,
		})
		await expect(statusRow(after, RECEIVED)).toContainText(/(Blue|Blauw)/)
	})
})
