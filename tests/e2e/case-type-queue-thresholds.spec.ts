/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * When a case type's cases turn critical and almost due in the work queue
 * (case-types, "A case type sets when its cases turn critical and almost due
 * in the queue"): the case type page offers "Critical from, working days
 * left" and "Almost due from, working days left" as two number fields, both
 * empty on a case type that sets neither, and a value typed into one is
 * stored on the case type.
 *
 * Where: the requirement names the editor's General tab; the page carries the
 * case type's terms on its Terms card, edited in place, and that is where both
 * fields are read and edited.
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
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const CRITICAL = /^(Critical from, working days left|Kritiek vanaf, werkdagen over)$/
const WARNING =
	/^(Almost due from, working days left|Bijna verlopen vanaf, werkdagen over)$/

let api: APIRequestContext
let token = ''
let seq = 0

/**
 * A draft case type that sets no queue thresholds.
 *
 * @return Its id.
 */
async function seedType(): Promise<string> {
	seq += 1
	const row = await createObject(api, token, 'caseType', {
		title: `${RUN_PREFIX} Wachtrijdrempels ${seq}`,
		identifier: `${RUN_PREFIX.toLowerCase()}-queue-${seq}`,
		processingDeadline: 'P56D',
		isDraft: true,
	})

	return trackCreatedObject('caseType', objectId(row))
}

/**
 * The Terms card of the case type page, unfolded.
 *
 * @param page The Playwright page.
 * @param id   The case type.
 * @return The card.
 */
async function openTerms(page: Page, id: string): Promise<Locator> {
	await page.goto(`/apps/dossiq/settings/case-types/${id}`, { timeout: 60_000 })
	await dismissSupportDialog(page)
	const terms = page.getByRole('group', { name: 'case-type-terms' })
	await expect(terms).toBeVisible({ timeout: 30_000 })

	return terms
}

/**
 * Open the inline editor of a Terms field and return its number input.
 *
 * The card draws every field, then folds to its first rows once it has
 * measured them, and an editor opened before that fold is thrown away with
 * the redraw: opening is retried until the editor stays.
 *
 * @param page  The Playwright page.
 * @param terms The Terms card.
 * @param label The field's label.
 * @return The number input.
 */
async function editField(
	page: Page,
	terms: Locator,
	label: RegExp,
): Promise<Locator> {
	const input = terms.locator(
		'.cn-object-data-widget__editor input[type="number"]',
	)
	const name = new RegExp(
		`Edit ${label.source.replace(/^\^\(|\)\$$/g, '').split('|')[0]}$`,
	)
	await expect(async () => {
		const more = terms.getByRole('button', {
			name: /^(Show all \d+ fields|Toon alle \d+ velden)$/,
		})
		if (await more.isVisible().catch(() => false)) {
			await more.click()
		}
		if ((await input.count()) === 0) {
			await terms.getByRole('button', { name }).click({ timeout: 5_000 })
		}
		await page.waitForTimeout(500)
		await expect(input).toBeVisible({ timeout: 1_000 })
	}).toPass({ timeout: 60_000 })

	return input
}

test.describe('Queue thresholds on the case type page', () => {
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

	// @e2e case-types::the-editor-offers-both-fields-empty-by-default
	test('both thresholds are offered as number fields and are empty on a case type that sets neither', async ({
		page,
	}) => {
		const id = await seedType()

		for (const label of [CRITICAL, WARNING]) {
			const terms = await openTerms(page, id)
			// The card reads an unset threshold as a dash.
			await expect(
				terms.getByRole('button', {
					name: new RegExp(
						`^— Edit ${label.source.slice(2, label.source.indexOf('|'))}$`,
					),
				}),
			).toHaveCount(1, { timeout: 30_000 })
			const input = await editField(page, terms, label)
			await expect(input, `${label} edits as a number`).toHaveAttribute(
				'type',
				'number',
			)
			await expect(input, `${label} is empty`).toHaveValue('')
		}
		const stored = await showObject(api, 'caseType', id)
		expect(stored.queueCriticalDays ?? null).toBeNull()
		expect(stored.queueWarningDays ?? null).toBeNull()
	})

	// @e2e case-types::a-value-saves-on-the-case-type
	test('10 typed into Critical from is stored as queueCriticalDays 10 and reads back on the card', async ({
		page,
	}) => {
		const id = await seedType()
		const terms = await openTerms(page, id)

		const input = await editField(page, terms, CRITICAL)
		await input.fill('10')
		await input.press('Enter')

		await expect
			.poll(
				async () =>
					(await showObject(api, 'caseType', id)).queueCriticalDays,
				{ timeout: 30_000 },
			)
			.toBe(10)
		expect(
			(await showObject(api, 'caseType', id)).queueWarningDays ?? null,
		).toBeNull()

		const again = await openTerms(page, id)
		await expect(
			again.getByRole('button', {
				name: /^10 Edit Critical from, working days left$/,
			}),
		).toBeVisible({ timeout: 30_000 })
	})
})
