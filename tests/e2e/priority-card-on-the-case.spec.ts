/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The priority card on the case's Overview (board DqCase Prioriteit): the
 * priority as a pill in the title row, where it came from as label-left rows,
 * and the "Override priority" form that PATCHes the override and its reason.
 *
 * The card is drawn by the simple case layout, so the suite switches the app
 * to the simple structure for its run and puts the stored value back after.
 *
 * The case is seeded with impact medium and urgency high and NO priority: the
 * derivation listener writes `priority` and `priorityDerived` from the
 * instance matrix (medium + high = high). A fixture that wrote `high` itself
 * would pass with the listener gone.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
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
let caseTypeId: string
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
 * A fresh case with impact medium and urgency high, priority left to the
 * listener.
 *
 * @param subject The title, after the run prefix.
 * @return The case id.
 */
async function caseWithMatrixPriority(subject: string): Promise<string> {
	return objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} ${subject}`,
			caseType: caseTypeId,
			impact: 'medium',
			urgency: 'high',
		}),
	)
}

/**
 * The case's Overview, and the Priority card on it.
 *
 * @param page The page.
 * @param caseId The case.
 * @return The card.
 */
async function priorityCard(page: Page, caseId: string) {
	await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const card = page
		.locator('section, article, .cn-card, [class*="card"]')
		.filter({ has: page.getByText('Priority', { exact: true }) })
		.filter({ hasText: 'Derived' })
		.last()
	await expect(card).toBeVisible({ timeout: 60_000 })
	return card
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	caseTypeId = objectId(await ensureCaseType(api, token))

	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('the priority card', () => {
	test.setTimeout(180_000)

	// @e2e case-page::a-case-nobody-overrode
	test('explains a derived priority nobody overrode', async ({ page }) => {
		const caseId = await caseWithMatrixPriority('Prioriteit afgeleid')
		const card = await priorityCard(page, caseId)

		// The pill in the title row carries the priority the case has.
		await expect(card.getByText('High', { exact: true }).first()).toBeVisible()
		// Where it came from, in one row, and that nobody overrode it.
		await expect(card).toContainText(
			/Derived\s*High, from impact medium and urgency high/,
		)
		await expect(card).toContainText(/Overridden\s*No/)
		await expect(card).toContainText(
			'The priority follows from the matrix. Override it with a reason.',
		)
	})

	// @e2e case-page::a-handler-overrides-the-priority
	test('an override PATCHes the override and its reason only', async ({
		page,
	}) => {
		const caseId = await caseWithMatrixPriority('Prioriteit overschreven')
		const card = await priorityCard(page, caseId)

		await card.getByRole('button', { name: 'Override priority' }).click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog).toBeVisible()

		// The enum renders as a select; pick Urgent from its options.
		const select = dialog.locator('.v-select, [role="combobox"]').first()
		await select.click()
		await page.getByRole('option', { name: 'Urgent' }).click()
		const reason = `${RUN_PREFIX} wethoudersvraag`
		await dialog.locator('textarea').first().fill(reason)

		// The write goes to the case's own object; any GET for the same id
		// (the page re-reading it) is not the write.
		const patched = page.waitForRequest(
			(request) =>
				request.method() !== 'GET' && request.url().includes(caseId),
		)
		await dialog
			.getByRole('button', {
				name: /^(Save|Submit|Opslaan|Override priority)$/,
			})
			.last()
			.click()
		const write = await patched
		expect(write.method(), `the override write to ${write.url()}`).toBe('PATCH')
		const sent = write.postDataJSON() as Record<string, unknown>

		// Only the two fields: the form must not write the status, the
		// assignee or the derived priority alongside.
		expect(Object.keys(sent).sort()).toEqual([
			'priorityOverride',
			'priorityOverrideReason',
		])
		expect(sent.priorityOverride).toBe('urgent')
		expect(sent.priorityOverrideReason).toBe(reason)

		// And the card says so once the case is read back.
		await page.reload(PAGE_LOAD)
		await dismissSupportDialog(page)
		const after = await priorityCard(page, caseId)
		await expect(after).toContainText(
			new RegExp(`Overridden\\s*Urgent, ${reason}`),
		)
	})
})
