/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Publishing a draft case type from its page (case-types CT-02b, CT-02c,
 * CT-02d, CT-16a). A functional administrator opens the case type, clicks Publish, and
 * the Publish dialog either names what stands in the way or asks for a change
 * note and publishes.
 *
 * 🔴 EVERY REFUSAL TEST ALSO ASSERTS THE DRAFT STAYED A DRAFT. A dialog that
 * showed the sentence and published anyway would otherwise pass.
 *
 * 🔴 THE SUCCESS TEST CHECKS THE TYPE BECAME USABLE, not only the flag: the
 * New case dialog only offers published types, and CT-02b's THEN is that the
 * type becomes available for creating new cases.
 *
 * Wording: dossiq's sentences are the actionable ones from PublicationChecks
 * ("Give the case type at least one status.", "Mark one of the statuses as
 * the final one, so a case can close."), the spec's own lines carry the same
 * meaning; the test pins the shipped sentence.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	showObject,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let seq = 0

/** A responsible unit an existing published case type already names. */
let unit: unknown = 'Afdeling Vergunningen'

/**
 * A draft case type with every field publishing asks for, and the statuses
 * given.
 *
 * @param label    What the title ends in.
 * @param statuses The statuses to add, in order; `final` marks the closing one.
 * @return The case type id.
 */
async function draft(
	label: string,
	statuses: Array<{ name: string; final: boolean }>,
	omit: string[] = [],
): Promise<{ id: string; title: string }> {
	seq += 1
	const title = `${RUN_PREFIX} ${label}`
	const fields: Record<string, unknown> = {
		title,
		identifier: `${RUN_PREFIX.toLowerCase()}-pub-${seq}`,
		purpose: 'Beoordelen aanvragen',
		trigger: 'Aanvraag van burger/bedrijf',
		subject: 'Subsidie',
		processingDeadline: 'P56D',
		origin: 'external',
		confidentiality: 'intern',
		responsibleUnit: unit,
		validFrom: '2026-01-01',
		isDraft: true,
	}
	for (const field of omit) {
		delete fields[field]
	}
	const row = await createObject(api, token, 'caseType', fields)
	const id = trackCreatedObject('caseType', objectId(row))
	let first = ''
	for (const [index, status] of statuses.entries()) {
		const made = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} ${status.name}`,
			caseType: id,
			order: index + 1,
			isFinal: status.final,
		})
		const statusId = trackCreatedObject('statusType', objectId(made))
		first = first === '' ? statusId : first
	}
	if (first !== '') {
		await updateObject(api, token, 'caseType', id, { initialStatus: first })
	}

	return { id, title }
}

/**
 * Open a case type's page and its Publish dialog.
 *
 * @param page The Playwright page.
 * @param id   The case type id.
 * @return The dialog.
 */
async function openPublish(page: Page, id: string) {
	await page.goto(`/apps/dossiq/settings/case-types/${id}`, { timeout: 60_000 })
	await dismissSupportDialog(page)
	const direct = page.getByRole('button', { name: /^\s*(Publish|Publiceren)\s*$/ })
	if (
		await direct
			.first()
			.isVisible({ timeout: 15_000 })
			.catch(() => false)
	) {
		await direct.first().click()
	} else {
		await page
			.getByRole('button', { name: /^(Actions|Acties|More|Meer)/ })
			.first()
			.click()
		await page
			.getByRole('menuitem', { name: /^\s*(Publish|Publiceren)\s*$/ })
			.click()
	}
	const dialog = page.getByTestId('case-type-publish-dialog')
	await expect(dialog).toBeVisible({ timeout: 20_000 })

	return dialog
}

/**
 * Whether the stored case type is still a draft.
 *
 * @param id The case type id.
 * @return The stored flag.
 */
async function isDraft(id: string): Promise<boolean> {
	const row = await showObject(api, 'caseType', id)

	return row.isDraft === true
}

test.describe('Publishing a draft case type from its page', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		// The responsible unit is a reference on some installs; take the shape
		// a published type already stores so the draft is complete either way.
		const published = (
			await listObjects(api, 'caseType', { isDraft: false, _limit: 20 })
		).find(
			(row: any) =>
				row.responsibleUnit !== undefined
				&& row.responsibleUnit !== null
				&& row.responsibleUnit !== '',
		)
		if (published !== undefined) {
			unit = published.responsibleUnit
		}
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-02c-publish-a-case-type-blocked-no-status-types
	// @e2e admin-settings::publish-incomplete-case-type-no-statuses
	test('a draft without statuses is refused: the dialog says to add one, offers no Publish, and the type stays a draft', async ({
		page,
	}) => {
		const type = await draft('Bezwaarschrift', [])
		const dialog = await openPublish(page, type.id)

		const findings = dialog.getByTestId('case-type-publish-findings')
		await expect(findings).toBeVisible({ timeout: 20_000 })
		await expect(
			findings
				.getByRole('listitem')
				.filter({ hasText: 'Give the case type at least one status.' }),
		).toHaveCount(1)
		await expect(dialog).toContainText(
			/not ready to publish|niet klaar om te publiceren/i,
		)
		await expect(page.getByTestId('case-type-publish-confirm')).toHaveCount(0)
		await expect(dialog.getByTestId('case-type-change-note')).toHaveCount(0)

		await page.getByTestId('case-type-publish-cancel').click()
		await expect(dialog).toBeHidden()
		expect(await isDraft(type.id)).toBe(true)
	})

	// @e2e case-types::ct-02d-publish-a-case-type-blocked-no-final-status
	test('a draft whose two statuses are neither final is refused: the dialog says to mark one final, and the type stays a draft', async ({
		page,
	}) => {
		const type = await draft('Zonder eindstatus', [
			{ name: 'Ontvangen', final: false },
			{ name: 'In behandeling', final: false },
		])
		const dialog = await openPublish(page, type.id)

		const findings = dialog.getByTestId('case-type-publish-findings')
		await expect(findings).toBeVisible({ timeout: 20_000 })
		await expect(
			findings.getByRole('listitem').filter({
				hasText:
					'Mark one of the statuses as the final one, so a case can close.',
			}),
		).toHaveCount(1)
		// It has statuses, so that is not what it is told.
		await expect(
			findings
				.getByRole('listitem')
				.filter({ hasText: 'at least one status' }),
		).toHaveCount(0)
		await expect(page.getByTestId('case-type-publish-confirm')).toHaveCount(0)

		await page.getByTestId('case-type-publish-cancel').click()
		expect(await isDraft(type.id)).toBe(true)
	})

	// @e2e case-types::ct-02b-publish-a-case-type-success
	// @e2e admin-settings::publish-a-complete-case-type
	test('a complete draft publishes with a change note, and New case then offers it', async ({
		page,
	}) => {
		const type = await draft('Subsidieaanvraag', [
			{ name: 'Ontvangen', final: false },
			{ name: 'In behandeling', final: false },
			{ name: 'Afgerond', final: true },
		])
		const dialog = await openPublish(page, type.id)

		// No findings: a note field and a Publish button that waits for the note.
		const note = dialog.getByTestId('case-type-change-note')
		await expect(note).toBeVisible({ timeout: 20_000 })
		await expect(dialog.getByTestId('case-type-publish-findings')).toHaveCount(0)
		const confirm = page.getByTestId('case-type-publish-confirm')
		await expect(confirm).toBeDisabled()
		await dialog
			.getByRole('textbox', { name: /^(Change note|Wijzigingsnotitie)/ })
			.fill('Eerste versie')
		await expect(confirm).toBeEnabled()
		await confirm.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(async () => isDraft(type.id), { timeout: 30_000 })
			.toBe(false)

		// Available for new cases: the New case dialog offers it.
		await page.goto('/apps/dossiq/cases', { timeout: 60_000 })
		await dismissSupportDialog(page)
		await page
			.getByRole('button', { name: /^(New case|Nieuwe zaak)$/i })
			.first()
			.click()
		const create = page.getByRole('dialog')
		await expect(create).toBeVisible({ timeout: 15_000 })
		const picker = create.getByRole('combobox', { name: /case ?type|zaaktype/i })
		await expect(picker).toBeVisible({ timeout: 15_000 })
		await picker.fill(RUN_PREFIX)
		await expect(
			page.getByRole('option').filter({ hasText: type.title }),
		).toHaveCount(1, { timeout: 20_000 })

		// The case type list files it under Published now, and no longer under Draft.
		await page.goto('/apps/dossiq/settings/case-types', { timeout: 60_000 })
		await dismissSupportDialog(page)
		const search = page
			.getByPlaceholder(
				/^(Search in this list|Zoeken in deze lijst|Search a case type|Zoek een zaaktype)/,
			)
			.first()
		const row = page.getByTestId('cn-object-row').filter({ hasText: type.title })
		await page
			.getByRole('button', { name: /^(Published|Gepubliceerd)\s*\d+/ })
			.first()
			.click()
		await search.fill(type.title)
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await page
			.getByRole('button', { name: /^(Draft|Concept)\s*\d+/ })
			.first()
			.click()
		await expect(row).toHaveCount(0, { timeout: 30_000 })
	})
	// @e2e admin-settings::publish-incomplete-case-type-missing-required-general-fields
	// @e2e case-types::ct-16a-publish-incomplete-case-type
	// @e2e admin-settings::publish-incomplete-case-type-missing-required-general-fields
	test('a draft with a title and a deadline but no purpose, trigger or subject is refused: the dialog lists each missing field, and the type stays a draft', async ({
		page,
	}) => {
		const type = await draft(
			'Onvolledig',
			[
				{ name: 'Ontvangen', final: false },
				{ name: 'Afgerond', final: true },
			],
			['purpose', 'trigger', 'subject'],
		)
		const dialog = await openPublish(page, type.id)

		const findings = dialog.getByTestId('case-type-publish-findings')
		await expect(findings).toBeVisible({ timeout: 20_000 })
		// Every missing field is named, each on its own line.
		for (const phrase of ['a purpose', 'a trigger', 'a subject']) {
			await expect(
				findings
					.getByRole('listitem')
					.filter({ hasText: `Give the case type ${phrase}.` }),
			).toHaveCount(1)
		}
		// What it does have is not asked for, and its statuses are in order.
		for (const phrase of [
			'a title',
			'a processing deadline',
			'an origin',
			'a confidentiality level',
			'a responsible unit',
		]) {
			await expect(
				findings
					.getByRole('listitem')
					.filter({ hasText: `Give the case type ${phrase}.` }),
			).toHaveCount(0)
		}
		await expect(
			findings.getByRole('listitem').filter({ hasText: /status/ }),
		).toHaveCount(0)
		await expect(page.getByTestId('case-type-publish-confirm')).toHaveCount(0)

		await page.getByTestId('case-type-publish-cancel').click()
		await expect(dialog).toBeHidden()
		expect(await isDraft(type.id)).toBe(true)
	})
})
