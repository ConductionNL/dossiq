/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-LIFE-12 from the page a handler uses: a case closes before its phases
 * are complete, through the one lifecycle menu, and a preset outcome still
 * records a reason.
 *
 * lifecycle-acts-on-the-case.spec.ts names these scenarios too, but it posts
 * the acts to the API. What the requirement promises a handler is that the
 * CLOSE FORM does it: Finish in the menu, a result picked from the case type,
 * a reason (typed, or preset by a result template), and the case lands on its
 * terminal status with the phases it never reached written down.
 *
 * The case type is seeded with five statuses so "phase two of five" is
 * literal: closing from phase two skips phases three and four, and the
 * terminal status is not a skipped phase.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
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
	clickHeaderAction,
	dismissSupportDialog,
	PAGE_LOAD,
} from './helpers/nav.ts'

let token = ''
let machine: Awaited<ReturnType<typeof seedStateMachine>>
let resultNotAdmissible = ''
const cases: Record<string, string> = {}

const ADVICE = `${RUN_PREFIX} Advies`
const DECISION = `${RUN_PREFIX} Besluitvorming`
const TEMPLATE_BODY =
	'Uw aanvraag is niet-ontvankelijk verklaard, omdat de gevraagde stukken niet binnen de hersteltermijn zijn aangevuld.'

/**
 * A list property as the API answers it: an array now, a JSON string on older
 * OpenRegister builds.
 *
 * @param value The property as read.
 * @return The list.
 */
function listField(value: unknown): any[] {
	if (Array.isArray(value) === true) {
		return value as any[]
	}
	return JSON.parse(String(value ?? '[]'))
}

/**
 * Open a case and choose Finish in its lifecycle menu.
 *
 * @param page   The page under test.
 * @param caseId The case id.
 */
async function openFinish(page: Page, caseId: string) {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
	await expect(page.getByTestId('case-acts-list')).toBeVisible({ timeout: 25_000 })
	const finish = caseActOption(page, 'finish')
	await expect(finish).toBeEnabled({ timeout: 25_000 })
	await finish.click()
}

/**
 * Pick a result type in the open close form.
 *
 * @param page The page with the form open.
 * @param name The end of the result type's name.
 */
async function pickResult(page: Page, name: string) {
	const picker = page.getByTestId('case-act-result-picker')
	await expect(picker).toBeVisible({ timeout: 15_000 })
	await picker.locator('input, .vs__dropdown-toggle').first().click()
	await page.locator('[role="option"]').filter({ hasText: name }).first().click()
}

/**
 * The reason field of the close form.
 *
 * @param page The page with the form open.
 * @return The textarea.
 */
function reasonField(page: Page) {
	return page.locator(
		'textarea[data-testid="case-act-reason-input"], [data-testid="case-act-reason-input"] textarea',
	)
}

/**
 * Confirm the open act and wait for the dialog to close.
 *
 * @param page The page with the form open.
 */
async function confirmAct(page: Page) {
	const confirm = page.getByTestId('case-acts-confirm')
	await expect(confirm).toBeEnabled({ timeout: 15_000 })
	await confirm.click()
	await expect(page.getByTestId('case-acts-dialog')).toHaveCount(0, {
		timeout: 30_000,
	})
}

/**
 * After a reload, the case page's timeline marks the terminal status current.
 *
 * @param page   The page under test.
 * @param caseId The case id.
 */
async function expectClosedOnThePage(page: Page, caseId: string) {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const widget = page.getByTestId('cn-stages-widget')
	await expect(widget).toBeVisible({ timeout: 30_000 })
	await expect(widget.locator('[aria-current="step"]')).toContainText(
		'Afgehandeld',
		{ timeout: 25_000 },
	)
}

test.describe('closing a case early from the lifecycle menu', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ request }) => {
		token = await getRequestToken(request)
		machine = await seedStateMachine(request, token)

		// Five phases: Ontvangen 1, In behandeling 2, Advies 3, Besluitvorming 4,
		// Afgehandeld 5 (terminal).
		await updateObject(request, token, 'statusType', machine.statusDone, {
			order: 5,
		})
		await createObject(request, token, 'statusType', {
			name: ADVICE,
			caseType: machine.caseTypeId,
			order: 3,
			isFinal: false,
		})
		await createObject(request, token, 'statusType', {
			name: DECISION,
			caseType: machine.caseTypeId,
			order: 4,
			isFinal: false,
		})

		resultNotAdmissible = objectId(
			await createObject(request, token, 'resultType', {
				name: `${RUN_PREFIX} Niet-ontvankelijk`,
				caseType: machine.caseTypeId,
			}),
		)
		await createObject(request, token, 'resultType', {
			name: `${RUN_PREFIX} Verleend`,
			caseType: machine.caseTypeId,
		})
		await createObject(request, token, 'contentTemplate', {
			name: `${RUN_PREFIX} Standaard niet-ontvankelijk`,
			kind: 'result',
			caseTypes: [machine.caseTypeId],
			body: TEMPLATE_BODY,
			presets: { body: TEMPLATE_BODY },
		})

		for (const key of ['early', 'preset', 'incomplete', 'noResult']) {
			// Created in the initial state, then moved: OpenRegister refuses a
			// create that sets any other state (422).
			const seeded = await seedCase(request, token, {
				title: `${RUN_PREFIX} ${key}`,
				caseType: machine.caseTypeId,
				description: 'Seeded for the early-close e2e.',
			})
			cases[key] = objectId(seeded)
			await updateObject(request, token, 'case', cases[key], {
				status: machine.statusInProgress,
			})
		}

		// A phone intake kept without the applicant's address (REQ-LIFE-13).
		// The case type declares the field, so naming it as missing is allowed.
		await createObject(request, token, 'propertyDefinition', {
			name: 'applicantAddress',
			definition: 'Adres van de aanvrager',
			caseType: machine.caseTypeId,
			format: 'text',
		})
		const marked = await request.post(
			`/index.php/apps/dossiq/api/case/${cases.incomplete}/incompleteness`,
			{
				headers: {
					'Content-Type': 'application/json',
					requesttoken: token,
					'OCS-APIRequest': 'true',
				},
				data: { fields: ['applicantAddress'] },
			},
		)
		expect(marked.status(), await marked.text()).toBe(200)
	})

	test.afterAll(async ({ request }) => {
		await cleanupRunObjects(request, token)
	})

	// @e2e case-management::a-niet-ontvankelijkverklaring-arrives-in-phase-two
	test('a case in phase two of five closes as niet-ontvankelijk and records the phases it skipped', async ({
		page,
		request,
	}) => {
		await openFinish(page, cases.early)
		await pickResult(page, 'Niet-ontvankelijk')
		await reasonField(page).fill(
			'Aanvulling niet binnen de hersteltermijn ontvangen.',
		)
		await confirmAct(page)

		await expectClosedOnThePage(page, cases.early)

		const closed = await showObject(request, 'case', cases.early)
		expect(closed.status, 'the case lands on its terminal status').toBe(
			machine.statusDone,
		)
		expect(closed.isFinalStatus).toBe(true)
		expect(closed.endingAct).toBe('finish')
		// `result` names the result record the close wrote; that record names
		// the result type the handler picked.
		const result = await showObject(
			request,
			'result',
			String(closed.result ?? ''),
		)
		expect(
			String(result.resultType ?? ''),
			'it closes with the result that was picked',
		).toBe(resultNotAdmissible)
		// Phases three and four were never reached; the terminal status is
		// where it landed, not a skipped phase.
		expect(listField(closed.skippedPhases)).toEqual([ADVICE, DECISION])
	})

	// @e2e case-management::a-preset-outcome-still-records-a-reason
	test('a result template presets the close, and its text is recorded as the reason', async ({
		page,
		request,
	}) => {
		await openFinish(page, cases.preset)
		await pickResult(page, 'Niet-ontvankelijk')

		const picker = page.getByTestId('template-picker')
		await expect(picker).toBeVisible({ timeout: 15_000 })
		await picker.click()
		await page
			.locator('[role="option"]')
			.filter({ hasText: 'Standaard niet-ontvankelijk'.slice(-10) })
			.first()
			.click()
		await expect(reasonField(page)).toHaveValue(TEMPLATE_BODY)

		// Nothing typed: the preset is the whole close.
		await confirmAct(page)

		await expectClosedOnThePage(page, cases.preset)

		const closed = await showObject(request, 'case', cases.preset)
		const result = await showObject(
			request,
			'result',
			String(closed.result ?? ''),
		)
		expect(
			String(result.resultType ?? ''),
			'it closes with the preset outcome',
		).toBe(resultNotAdmissible)
		const entry = listField(closed.activity)
			.reverse()
			.find((row: Record<string, unknown>) => row.type === 'finish')
		expect(entry?.reason, 'the preset outcome is recorded as the reason').toBe(
			TEMPLATE_BODY,
		)
	})

	// @e2e case-management::an-act-that-needs-the-field-is-refused
	// The case sits in phase two of five, so this Finish is an early close:
	// the incompleteness guard still runs and refuses it in its own words.
	// @e2e case-management::the-guards-still-run
	test('finishing an incomplete case is refused in the close form, naming the missing field', async ({
		page,
		request,
	}) => {
		await openFinish(page, cases.incomplete)
		await pickResult(page, 'Verleend')
		await reasonField(page).fill('Besluit verzonden.')
		const confirm = page.getByTestId('case-acts-confirm')
		await expect(confirm).toBeEnabled({ timeout: 15_000 })
		await confirm.click()

		// THEN refused, on screen, naming the address; the form stays open.
		const refusal = page.getByTestId('case-act-error')
		await expect(refusal).toBeVisible({ timeout: 25_000 })
		await expect(refusal).toContainText('applicantAddress')
		await expect(page.getByTestId('case-acts-dialog')).toBeVisible()

		// And nothing ended.
		const after = await showObject(request, 'case', cases.incomplete)
		expect(String(after.endingAct ?? '')).toBe('')
		expect(after.isFinalStatus).not.toBe(true)
	})

	/**
	 * The close form will not post a finish that names no result: with the
	 * reason written, Finish stays off while Result is empty, picking a result
	 * is what turns it on. The
	 * engine refuses the same close ("Pick a result before closing this
	 * case.", result_type_required), but the form never lets it get that far.
	 */
	// @e2e case-management::finishing-without-a-result-is-refused
	test('finishing without a result is refused: Finish stays off until a result is picked, and the case stays open', async ({
		page,
		request,
	}) => {
		await openFinish(page, cases.noResult)
		await reasonField(page).fill('Afgehandeld.')

		const confirm = page.getByTestId('case-acts-confirm')
		const picker = page.getByTestId('case-act-result-picker')
		// THEN refused: with everything else filled, the form cannot be sent ...
		await expect(picker).toBeVisible({ timeout: 15_000 })
		await expect(picker.locator('input')).toHaveValue('')
		await expect(confirm).toBeDisabled()
		// ... and what is missing is the result: picking one is all it takes.
		await expect(picker.getByText('Result', { exact: true })).toBeVisible()
		await pickResult(page, 'Verleend')
		await expect(confirm).toBeEnabled({ timeout: 15_000 })

		// Nothing ended.
		await page
			.getByTestId('case-acts-dialog')
			.getByRole('button', { name: 'Cancel' })
			.click()
		await expect(page.getByTestId('case-acts-dialog')).toHaveCount(0, {
			timeout: 15_000,
		})
		const after = await showObject(request, 'case', cases.noResult)
		expect(String(after.endingAct ?? '')).toBe('')
		expect(after.isFinalStatus).not.toBe(true)
		expect(after.status).toBe(machine.statusInProgress)
	})
})
