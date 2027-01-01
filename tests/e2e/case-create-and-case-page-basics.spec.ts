/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-01, REQ-CM-07, REQ-CM-14, REQ-CM-19 and REQ-CM-20 in a browser.
 *
 * - The New case dialog offers only published case types, prefills the
 *   planned end date from the case type's processing deadline, and the case it
 *   creates opens with its own number, the first status and today's start date.
 * - The case page's Timeline ("Case progress") draws every status of the case
 *   type in order: passed ones completed, the current one marked as the step,
 *   later ones upcoming. A next status whose guard needs a field the case lacks
 *   is drawn disabled with the missing field named, and opens once the field
 *   is filled.
 * - Confidentiality offers all eight levels, least restrictive first, and an
 *   inline change is kept.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

// The case's own fields: 'Core case data' in the full structure profile,
// 'Case details' in the simple profile a fresh instance starts with
// (tests/e2e/helpers/case-panels.ts, CASE_PANELS.data).
const CASE_DATA_CARD = /^(Core case data|Case details)$/

let api: APIRequestContext
let token = ''
let sm: StateMachine
let draftTitle = ''

/** The eight levels, least restrictive first, as the form labels them. */
const LEVELS = [
	'Public',
	'Restricted public',
	'Internal',
	'Case confidential',
	'Confidential',
	'Classified confidential',
	'Secret',
	'Top secret',
]

/**
 * Today plus some days, as YYYY-MM-DD in the browser's local calendar.
 *
 * @param days Days to add.
 */
function isoInDays(days: number): string {
	const d = new Date()
	d.setDate(d.getDate() + days)
	const pad = (n: number): string => String(n).padStart(2, '0')
	return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

/**
 * Open the New case dialog from the page header and return its root.
 *
 * @param page The page.
 */
async function openDialog(page: Page): Promise<Locator> {
	await page.goto('/apps/dossiq/', PAGE_LOAD)
	await dismissSupportDialog(page)
	await page.getByTestId('cn-action-new-case').click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-testid-modal="cn-form-dialog"]') })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	return dialog
}

/**
 * Type this run's prefix into the case type picker and return the options.
 *
 * @param page   The page.
 * @param dialog The dialog root.
 */
async function searchCaseTypes(page: Page, dialog: Locator): Promise<Locator> {
	const combo = dialog.getByRole('combobox', { name: /Case type/ })
	await combo.click()
	await combo.pressSequentially(RUN_PREFIX, { delay: 30 })
	const options = page.getByRole('option')
	await expect(options.filter({ hasText: sm.caseTypeTitle })).toBeVisible({
		timeout: 20_000,
	})
	return options
}

/**
 * Open a case page and wait for its core data.
 *
 * @param page The page.
 * @param id   The case id.
 */
async function openCase(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/dossiq/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByText(CASE_DATA_CARD).first()).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * The value cell of a field in the case's core data.
 *
 * @param page  The page.
 * @param label The field label.
 */
function coreField(page: Page, label: string): Locator {
	return page.getByRole('button', { name: `Edit ${label}` })
}

/**
 * The Timeline's stages, in drawn order.
 *
 * @param page The page.
 */
function stages(page: Page): Locator {
	return page.getByRole('list', { name: 'Case progress' }).getByRole('listitem')
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', sm.caseTypeId, {
		processingDeadline: 'P56D',
	})
	draftTitle = `${RUN_PREFIX} Bezwaarschrift concept`
	await createObject(api, token, 'caseType', {
		title: draftTitle,
		identifier: `${RUN_PREFIX.toLowerCase()}-bezwaar-concept`,
		isDraft: true,
	})
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-01 / REQ-CM-20: creating a case from the New case dialog', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-01a-create-a-case-with-case-type-selection
	test("a case created from the dialog gets a number, the first status, today as start and the type's deadline", async ({
		page,
	}) => {
		const dialog = await openDialog(page)
		const options = await searchCaseTypes(page, dialog)
		await options.filter({ hasText: sm.caseTypeTitle }).click()

		// processingDeadline P56D prefills the planned end date to today + 56.
		const deadline = isoInDays(56)
		await expect(
			dialog.getByRole('textbox', { name: /Planned end date/ }),
		).toHaveValue(deadline)

		const title = `${RUN_PREFIX} Bouwvergunning Keizersgracht 100`
		await dialog
			.getByRole('textbox', { name: /^\s*Title\b/ })
			.first()
			.fill(title)
		await dialog.getByRole('button', { name: /^\s*Create case\s*$/ }).click()

		await page.waitForURL(/\/apps\/dossiq\/cases\/[0-9a-f-]{36}/, {
			timeout: 30_000,
		})
		const id = page.url().match(/cases\/([0-9a-f-]{36})/)![1]
		trackCreatedObject('case', id)

		await expect(page.getByText(CASE_DATA_CARD).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			page.getByRole('heading', { name: title }).first(),
		).toBeVisible()
		// The case starts in the first status of its type.
		await expect(
			page
				.getByRole('list', { name: 'Case progress' })
				.locator('[aria-current="step"]'),
		).toContainText(`${RUN_PREFIX} Ontvangen`)

		const stored = await showObject(api, 'case', id)
		expect(stored.identifier).toMatch(/^\d{4}-\d{3,}$/)
		expect(stored.identifier.startsWith(String(new Date().getFullYear()))).toBe(
			true,
		)
		expect(String(stored.startDate).slice(0, 10)).toBe(isoInDays(0))
		expect(String(stored.plannedEndDate).slice(0, 10)).toBe(deadline)
		expect(stored.status).toBe(sm.statusReceived)
		// ...and the page shows that number and the 56 days left.
		await expect(page.getByText(stored.identifier).first()).toBeVisible()
		await expect(page.getByText(/5[56] days left/).first()).toBeVisible()
	})

	// @e2e case-management::cm-01d-cannot-create-case-with-draft-case-type
	// @e2e case-management::cm-20c-case-type-must-be-published
	test('a draft case type is not offered, so no case can be created with it', async ({
		page,
	}) => {
		const dialog = await openDialog(page)
		const options = await searchCaseTypes(page, dialog)
		// Both titles carry the run prefix the picker was searched for: the
		// published one is listed, the draft is not.
		await expect(options.filter({ hasText: sm.caseTypeTitle })).toHaveCount(1)
		await expect(options.filter({ hasText: draftTitle })).toHaveCount(0)
		// Searching for the draft by its own name finds nothing to pick either.
		const combo = dialog.getByRole('combobox', { name: /Case type/ })
		await combo.fill('')
		await combo.pressSequentially('Bezwaarschrift concept', { delay: 30 })
		await page.waitForTimeout(1_500)
		await expect(
			page.getByRole('option').filter({ hasText: draftTitle }),
		).toHaveCount(0)
		await expect(
			dialog.getByRole('button', { name: /^\s*Create case\s*$/ }),
		).toBeDisabled()
	})
})

test.describe('REQ-CM-07 / REQ-CM-14: the status timeline on the case page', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-07a-status-timeline-with-current-status
	test('every status is drawn in order: passed completed, current marked, later upcoming', async ({
		page,
	}) => {
		const c = await seedCase(api, token, {
			title: `${RUN_PREFIX} Tijdlijn lopend`,
			caseType: sm.caseTypeId,
			status: sm.statusInProgress,
		})
		await openCase(page, objectId(c))
		const s = stages(page)
		await expect(s).toHaveCount(3)
		await expect(s.nth(0)).toContainText(`${RUN_PREFIX} Ontvangen`)
		await expect(s.nth(1)).toContainText(`${RUN_PREFIX} In behandeling`)
		await expect(s.nth(2)).toContainText(`${RUN_PREFIX} Afgehandeld`)
		await expect(s.nth(0)).toHaveClass(/stage--completed/)
		await expect(s.nth(1)).toHaveClass(/stage--current/)
		await expect(s.nth(1)).toHaveAttribute('aria-current', 'step')
		await expect(s.nth(2)).toHaveClass(/stage--upcoming/)
		await expect(s.nth(0)).not.toHaveAttribute('aria-current', 'step')
		await expect(s.nth(2)).not.toHaveAttribute('aria-current', 'step')
	})

	// @e2e case-management::cm-07c-status-timeline-at-final-status
	test('at the final status no stage is still upcoming', async ({ page }) => {
		const c = await seedCase(api, token, {
			title: `${RUN_PREFIX} Tijdlijn afgerond`,
			caseType: sm.caseTypeId,
			description: 'Afgehandeld met besluit',
			status: sm.statusDone,
		})
		await openCase(page, objectId(c))
		const s = stages(page)
		await expect(s).toHaveCount(3)
		await expect(s.nth(0)).toHaveClass(/stage--completed/)
		await expect(s.nth(1)).toHaveClass(/stage--completed/)
		await expect(s.nth(2)).toContainText(`${RUN_PREFIX} Afgehandeld`)
		await expect(s.nth(2)).not.toHaveClass(/stage--upcoming/)
		await expect(
			page
				.getByRole('list', { name: 'Case progress' })
				.locator('.cn-timeline-stages__stage--upcoming'),
		).toHaveCount(0)
	})

	// @e2e case-management::cm-14c-status-change-blocked-by-required-properties-v1
	test('a next status that needs a missing field is refused and names the field until it is filled', async ({
		page,
	}) => {
		const c = await seedCase(api, token, {
			title: `${RUN_PREFIX} Tijdlijn geblokkeerd`,
			caseType: sm.caseTypeId,
			status: sm.statusInProgress,
		})
		await openCase(page, objectId(c))
		const next = stages(page).nth(2)
		await expect(next).toHaveAttribute('aria-disabled', 'true')
		await expect(next).toHaveClass(/stage--blocked/)
		await expect(next).toContainText('Required field missing: description')
		// Clicking it changes nothing.
		await next.click({ force: true })
		await page.waitForTimeout(1_000)
		expect((await showObject(api, 'case', objectId(c))).status).toBe(
			sm.statusInProgress,
		)

		// Fill the field the guard asks for, and the stage opens.
		await coreField(page, 'Description').click()
		const box = page.getByRole('textbox', { name: /^Description/ }).last()
		await box.fill('Kadastraal nummer ASD04-K-1234 aangeleverd')
		await page.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(
			page.getByText('Kadastraal nummer ASD04-K-1234 aangeleverd').first(),
		).toBeVisible({ timeout: 20_000 })
		await expect
			.poll(
				async () => (await showObject(api, 'case', objectId(c))).description,
				{ timeout: 20_000 },
			)
			.toBe('Kadastraal nummer ASD04-K-1234 aangeleverd')
		await openCase(page, objectId(c))
		await expect(stages(page).nth(2)).not.toHaveClass(/stage--blocked/, {
			timeout: 20_000,
		})
		await expect(stages(page).nth(2)).not.toContainText('Required field missing')
	})
})

test.describe('REQ-CM-19: confidentiality on the case page', () => {
	test.setTimeout(180_000)

	/**
	 * Open the inline Confidentiality editor and its option list.
	 *
	 * @param page The page.
	 */
	async function openConfidentiality(page: Page): Promise<Locator> {
		await coreField(page, 'Confidentiality').click()
		const combo = page.getByRole('combobox', { name: 'Confidentiality' })
		await combo.click()
		return page.getByRole('option')
	}

	// @e2e case-management::cm-19a-inherit-confidentiality-from-case-type
	test("a case created without a level takes its case type's level", async ({
		page,
	}) => {
		const typeTitle = `${RUN_PREFIX} Vertrouwelijk type`
		const type = await createObject(api, token, 'caseType', {
			title: typeTitle,
			identifier: `${RUN_PREFIX.toLowerCase()}-vertrouwelijk`,
			isDraft: false,
			confidentiality: 'vertrouwelijk',
		})
		await updateObject(api, token, 'caseType', objectId(type), {
			initialStatus: sm.statusReceived,
		})

		const dialog = await openDialog(page)
		const combo = dialog.getByRole('combobox', { name: /Case type/ })
		await combo.click()
		await combo.pressSequentially(typeTitle, { delay: 30 })
		await page.getByRole('option').filter({ hasText: typeTitle }).click()

		const title = `${RUN_PREFIX} Vertrouwelijkheid overgenomen`
		await dialog
			.getByRole('textbox', { name: /^\s*Title\b/ })
			.first()
			.fill(title)
		await dialog.getByRole('button', { name: /^\s*Create case\s*$/ }).click()

		await page.waitForURL(/\/apps\/dossiq\/cases\/[0-9a-f-]{36}/, {
			timeout: 30_000,
		})
		const id = page.url().match(/cases\/([0-9a-f-]{36})/)![1]
		trackCreatedObject('case', id)

		await expect(page.getByText(CASE_DATA_CARD).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(coreField(page, 'Confidentiality')).toContainText(
			'Confidential',
		)
		expect((await showObject(api, 'case', id)).confidentiality).toBe(
			'vertrouwelijk',
		)
	})

	// @e2e case-management::cm-19c-confidentiality-level-options
	test('all eight levels are offered, least restrictive first', async ({
		page,
	}) => {
		const dialog = await openDialog(page)
		await dialog.getByRole('combobox', { name: /^Confidentiality/ }).click()
		const options = page.getByRole('option')
		await expect(options).toHaveCount(8)
		const texts = (await options.allInnerTexts()).map((t) =>
			t.replace(/\s+/g, ' ').trim(),
		)
		expect(texts).toEqual(LEVELS)
	})

	// @e2e case-management::cm-19b-override-confidentiality-on-case
	test('a handler raises the level inline and it is kept', async ({ page }) => {
		const c = await seedCase(api, token, {
			title: `${RUN_PREFIX} Vertrouwelijkheid wijzigen`,
			caseType: sm.caseTypeId,
			confidentiality: 'intern',
		})
		const id = objectId(c)
		await openCase(page, id)
		await openConfidentiality(page)
		// The inline editor lists the stored codes (see the NOTE in the PR):
		// `vertrouwelijk` is Confidential.
		await page
			.getByRole('option')
			.filter({ hasText: /^\s*vertrou\s*welijk\s*$/ })
			.click()
		// Picking a value saves it; there is no separate Save.

		await expect
			.poll(async () => (await showObject(api, 'case', id)).confidentiality, {
				timeout: 20_000,
			})
			.toBe('vertrouwelijk')

		await openCase(page, id)
		await expect(
			page.getByText('Confidentiality', { exact: true }).first(),
		).toBeVisible()
		await expect(
			page.getByText('Confidential', { exact: true }).first(),
		).toBeVisible()
		const after = await listObjects(api, 'case', {
			title: `${RUN_PREFIX} Vertrouwelijkheid wijzigen`,
		})
		expect(after.map((o) => o.confidentiality)).toEqual(['vertrouwelijk'])
	})
})
