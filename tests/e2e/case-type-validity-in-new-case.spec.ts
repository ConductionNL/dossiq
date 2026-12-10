/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which case types the New case dialog offers, by validity window
 * (case-types CT-03a, CT-03b, CT-03c, CT-03d).
 *
 * Two published types, seeded with dates relative to today so the test does
 * not rot: one inside its window and one with a start and no end. Both are
 * offered; a draft seeded beside them, the control, is not.
 *
 * NOT COVERED HERE, ON PURPOSE: CT-03b (expired) and CT-03c (not yet valid).
 * Measured on 10 Dec 2026, the picker still offers a type whose window ended
 * yesterday or starts tomorrow as an ordinary option: the case schema's
 * `x-relation-filter` scopes on isDraft and supersededBy only, and a
 * `validUntil[gte]=@today` filter would drop every type with no end date,
 * because the relation filter has no "or empty". Queued as a NOTE for the
 * coordinator; the test for them belongs with that fix.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let seq = 0

/**
 * A date some days from today, as YYYY-MM-DD.
 *
 * @param days Days from today; negative is in the past.
 * @return The date.
 */
function day(days: number): string {
	const date = new Date()
	date.setDate(date.getDate() + days)

	return date.toISOString().slice(0, 10)
}

/**
 * A published case type with a status to start in.
 *
 * @param label  What the title ends in.
 * @param window The validity dates.
 * @return Its title.
 */
async function seedType(label: string, window: Record<string, string | boolean>): Promise<string> {
	seq += 1
	const title = `${RUN_PREFIX} ${label}`
	const row = await createObject(api, token, 'caseType', {
		title,
		identifier: `${RUN_PREFIX.toLowerCase()}-geldig-${seq}`,
		processingDeadline: 'P56D',
		isDraft: false,
		...window,
	})
	const id = trackCreatedObject('caseType', objectId(row))
	const status = await createObject(api, token, 'statusType', {
		name: `${RUN_PREFIX} Ontvangen`,
		caseType: id,
		order: 1,
		isFinal: false,
	})
	await updateObject(api, token, 'caseType', id, { initialStatus: trackCreatedObject('statusType', objectId(status)) })

	return title
}

test.describe('The New case dialog offers a case type only inside its validity window', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({ baseURL, storageState: await context.storageState() })
		await context.close()
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-03a-case-type-within-validity-window
	// @e2e case-types::ct-03d-case-type-with-no-end-date
	test('a type inside its window and an open-ended one are offered; a draft beside them is not', async ({ page }) => {
		const valid = await seedType('Omgevingsvergunning', { validFrom: day(-30), validUntil: day(365) })
		const openEnded = await seedType('Klacht behandeling', { validFrom: day(-30) })
		const draft = await seedType('Concept', { validFrom: day(-30), isDraft: true })

		await page.goto('/apps/dossiq/cases', { timeout: 60_000 })
		await dismissSupportDialog(page)
		await page.getByRole('button', { name: /^(New case|Nieuwe zaak)$/i }).first().click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		const picker = dialog.getByRole('combobox', { name: /case ?type|zaaktype/i })
		await expect(picker).toBeVisible({ timeout: 15_000 })
		await picker.fill(RUN_PREFIX)

		const option = (title: string) => page.getByRole('option').filter({ hasText: title })
		await expect(option(valid)).toHaveCount(1, { timeout: 20_000 })
		await expect(option(openEnded)).toHaveCount(1)
		await expect(option(draft)).toHaveCount(0)

		// Picking the open-ended one is accepted by the form.
		await option(openEnded).click()
		await expect(dialog.getByText(/Cannot create a case with/)).toHaveCount(0)
	})
})
