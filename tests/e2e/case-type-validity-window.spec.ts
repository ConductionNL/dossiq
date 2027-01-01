/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type's validity cannot end before it starts (case-types CT-14f).
 *
 * Valid until is edited in place on the case type's page; the save goes
 * through the object API, where CaseTypeValidityWindowListener refuses a
 * `validUntil` before `validFrom`. The page shows the sentence, and the
 * stored window is unchanged.
 * An end after the start is saved, so the refusal is about the order of the
 * two dates and nothing else.
 *
 * 🔴 THE REFUSAL ALSO READS THE REGISTER: a form that showed the sentence
 * while the save went through would otherwise pass.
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
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''

/**
 * A case type valid from 1 January 2026 until 31 December 2027, with two statuses.
 *
 * @return Its id.
 */
async function seedType(): Promise<string> {
	const row = await createObject(api, token, 'caseType', {
		title: `${RUN_PREFIX} Omgevingsvergunning geldigheid`,
		identifier: `${RUN_PREFIX.toLowerCase()}-window`,
		processingDeadline: 'P56D',
		validFrom: '2026-01-01',
		validUntil: '2027-12-31',
		// A draft: its fields edit in place; a published type is locked.
		isDraft: true,
	})
	const id = trackCreatedObject('caseType', objectId(row))
	let first = ''
	for (const [index, name] of ['Ontvangen', 'Afgehandeld'].entries()) {
		const made = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} ${name}`,
			caseType: id,
			order: index + 1,
			isFinal: index === 1,
		})
		const statusId = trackCreatedObject('statusType', objectId(made))
		first = first === '' ? statusId : first
	}
	await updateObject(api, token, 'caseType', id, { initialStatus: first })

	return id
}

/**
 * Type a day into the inline editor of the Valid until field on the case
 * type's page, and leave the editor open for its Save.
 *
 * The Terms card draws every field, then folds to its first rows once it has
 * measured them (Valid until is past them), and an editor opened before that
 * fold is thrown away with the redraw. Opening is retried until the editor
 * holds the value.
 *
 * @param page  The Playwright page.
 * @param value The day, YYYY-MM-DD.
 * @return The editor.
 */
async function typeUntil(page: Page, value: string): Promise<Locator> {
	const terms = page.getByRole('group', { name: 'case-type-terms' })
	const editor = terms
		.locator('.cn-object-data-widget__editor')
		.filter({ has: page.locator('input[type="date"]') })
	await expect(async () => {
		const more = terms.getByRole('button', {
			name: /^(Show all \d+ fields|Toon alle \d+ velden)$/,
		})
		if (await more.isVisible().catch(() => false)) {
			await more.click()
		}
		if ((await editor.count()) === 0) {
			await terms
				.getByRole('button', {
					name: /(Edit Valid until|Geldig tot bewerken)$/,
				})
				.click({ timeout: 5_000 })
		}
		await editor.locator('input').fill(value, { timeout: 3_000 })
		await page.waitForTimeout(500)
		await expect(editor.locator('input')).toHaveValue(value, { timeout: 1_000 })
	}).toPass({ timeout: 60_000 })

	return editor
}

/**
 * The stored day of a date value.
 *
 * @param value The stored value.
 * @return YYYY-MM-DD.
 */
function day(value: unknown): string {
	return String(value ?? '').slice(0, 10)
}

test.describe("A case type's validity window", () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e admin-settings::valid-from-must-precede-valid-until
	// @e2e case-types::ct-14f-validuntil-must-be-after-validfrom
	// @e2e admin-settings::valid-from-must-precede-valid-until
	test('an end before the start is refused with the sentence and nothing is stored; a later end is saved', async ({
		page,
	}) => {
		const id = await seedType()

		await page.goto(`/apps/dossiq/settings/case-types/${id}`, {
			timeout: 60_000,
		})
		await dismissSupportDialog(page)
		const editor = await typeUntil(page, '2025-12-31')
		await editor.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()

		await expect(
			page
				.getByText(
					/'Valid until' must be after 'Valid from'|'Geldig tot' moet na 'Geldig vanaf' liggen/,
				)
				.first(),
		).toBeVisible({ timeout: 30_000 })
		const kept = await showObject(api, 'caseType', id)
		expect(day(kept.validFrom)).toBe('2026-01-01')
		expect(day(kept.validUntil), 'the refused end is not stored').toBe(
			'2027-12-31',
		)

		// An end after the start is saved, on a fresh page.
		await page.reload()
		await dismissSupportDialog(page)
		const again = await typeUntil(page, '2026-12-31')
		await again.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
		await expect
			.poll(
				async () => day((await showObject(api, 'caseType', id)).validUntil),
				{ timeout: 30_000 },
			)
			.toBe('2026-12-31')
		await expect(
			page.getByText(
				/'Valid until' must be after 'Valid from'|'Geldig tot' moet na 'Geldig vanaf' liggen/,
			),
		).toHaveCount(0)
	})
})
