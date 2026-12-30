/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The receipt confirmation card on the case page reads in words.
 *
 * The case's `outboundCommunications` are stored as codes (`moment:
 * 'acknowledgement'`, `channel: 'portal-inbox'`, an ISO `sentAt`). The card in
 * the Contact tab runs them through the `outboundMessages` formatter, so a
 * handler reads "Receipt confirmation via the portal, 3 Oct 14:32" rather than
 * a table of codes, and the portal is named as portaliq names it.
 *
 * The message is written onto the case directly: a Playwright run has no mail
 * transport and no portal, and what this file proves is the reading, not the
 * sending (ontvangstbevestiging.spec.ts covers that the duty is met). The
 * case is created at the balie so the acknowledgement listener owes it
 * nothing and leaves the seeded list alone.
 *
 * @spec openspec/specs/receipt-confirmation-card/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

const SENT_AT = '2026-10-03T12:32:00Z'
const PORTAL_NAME = 'Mijn Zuiddrecht'

/** "3 Oct" or "Oct 3", whatever the browser's locale orders first. */
const DAY_AND_MONTH = '(3 Oct|Oct 3)'

let caseTypeId = ''
let caseId = ''

/**
 * Open the case page and its Contact tab, where the card lives.
 *
 * @param page The page.
 * @param id The case id.
 */
async function openContactTab(page: Page, id: string): Promise<void> {
	await page.goto(`/index.php/apps/dossiq/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const contactTab = page.getByRole('tab', {
		name: /^(Contact|Communication|Communicatie)$/i,
	})
	await expect(contactTab).toBeVisible(PAGE_LOAD)
	await contactTab.click()
}

test.describe('Receipt confirmation card reads in words', () => {
	test.setTimeout(120_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		caseTypeId = (await ensureCaseType(api, token)).id
		const row = await seedCase(api, token, {
			title: `${RUN_PREFIX} Ontvangst kaart`,
			caseType: caseTypeId,
			intakeChannel: 'balie',
		})
		caseId = objectId(row)
		await updateObject(api, token, 'case', caseId, {
			outboundCommunications: [
				{
					moment: 'acknowledgement',
					channel: 'portal-inbox',
					sentAt: SENT_AT,
				},
			],
		})
		const stored = await showObject(api, 'case', caseId)
		expect(
			stored.outboundCommunications?.[0]?.channel,
			'the seeded message is stored',
		).toBe('portal-inbox')
		await api.dispose()
		// No portal name: the line says "the portal".
		await occRun(['config:app:delete', 'portaliq', 'portalName'])
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		await occRun(['config:app:delete', 'portaliq', 'portalName']).catch(
			() => undefined,
		)
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e receipt-confirmation-card::an-acknowledgement-through-the-portal
	test('an acknowledgement through the portal reads as a line', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		await openContactTab(page, caseId)

		await expect(
			page
				.getByText(
					new RegExp(
						`Receipt confirmation via the portal, ${DAY_AND_MONTH}`,
					),
				)
				.first(),
		).toBeVisible(PAGE_LOAD)

		expect(
			errors,
			`dossiq errors on the case page: ${errors.join(' | ')}`,
		).toEqual([])
	})

	// @e2e receipt-confirmation-card::dqcasecontact
	test('the card shows words, not the stored codes', async ({ page }) => {
		await openContactTab(page, caseId)

		const line = page
			.getByText(
				new RegExp(`Receipt confirmation via the portal, ${DAY_AND_MONTH}`),
			)
			.first()
		await expect(line).toBeVisible(PAGE_LOAD)

		// The codes and the ISO time the case stores are not what the card shows.
		const panel = page.getByRole('tabpanel').filter({ has: line })
		await expect(panel).toBeVisible()
		const text = await panel.innerText()
		expect(text, 'no channel code on the card').not.toContain('portal-inbox')
		expect(text, 'no ISO time on the card').not.toContain('2026-10-03T')
		expect(text, 'no moment code on the card').not.toMatch(/\backnowledgement\b/)
	})

	// @e2e receipt-confirmation-card::portaliq-names-the-portal
	test('portaliq names the portal in the line', async ({ page }) => {
		const set = await occRun([
			'config:app:set',
			'portaliq',
			'portalName',
			`--value=${PORTAL_NAME}`,
		])
		expect(set.code, `occ config:app:set -> ${set.output}`).toBe(0)

		await openContactTab(page, caseId)

		await expect(
			page
				.getByText(
					new RegExp(
						`Receipt confirmation via ${PORTAL_NAME}, ${DAY_AND_MONTH}`,
					),
				)
				.first(),
		).toBeVisible(PAGE_LOAD)
		await expect(
			page.getByText(/Receipt confirmation via the portal,/),
		).toHaveCount(0)
	})
})
