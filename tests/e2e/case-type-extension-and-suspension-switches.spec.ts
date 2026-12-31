/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Extension and suspension, switched on and off on the case type page
 * (case-types CT-06a, CT-06c, CT-06d, CT-06e).
 *
 * The specs for the case page (case-term-extension-and-suspension-limits)
 * seed the case type's flags through the API and look at the case. This one
 * starts where REQ-CT-06 starts: an administrator on the case type's page
 * changes Extension allowed, Extension period, Maximum number of extensions
 * and Suspension allowed in the Terms card, each edited in place and saved on
 * its own. Each test reads the stored case type back and then opens a case of
 * that type, because the THEN of every scenario is what a handler may do with
 * the case, not what the card says.
 *
 * - CT-06a: Extension allowed on, Extension period P28D, one extension: the
 *   case's Extend act is offered, moves the planned end date by 28 days, and
 *   a second extension is refused with its reason.
 * - CT-14g: Extension allowed switched on with no period saves; extending a
 *   case of it is refused with the case type's reason and moves nothing.
 * - CT-06c: Extension allowed switched off: the case's Extend act is greyed
 *   out with the case type's reason and the end date stays where it was.
 *   Not built: the scenario's first THEN, that the Extension period field is
 *   hidden or disabled while extension is off. The Terms card keeps it
 *   editable; this test does not claim it.
 * - CT-06d: Suspension allowed switched on: the case's Suspend act is offered
 *   and suspending stores the suspension on the case.
 * - CT-06e: Suspension allowed switched off: the case's Suspend act is greyed
 *   out with the case type's reason and nothing is suspended.
 *
 * Hermetic: every object carries the run prefix and is removed afterwards.
 * The planned end date is a Wednesday off the fixed-date public holidays, so
 * the Algemene termijnenwet shift cannot move the expected date.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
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
import {
	caseActOption,
	caseActReason,
	clickHeaderAction,
	dismissSupportDialog,
	PAGE_LOAD,
} from './helpers/nav.ts'

/** A day in milliseconds. */
const DAY = 24 * 60 * 60 * 1000

/** Fixed-date Dutch public holidays (month-day) a Wednesday can fall on. */
const FIXED_HOLIDAYS = ['01-01', '04-27', '05-05', '12-25', '12-26']

let api: APIRequestContext
let token = ''
let startEnd = ''

/**
 * A `YYYY-MM-DD` date in UTC.
 *
 * @param ms Milliseconds since the epoch.
 * @return The date.
 */
function iso(ms: number): string {
	return new Date(ms).toISOString().slice(0, 10)
}

/**
 * The first Wednesday at least 40 days ahead whose date and whose date 28 days
 * later are both off the fixed-date holidays.
 *
 * @return The date.
 */
function quietWednesday(): string {
	let t =
		Date.UTC(
			new Date().getUTCFullYear(),
			new Date().getUTCMonth(),
			new Date().getUTCDate(),
		)
		+ 40 * DAY
	while (
		new Date(t).getUTCDay() !== 3
		|| FIXED_HOLIDAYS.includes(iso(t).slice(5))
		|| FIXED_HOLIDAYS.includes(iso(t + 28 * DAY).slice(5))
	) {
		t += DAY
	}
	return iso(t)
}

/**
 * A throwaway case type with the given terms and one case of it, in progress.
 *
 * @param terms The case type's extension and suspension fields.
 * @return The case type and the case.
 */
async function seedTypeAndCase(
	terms: Record<string, unknown>,
): Promise<{ caseTypeId: string; caseId: string }> {
	const machine = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', machine.caseTypeId, terms)
	const created = await seedCase(api, token, {
		title: `${RUN_PREFIX} Termijnschakelaars`,
		caseType: machine.caseTypeId,
		description:
			'Seeded for the case type extension and suspension switches e2e.',
	})
	const caseId = objectId(created)
	await updateObject(api, token, 'case', caseId, {
		status: machine.statusInProgress,
		plannedEndDate: startEnd,
	})

	return { caseTypeId: machine.caseTypeId, caseId }
}

/**
 * Open a case type's page on the Terms card.
 *
 * @param page       The page.
 * @param caseTypeId The case type.
 * @return The Terms card.
 */
async function openTerms(page: Page, caseTypeId: string): Promise<Locator> {
	await page.goto(
		`/index.php/apps/${REGISTER}/settings/case-types/${caseTypeId}`,
		PAGE_LOAD,
	)
	await dismissSupportDialog(page)
	const card = page
		.locator('.cn-widget-wrapper')
		.filter({
			has: page.locator('h2.cn-widget-wrapper__title', {
				hasText: /^(Terms|Termijnen)$/,
			}),
		})
		.first()
	await expect(card).toBeVisible({ timeout: 30_000 })
	// The card shows its first fields; the rest are behind "Show all".
	const all = card.getByRole('button', {
		name: /^(Show all|Alle).*(fields|velden)/,
	})
	if (await all.isVisible().catch(() => false)) {
		await all.click()
	}

	return card
}

/**
 * The value button of one field of the Terms card.
 *
 * @param card  The Terms card.
 * @param field The field key.
 * @return The value button.
 */
function value(card: Locator, field: string): Locator {
	return card.locator(`[id$="-${field}-value"]`)
}

/**
 * Flip a boolean field of the Terms card and wait for the case type to be saved.
 *
 * @param page       The page.
 * @param card       The Terms card.
 * @param field      The field key.
 * @param caseTypeId The case type.
 * @param to         The value it must end on.
 */
async function flip(
	page: Page,
	card: Locator,
	field: string,
	caseTypeId: string,
	to: boolean,
): Promise<void> {
	await value(card, field).click()
	const cell = card
		.locator('.cn-object-data-widget__cell')
		.filter({ has: page.locator('.cn-object-data-widget__editor') })
	const saved = page.waitForResponse(
		(response) =>
			['PATCH', 'PUT'].includes(response.request().method())
			&& response.url().includes(caseTypeId),
		{ timeout: 30_000 },
	)
	await cell.locator('.checkbox-radio-switch__content').click()
	const save = cell.getByRole('button', { name: /^(Save|Opslaan)$/ })
	if (await save.isVisible().catch(() => false)) {
		await save.click()
	}
	expect((await saved).ok(), `${field} is saved`).toBe(true)
	await expect(value(card, field)).toHaveText(
		to ? /^\s*(Yes|Ja)\s*$/ : /^\s*(No|Nee)\s*$/,
		{ timeout: 20_000 },
	)
}

/**
 * Type a text field of the Terms card and save it.
 *
 * @param page       The page.
 * @param card       The Terms card.
 * @param field      The field key.
 * @param label      The field's label, which names its input.
 * @param text       What to type.
 * @param caseTypeId The case type.
 */
async function type(
	page: Page,
	card: Locator,
	field: string,
	label: RegExp,
	text: string,
	caseTypeId: string,
): Promise<void> {
	await value(card, field).click()
	const input = card
		.getByRole('textbox', { name: label })
		.or(card.getByRole('spinbutton', { name: label }))
		.first()
	await expect(input).toBeVisible({ timeout: 15_000 })
	await input.fill(text)
	const cell = input.locator(
		'xpath=ancestor::*[contains(@class, "cn-object-data-widget__cell")][1]',
	)
	const saved = page.waitForResponse(
		(response) =>
			['PATCH', 'PUT'].includes(response.request().method())
			&& response.url().includes(caseTypeId),
		{ timeout: 30_000 },
	)
	await cell.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
	expect((await saved).ok(), `${field} is saved`).toBe(true)
	await expect(value(card, field)).toContainText(/\d/, { timeout: 20_000 })
}

/**
 * Open a case and its lifecycle menu.
 *
 * @param page The page.
 * @param id   The case.
 */
async function openMenu(page: Page, id: string): Promise<void> {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
	await expect(page.getByTestId('case-acts-list')).toBeVisible({ timeout: 25_000 })
}

/**
 * Pick an act in the open lifecycle menu, give a reason and confirm it.
 *
 * @param page   The page.
 * @param act    The act, `extend` or `suspend`.
 * @param reason The reason to type.
 */
async function perform(page: Page, act: string, reason: string): Promise<void> {
	await expect(caseActOption(page, act)).toBeEnabled()
	await caseActReason(page, act).click()
	const dialog = page.getByTestId('case-acts-dialog')
	await dialog.getByTestId('case-act-reason-input').fill(reason)
	await page.getByTestId('case-acts-confirm').click()
	await expect(dialog).toHaveCount(0, { timeout: 25_000 })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	startEnd = quietWednesday()
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CT-06: extension and suspension switched on the case type page', () => {
	test.setTimeout(300_000)

	// @e2e case-types::ct-06a-enable-extension-with-period
	test('switching extension on with a 28-day period lets a case be extended by 28 days, once', async ({
		page,
	}) => {
		const { caseTypeId, caseId } = await seedTypeAndCase({
			extensionAllowed: false,
			suspensionAllowed: false,
		})

		const card = await openTerms(page, caseTypeId)
		await flip(page, card, 'extensionAllowed', caseTypeId, true)
		await type(
			page,
			card,
			'extensionPeriod',
			/^(Extension period|Verlengingstermijn)$/,
			'P28D',
			caseTypeId,
		)
		await type(
			page,
			card,
			'maxExtensions',
			/^(Maximum number of extensions|Maximaal aantal verlengingen)$/,
			'1',
			caseTypeId,
		)

		const stored = await showObject(api, 'caseType', caseTypeId)
		expect(stored.extensionAllowed).toBe(true)
		expect(stored.extensionPeriod).toBe('P28D')
		expect(Number(stored.maxExtensions)).toBe(1)

		await openMenu(page, caseId)
		await perform(page, 'extend', `${RUN_PREFIX} wachten op advies`)
		const expected = iso(Date.parse(`${startEnd}T00:00:00Z`) + 28 * DAY)
		await expect
			.poll(
				async () =>
					String(
						(await showObject(api, 'case', caseId)).plannedEndDate ?? '',
					).slice(0, 10),
				{
					timeout: 25_000,
					message: `the end date moves from ${startEnd} by 28 days`,
				},
			)
			.toBe(expected)

		// One extension: the second is offered greyed out, with its reason.
		await openMenu(page, caseId)
		await expect(caseActOption(page, 'extend')).toBeDisabled()
		await expect(caseActReason(page, 'extend')).toContainText(
			/already extended as often as its case type allows|al zo vaak verlengd/i,
		)
	})

	// @e2e case-types::ct-14g-extension-period-checked-where-it-is-used
	test('extension switched on without a period saves, and extending a case of it is refused where it is used', async ({
		page,
	}) => {
		const { caseTypeId, caseId } = await seedTypeAndCase({
			extensionAllowed: false,
			suspensionAllowed: false,
		})

		// The switch saves on its own: no period is asked for at the save.
		const card = await openTerms(page, caseTypeId)
		await flip(page, card, 'extensionAllowed', caseTypeId, true)
		const stored = await showObject(api, 'caseType', caseTypeId)
		expect(stored.extensionAllowed).toBe(true)
		expect(String(stored.extensionPeriod ?? '')).toBe('')

		// Extend is offered, and the server refuses it with the case type's
		// reason in words; the end date stays where it was.
		await openMenu(page, caseId)
		await expect(caseActOption(page, 'extend')).toBeEnabled()
		await caseActReason(page, 'extend').click()
		const dialog = page.getByTestId('case-acts-dialog')
		await dialog
			.getByTestId('case-act-reason-input')
			.fill(`${RUN_PREFIX} wachten op advies`)
		await page.getByTestId('case-acts-confirm').click()
		await expect(page.getByTestId('case-act-error')).toContainText(
			/This case type states no extension period\.|Dit zaaktype noemt geen verlengingstermijn/,
			{ timeout: 25_000 },
		)
		expect(
			String(
				(await showObject(api, 'case', caseId)).plannedEndDate ?? '',
			).slice(0, 10),
		).toBe(startEnd)
	})

	// @e2e case-types::ct-06c-disable-extension
	test('switching extension off greys out Extend on a case of that type and leaves its end date', async ({
		page,
	}) => {
		const { caseTypeId, caseId } = await seedTypeAndCase({
			extensionAllowed: true,
			extensionPeriod: 'P28D',
			suspensionAllowed: false,
		})

		const card = await openTerms(page, caseTypeId)
		await flip(page, card, 'extensionAllowed', caseTypeId, false)
		expect(
			(await showObject(api, 'caseType', caseTypeId)).extensionAllowed,
		).toBe(false)

		await openMenu(page, caseId)
		await expect(caseActOption(page, 'extend')).toBeDisabled()
		await expect(caseActReason(page, 'extend')).toContainText(
			/does not allow an extension|staat verlengen niet toe/i,
		)
		const after = await showObject(api, 'case', caseId)
		expect(String(after.plannedEndDate ?? '').slice(0, 10)).toBe(startEnd)
		expect(Number(after.extensionCount ?? 0)).toBe(0)
	})

	// @e2e case-types::ct-06d-enable-suspension-v1
	test('switching suspension on lets a handler suspend a case of that type', async ({
		page,
	}) => {
		const { caseTypeId, caseId } = await seedTypeAndCase({
			extensionAllowed: false,
			suspensionAllowed: false,
		})

		const card = await openTerms(page, caseTypeId)
		await flip(page, card, 'suspensionAllowed', caseTypeId, true)
		expect(
			(await showObject(api, 'caseType', caseTypeId)).suspensionAllowed,
		).toBe(true)

		await openMenu(page, caseId)
		await perform(
			page,
			'suspend',
			`${RUN_PREFIX} wachten op aanvullende gegevens`,
		)

		// Suspended: the menu now offers Resume and no second Suspend.
		await openMenu(page, caseId)
		await expect(caseActOption(page, 'resume')).toBeEnabled()
		await expect(caseActOption(page, 'suspend')).toBeDisabled()
	})

	// @e2e case-types::ct-06e-disable-suspension-v1
	test('switching suspension off greys out Suspend on a case of that type', async ({
		page,
	}) => {
		const { caseTypeId, caseId } = await seedTypeAndCase({
			extensionAllowed: false,
			suspensionAllowed: true,
		})

		const card = await openTerms(page, caseTypeId)
		await flip(page, card, 'suspensionAllowed', caseTypeId, false)
		expect(
			(await showObject(api, 'caseType', caseTypeId)).suspensionAllowed,
		).toBe(false)

		await openMenu(page, caseId)
		await expect(caseActOption(page, 'suspend')).toBeDisabled()
		await expect(caseActReason(page, 'suspend')).toContainText(
			/does not allow suspension|staat opschorten niet toe/i,
		)
		await expect(caseActOption(page, 'resume')).toBeDisabled()
	})
})
