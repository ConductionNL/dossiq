/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The resident notice texts on the General tab of the admin settings
 * (admin-settings REQ-NTX-001, board DqSettingsGeneral 'Tekst per melding'):
 * edit the status-change row's subject and save, restore the shipped wording,
 * and preview a text filled in for a case number.
 *
 * 🔴 THE SAVE TEST READS THE STORED TEXT BACK after a reload. A card that
 * only patched its own row would show the new subject until the page was
 * left; the next notice reads the stored instance text, so that is what the
 * test holds to (the server-side use of that text by the notice sender is
 * InstanceNoticeFallback's, covered by its unit tests).
 *
 * The suite leaves the instance as it found it: afterAll restores the
 * status-change text through the same restore endpoint the button calls.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken, RUN_PREFIX } from './helpers/fixtures.ts'
import { openAdminTab } from './helpers/nav.ts'

const TEXTS = '/index.php/apps/dossiq/api/settings/notice-texts'
const KEY = 'status-changed'

let api: APIRequestContext
let token = ''
/** The shipped status-change wording, read before anything changes it. */
let shipped: { subject: string; body: string } = { subject: '', body: '' }

/**
 * The stored status-change notice as the admin API answers it.
 *
 * @return The notice.
 */
async function storedNotice(): Promise<any> {
	const res = await api.get(TEXTS, {
		headers: { requesttoken: token, 'OCS-APIREQUEST': 'true' },
	})
	expect(res.ok(), `GET notice texts -> ${res.status()}`).toBeTruthy()
	const notices = (await res.json()).notices as any[]

	return notices.find((notice) => notice.key === KEY)
}

/**
 * Put the shipped status-change text back.
 *
 * @return Resolves once restored.
 */
async function restoreShipped(): Promise<void> {
	const res = await api.post(`${TEXTS}/${KEY}/restore`, {
		headers: { requesttoken: token, 'OCS-APIREQUEST': 'true' },
	})
	expect(res.ok(), `restore -> ${res.status()}`).toBeTruthy()
}

/**
 * Open the General tab and wait for the notice texts card to read its rows.
 *
 * @param page The page.
 * @return The status-change row.
 */
async function openRow(page: Page) {
	await openAdminTab(page, /^(General|Algemeen)/)
	// The card mounts when its section comes near the viewport.
	await page
		.locator('[data-section="section-resident-notice-texts"]')
		.scrollIntoViewIfNeeded()
	const row = page.getByTestId(`dossiq-notice-text-${KEY}`)
	await row.scrollIntoViewIfNeeded()
	await expect(row).toBeVisible({ timeout: 30_000 })

	return row
}

test.describe('The resident notice texts on the General tab', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		await restoreShipped()
		const notice = await storedNotice()
		shipped = { subject: notice.subject, body: notice.body }
		expect(notice.customised).toBeFalsy()
	})

	test.afterAll(async () => {
		await restoreShipped()
		await api.dispose()
	})

	// @e2e admin-settings::an-administrator-changes-the-status-change-text
	test('editing the status-change subject and saving shows it in the row and stores it as the instance text', async ({
		page,
	}) => {
		const subject = `${RUN_PREFIX} Uw zaak {reference} heeft een nieuwe status`
		const row = await openRow(page)
		await expect(row).toContainText(shipped.subject)
		await row.getByRole('button', { name: 'Edit' }).click()

		const editor = page.getByTestId(`dossiq-notice-text-editor-${KEY}`)
		await expect(editor).toBeVisible()
		await editor.getByRole('textbox', { name: 'Subject' }).fill(subject)
		await editor.getByRole('button', { name: 'Save' }).click()

		await expect(editor).toBeHidden({ timeout: 20_000 })
		await expect(row).toContainText(subject)
		await expect(row).toContainText('own text')

		// Stored, not only drawn: the API and a fresh page both read it.
		const stored = await storedNotice()
		expect(stored.subject).toBe(subject)
		expect(stored.customised).toBe(true)
		expect(stored.body).toBe(shipped.body)
		await page.reload()
		await expect(await openRow(page)).toContainText(subject)
	})

	// @e2e admin-settings::restoring-the-standard-text
	test('restoring the standard text puts the shipped wording back in the row', async ({
		page,
	}) => {
		// Changed beforehand, as the scenario's GIVEN says.
		const changed = await api.put(`${TEXTS}/${KEY}`, {
			headers: { requesttoken: token, 'OCS-APIREQUEST': 'true' },
			data: { subject: `${RUN_PREFIX} eigen onderwerp`, body: shipped.body },
		})
		expect(changed.ok(), `PUT -> ${changed.status()}`).toBeTruthy()

		const row = await openRow(page)
		await expect(row).toContainText(`${RUN_PREFIX} eigen onderwerp`)
		await row.getByRole('button', { name: 'Edit' }).click()
		const editor = page.getByTestId(`dossiq-notice-text-editor-${KEY}`)
		await editor.getByRole('button', { name: 'Restore standard text' }).click()

		await expect(editor).toBeHidden({ timeout: 20_000 })
		await expect(row).toContainText(shipped.subject)
		await expect(row).not.toContainText(`${RUN_PREFIX} eigen onderwerp`)
		await expect(row).not.toContainText('own text')
		const stored = await storedNotice()
		expect(stored.subject).toBe(shipped.subject)
		expect(stored.customised).toBeFalsy()
	})

	// @e2e admin-settings::a-preview-with-a-case
	test('a preview with case number 2026-0110 shows the subject and text with the number where {reference} stands', async ({
		page,
	}) => {
		const row = await openRow(page)
		await row.getByRole('button', { name: 'Edit' }).click()
		const editor = page.getByTestId(`dossiq-notice-text-editor-${KEY}`)
		await editor
			.getByRole('textbox', { name: 'Subject' })
			.fill('Uw zaak {reference}')
		await editor
			.locator(`#dossiq-notice-body-${KEY}`)
			.fill('Er is nieuws over zaak {reference}.')
		await editor
			.getByRole('textbox', { name: 'Case number for the preview' })
			.fill('2026-0110')
		await editor
			.getByRole('button', { name: 'Preview with case 2026-0110' })
			.click()

		const preview = page.getByTestId('dossiq-notice-text-preview')
		await expect(preview.locator('strong')).toHaveText('Uw zaak 2026-0110')
		await expect(preview.locator('p')).toContainText(
			'Er is nieuws over zaak 2026-0110.',
		)
		await expect(preview).not.toContainText('{reference}')

		// A preview changes nothing: the stored text is still the shipped one.
		expect((await storedNotice()).subject).toBe(shipped.subject)
	})
})
