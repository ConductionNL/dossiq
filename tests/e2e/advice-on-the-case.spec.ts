/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Advice on the case: the Advice on the case card on the Decisions tab lists
 * every advice request of the case with its state and deadline, shows the
 * answer once it is in, and reminds the advisor of an open one.
 *
 * Rows are addressed by their run prefix, never by position: a shared
 * instance collects other sessions' fixtures while this one runs.
 *
 * Requests are asked and answered through dossiq's own advice API, as the
 * card's header does, never as raw objects: with `advice_store = task` the
 * card reads the advice tasks, and only the API writes the task beside the
 * row (a raw object POST writes none). So the suite holds on either store.
 *
 * @spec openspec/specs/advice-management/spec.md#requirement-a-handler-asks-for-advice-from-the-case-req-adv-case-01
 * @spec openspec/changes/advice-onto-task/tasks.md
 */

import type { APIRequestContext } from '@playwright/test'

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
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`
const API = `/index.php/apps/${REGISTER}/api`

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

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	caseTypeId = objectId(await ensureCaseType(api, token))

	// The advice card is drawn in the simple layout's Decisions tab only.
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

/**
 * A case with one advice request on it.
 *
 * @param subject The request's subject, after the run prefix.
 * @param deadline The answer date.
 * @return The case id and the request id.
 */
async function caseWithAdvice(
	subject: string,
	deadline: string,
): Promise<{ caseId: string; adviceId: string }> {
	const caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} advice ${subject}`,
			caseType: caseTypeId,
		}),
	)
	// The advisor is the signed-in user, so the advice task has an assignee who exists.
	const asked = await api.post(`${API}/cases/${caseId}/advice-requests`, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: {
			advisor: 'admin',
			subject: `${RUN_PREFIX} ${subject}`,
			question: 'Past dit binnen de regels?',
			deadline,
		},
	})
	expect(
		asked.ok(),
		`POST /api/cases/${caseId}/advice-requests: ${await asked.text()}`,
	).toBeTruthy()
	return { caseId, adviceId: objectId(await asked.json()) }
}

/**
 * A case opened on the tab with the advice card, and the card's row for one
 * request, found by its subject.
 *
 * @param page The page.
 * @param caseId The case.
 * @param subject The request's subject, after the run prefix.
 * @return The row.
 */
async function adviceRow(page: any, caseId: string, subject: string) {
	await page.goto(`${APP_URL}cases/${caseId}#case-decisions-panel`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByText('Advice on the case').first()).toBeVisible()
	return page
		.locator('li, tr, [role="row"], [role="listitem"]')
		.filter({ hasText: `${RUN_PREFIX} ${subject}` })
		.last()
}

test.describe('advice on the case', () => {
	// @e2e advice-management::asking-for-advice-with-a-deadline
	test('asking for advice with a deadline', async ({ page }) => {
		const errors = trackDossiqErrors(page)
		const { caseId } = await caseWithAdvice('Welstand', '2099-11-20')

		const row = await adviceRow(page, caseId, 'Welstand')
		await expect(row).toBeVisible()
		// The deadline reads in the user language: "20 nov 2099" or "Nov 20, 2099".
		await expect(row).toContainText(/20 nov\.? 2099|nov 20, 2099/i)
		await expect(row).toContainText(/Waiting for answer|Open/)

		expect(errors).toHaveLength(0)
	})

	// @e2e advice-management::the-answer-shows-on-the-case
	test('the answer shows on the case', async ({ page }) => {
		const { caseId, adviceId } = await caseWithAdvice('Verkeer', '2099-11-20')
		const answered = await api.post(`${API}/advice/${adviceId}/transition`, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { to: 'received', adviceText: 'Akkoord' },
		})
		expect(
			answered.ok(),
			`POST /api/advice/${adviceId}/transition: ${await answered.text()}`,
		).toBeTruthy()

		const row = await adviceRow(page, caseId, 'Verkeer')
		await expect(row).toContainText(/Received|Ontvangen/)
	})

	test('an open request can be reminded', async ({ page }) => {
		// A deadline already past expires the request on save (AdviceTimerListener),
		// and an expired request offers no reminder, so this one is still open.
		const { caseId } = await caseWithAdvice('Milieu', '2099-01-05')

		const row = await adviceRow(page, caseId, 'Milieu')
		const reminded = page.waitForResponse(
			(response) =>
				/\/api\/advice\/[^/]+\/remind$/.test(response.url())
				&& response.request().method() === 'POST',
		)
		await row.getByRole('button', { name: /Remind|Herinneren/ }).click()
		expect((await reminded).ok()).toBeTruthy()
	})
})
