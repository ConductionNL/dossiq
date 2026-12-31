/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Withdrawing a published case type from the Case types list, and restoring
 * it (case-types CT-02f, dossiq#5834). A published type does not go back to
 * draft: Withdraw takes it out of New case, its running case stays as it was
 * and still opens, and Restore offers it under New case again.
 *
 * 🔴 EVERY STEP IS READ BACK: the toast alone would pass on a page that said
 * the words while nothing changed, so New case is opened after each act and
 * the running case is read from the register.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const CASE_TYPES_URL = '/apps/dossiq/settings/case-types'
const OBJECTS = '/index.php/apps/openregister/api/objects/dossiq'

let api: APIRequestContext
let token = ''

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
 * Find a case type's row in the list and choose an act in its Actions menu.
 *
 * @param page  The Playwright page.
 * @param title The case type's title.
 * @param act   The menu item's name.
 */
async function rowAct(page: Page, title: string, act: RegExp): Promise<void> {
	await page.goto(CASE_TYPES_URL, { timeout: 60_000 })
	await dismissSupportDialog(page)
	const all = page.getByRole('button', { name: /^(All|Alle)\s*\d*/ }).first()
	if (await all.isVisible().catch(() => false)) {
		await all.click()
	}
	await page
		.getByPlaceholder(
			/^(Search in this list|Zoeken in deze lijst|Search a case type|Zoek een zaaktype)/,
		)
		.first()
		.fill(title)
	const row = page.getByTestId('cn-object-row').filter({ hasText: title })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await row.getByRole('button', { name: /^(Actions for|Acties voor)/ }).click()
	// Wait for the server's answer before reading the notice: on a cold
	// instance the first retire/restore took longer than the notice's own
	// 30 s wait, and the run read an absent toast as a broken Withdraw.
	const answered = page.waitForResponse(
		(response) =>
			response.request().method() === 'POST'
			&& /\/api\/starter\/case-types\/[^/]+\/(retire|restore)$/.test(
				new URL(response.url()).pathname,
			),
		{ timeout: 120_000 },
	)
	await page.getByRole('menuitem', { name: act }).click()
	const response = await answered
	expect(
		response.status(),
		`${title}: the server took the act (${await response.text()})`,
	).toBe(200)
}

/**
 * Open the New case dialog, search the case type picker for a title, and
 * check how many options carry it once the search has finished.
 *
 * @param page     The Playwright page.
 * @param title    The case type's title.
 * @param expected How many options must carry the title: 1 offered, 0 not.
 * @param message  What the check proves.
 */
async function expectUnderNewCase(
	page: Page,
	title: string,
	expected: number,
	message: string,
): Promise<void> {
	await page.goto('/apps/dossiq/cases', { timeout: 60_000 })
	await dismissSupportDialog(page)
	await page
		.getByRole('button', { name: /^(New case|Nieuwe zaak)$/i })
		.first()
		.click()
	const dialog = page.getByRole('dialog')
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	const picker = dialog.getByRole('combobox', { name: /case ?type|zaaktype/i })
	await expect(picker).toBeVisible({ timeout: 15_000 })
	await picker.fill(RUN_PREFIX)
	const option = page
		.getByRole('listbox')
		.getByRole('option')
		.filter({ hasText: title })
	if (expected > 0) {
		await expect(option, message).toHaveCount(expected, { timeout: 30_000 })
		return
	}
	// "No results" shows while the search still runs, so wait for the picker
	// to stop loading before reading an absence.
	await page.waitForTimeout(1_500)
	await expect(dialog.locator('.vs--loading')).toHaveCount(0, { timeout: 30_000 })
	await expect(option, message).toHaveCount(0)
}

test.describe('Withdrawing and restoring a published case type', () => {
	test.setTimeout(240_000)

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

	// @e2e case-types::ct-02f-withdraw-a-published-case-type
	test('Withdraw takes the type out of New case, its running case stays, and Restore brings it back', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Klacht behandeling`
		const type = await createObject(api, token, 'caseType', {
			title,
			identifier: `${RUN_PREFIX.toLowerCase()}-withdraw`,
			processingDeadline: 'P56D',
			isDraft: false,
			validFrom: day(-30),
		})
		const typeId = trackCreatedObject('caseType', objectId(type))
		const status = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Ontvangen`,
			caseType: typeId,
			order: 1,
			isFinal: false,
		})
		const statusId = trackCreatedObject('statusType', objectId(status))
		await updateObject(api, token, 'caseType', typeId, {
			initialStatus: statusId,
		})
		const running = await seedCase(api, token, {
			title: `${RUN_PREFIX} Klacht over de stoep`,
			caseType: typeId,
		})
		const caseId = trackCreatedObject('case', objectId(running))

		await expectUnderNewCase(
			page,
			title,
			1,
			'the published type is offered before the withdrawal',
		)

		await rowAct(page, title, /^\s*(Withdraw|Intrekken)\s*$/)
		await expect(
			page
				.getByText(
					`${title} is withdrawn. It no longer appears under New case; its running cases stay readable and can be finished.`,
				)
				.first(),
		).toBeVisible({ timeout: 30_000 })

		await expectUnderNewCase(
			page,
			title,
			0,
			'a withdrawn type is not offered under New case',
		)

		// The running case is untouched: same type, same status, and it opens.
		const stored = await api.get(`${OBJECTS}/case/${caseId}`, {
			headers: { requesttoken: token },
		})
		expect(stored.ok()).toBe(true)
		const body = await stored.json()
		expect(String(body.caseType?.id ?? body.caseType)).toBe(typeId)
		expect(String(body.status?.id ?? body.status)).toBe(statusId)
		await page.goto(`/apps/dossiq/cases/${caseId}`, { timeout: 60_000 })
		await dismissSupportDialog(page)
		await expect(
			page.getByText(`${RUN_PREFIX} Klacht over de stoep`).first(),
		).toBeVisible({ timeout: 30_000 })

		await rowAct(page, title, /^\s*(Restore|Herstellen)\s*$/)
		await expect(
			page
				.getByText(`${title} is restored and appears under New case again.`)
				.first(),
		).toBeVisible({ timeout: 30_000 })

		await expectUnderNewCase(
			page,
			title,
			1,
			'a restored type is offered under New case again',
		)
	})
})
