/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-22 (CM-22c): extending a case's term leaves an audit entry that
 * names who extended it, when, the old end date, the new end date and why.
 *
 * The extension is made the way a handler makes it: the deadline card's
 * Extend button opens the lifecycle dialog on the extend act, the handler
 * gives a reason and confirms. The case type allows one extension of 28 days.
 *
 * The record is the case sidebar's Audit trail (OpenRegister's log of the
 * object). The extension is one `update` entry: its row names the handler
 * and today's date, and its Changes list moves the planned end date from the
 * old to the new date, raises the extension count, and carries the extend
 * event with the handler's reason. The new end date is read back over the
 * API as well, so a page that only looked extended cannot pass.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseSidebar } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`
const ADMIN = process.env.ADMIN_USER ?? 'admin'
const EXTENSION_DAYS = 28
const DAY = 86_400_000
const REASON = `${RUN_PREFIX} aanvullend advies welstandscommissie`

let api: APIRequestContext
let token = ''
let menuBefore = ''
let caseId = ''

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
 * Open the case and return its deadline card.
 *
 * @param page The page.
 */
async function deadlineCard(page: Page): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const card = page.getByRole('region', { name: /^(Deadline|Termijn)$/ })
	await expect(card).toBeVisible({ timeout: 60_000 })
	return card
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')

	const sm = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', sm.caseTypeId, {
		processingDeadline: 'P56D',
		extensionAllowed: true,
		extensionPeriod: `P${EXTENSION_DAYS}D`,
	})
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Termijn verlengen`,
			caseType: sm.caseTypeId,
			description: 'Seeded for the extension audit e2e.',
			status: sm.statusInProgress,
		}),
	)
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-22: a deadline extension is audited', () => {
	test.setTimeout(240_000)

	// @e2e case-management::cm-22c-deadline-extension-audit-entry
	// @e2e case-management::cm-02d-update-deadline-manually
	test('extending the term records who, when, the old and new end date and the reason', async ({
		page,
	}) => {
		const before = await showObject(api, 'case', caseId)
		const oldEnd = String(before.plannedEndDate ?? '').slice(0, 10)
		expect(oldEnd, 'the seeded case has an end date to move').toMatch(
			/^\d{4}-\d{2}-\d{2}$/,
		)

		const card = await deadlineCard(page)
		await card.getByRole('button', { name: /^(Extend|Verlengen)$/ }).click()
		const dialog = page.getByTestId('case-acts-dialog')
		await expect(dialog).toBeVisible({ timeout: 25_000 })
		await dialog.getByTestId('case-act-reason-input').fill(REASON)
		await page.getByTestId('case-acts-confirm').click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		// The new end date, over the API.
		await expect
			.poll(
				async () =>
					String(
						(await showObject(api, 'case', caseId)).plannedEndDate ?? '',
					).slice(0, 10),
				{ timeout: 25_000 },
			)
			.not.toBe(oldEnd)
		const after = await showObject(api, 'case', caseId)
		const newEnd = String(after.plannedEndDate).slice(0, 10)
		expect(Math.round((Date.parse(newEnd) - Date.parse(oldEnd)) / DAY)).toBe(
			EXTENSION_DAYS,
		)

		// The audit trail: the newest update entry is the extension, by the
		// handler, today.
		await page.reload(PAGE_LOAD)
		await dismissSupportDialog(page)
		const sidebar = await openCaseSidebar(page)
		await sidebar.getByRole('tab', { name: 'Audit trail' }).click()
		await sidebar.getByRole('combobox', { name: 'Action' }).click()
		await page.getByRole('option', { name: 'update', exact: true }).click()
		await page.keyboard.press('Escape')
		const entries = sidebar
			.getByRole('listitem')
			.filter({ has: page.getByRole('link') })
		await expect(entries.first()).toContainText('update', PAGE_LOAD)
		await expect(entries.filter({ hasText: /\bread\b/ })).toHaveCount(0)
		const latest = entries.first()
		await expect(latest).toContainText(ADMIN)
		const todayShown = new Date().toLocaleDateString('en-US', {
			month: 'short',
			day: 'numeric',
			year: 'numeric',
		})
		await expect(latest).toContainText(todayShown)

		await latest.getByRole('link').click()
		const detail = page.locator('.app-sidebar')
		await expect(detail.getByText('Changes', { exact: true })).toBeVisible(
			PAGE_LOAD,
		)
		const text = async (): Promise<string> =>
			(await detail.innerText()).replace(/\s+/g, ' ')

		// THEN: user and timestamp ...
		await expect.poll(text).toContain(`User ${ADMIN}`)
		expect(await text()).toMatch(
			new RegExp(
				`Date ${todayShown.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}, \\d{1,2}:\\d{2}`,
			),
		)
		// ... the old and the new deadline ...
		expect(await text()).toContain(`plannedEndDate ${oldEnd} → ${newEnd}`)
		expect(await text()).toContain('extensionCount 0 → 1')
		// ... and the reason, as the extension event itself.
		expect(await text()).toContain(
			`"type":"extend","reason":"${REASON}","newEndDate":"${newEnd}"`,
		)
	})
})
