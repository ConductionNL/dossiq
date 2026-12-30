/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 spec-coverage tests for the case-email-integration spec.
 *
 * Scope here is strictly the dossiq-authored UI surfaces this change ships:
 * the shared-mailbox admin settings panel (the section-mailbox fields, rendered inside
 * Nextcloud's admin settings at /settings/admin/dossiq) and the absence of
 * any per-user SMTP-send credential fields on it. Leaf display/linking,
 * IMAP ingest, Docudesk PDF archival and NC Mail draft-open are backend /
 * cross-app concerns covered by PHPUnit + Newman + the email leaf, and are
 *
 * @e2e-excluded at the spec level.
 *
 * Tests are defensive: the admin settings SPA is data-independent chrome, so
 * they assert the shared-mailbox fields render and that no SMTP-send field is
 * present, guarding against a 5xx render.
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openAdminTab } from '../helpers/nav.ts'

/**
 * The shared-mailbox section, on the admin page's System tab.
 *
 * @param page The page.
 * @return The section, scrolled into view.
 */
async function openMailboxSection(page: Page): Promise<Locator> {
	await openAdminTab(page, /^(System|Systeem)/)
	// The card mounts once it comes near the viewport (admin-settings-tabs 2.3).
	await page
		.locator('[data-section="section-mailbox"]')
		.scrollIntoViewIfNeeded({ timeout: 30_000 })
		.catch(() => {})
	const section = page.locator('#section-mailbox')
	await section.scrollIntoViewIfNeeded({ timeout: 30_000 }).catch(() => {})
	await expect(
		section.getByRole('heading', {
			name: /Case email: shared mailbox|Zaakmail/i,
		}),
	).toBeVisible({ timeout: 30_000 })
	return section
}

test.describe('case-email-integration spec coverage', () => {
	// The dossiq admin settings page is very heavy (1.9MB DOM, 20+ sections)
	// and renders sections progressively, so triple the per-test budget — the
	// default 30s is not enough to load + scroll it.
	test.slow()

	// @e2e openspec/specs/case-email-integration/spec.md#no-per-user-smtp-send-configuration-is-exposed
	test('shared-mailbox settings render without per-user SMTP send fields', async ({
		page,
	}) => {
		const section = await openMailboxSection(page)

		// The folder intake reads is there (default INBOX).
		await expect(section.getByLabel('Folder', { exact: true })).toBeVisible({
			timeout: 10000,
		})

		// There MUST be no SMTP-send credential FIELDS — outbound mail is NC
		// Mail's. (We assert on the input fields, not on any "SMTP" text: the
		// section's own help copy explains that per-user SMTP send is NOT
		// exposed, so a blanket getByText(/SMTP/i)=0 would wrongly match that
		// explanatory sentence.)
		await expect(page.locator('#email_smtp_host')).toHaveCount(0)
		await expect(page.locator('#email_smtp_password')).toHaveCount(0)
		await expect(
			page.locator('input[id*="smtp" i], input[name*="smtp" i]'),
		).toHaveCount(0)
	})

	// The shared mailbox reads a Nextcloud Mail account: Mail holds the host
	// and the password, so dossiq stores which account and folder intake
	// reads, and has no IMAP host of its own to test (testImap was removed
	// with the host and password fields, EmailSettingsController::saveSettings).
	// What stays to assert is the other half of the scenario: the section
	// configures intake and offers no outbound composer.
	//
	// @e2e exclude This used to cite "Composer is the leaf / NC Mail, not a
	// dossiq component", which is about the case compose flow opening an NC Mail
	// draft. This test reads admin-settings controls and never opens a case. That
	// scenario is now excluded in the spec because the Mail draft handoff is not
	// built: prefillDraft returns a subject and body, and nothing opens a draft.
	test('the mailbox section picks a Nextcloud Mail account and offers no outbound composer', async ({
		page,
	}) => {
		const section = await openMailboxSection(page)

		await expect(section.getByLabel('Intake mail account')).toBeVisible({
			timeout: 10000,
		})
		await expect(
			section.getByRole('button', { name: 'Save', exact: true }),
		).toBeVisible({
			timeout: 10000,
		})
		await expect(
			section.getByRole('button', {
				name: /compose|send|verstuur|opstellen/i,
			}),
		).toHaveCount(0)
	})
})
