/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Four clocks on one case, each apart, against a running instance.
 *
 * Every case below is a seam no unit test reaches. The unit suites drive the
 * services against mocked stores and prove the arithmetic; only a live instance
 * shows that a case type's declaration reaches an OpenRegister schema that
 * actually carries the property, that the listener binds the clocks on create,
 * and that the case page renders the four of them apart.
 *
 * 🔴 THE PAIRS ARE THE POINT. Three of these cases assert TWO things that
 * disagree: a phase overdue while the case term is not, a case late against its
 * plan and on time against the Awb, and a request that failed to send with a
 * term that is still running. Asserting only the first half of any of them
 * passes on the collapsed single field this change replaces.
 *
 * ASSERT IDS, NOT LABELS. Nothing forces the language of the E2E instance, so
 * every browser locator is a `data-testid` and the only text asserted is text
 * this fixture seeded.
 *
 * WHAT IS NOT HERE. The chain split is unit-covered
 * (`ChainTermSplitTest`, `PhaseTermTest`) because it is arithmetic over day
 * counts with no surface of its own: a browser adds nothing to it and the
 * seeding of four phases with declared shares would be the whole test.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseSidebar } from './helpers/case-panels.ts'
import {
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import {
	clickHeaderAction,
	dismissSupportDialog,
	navToRoute,
	PAGE_LOAD,
	trackDossiqErrors,
} from './helpers/nav.ts'

/** dossiq's own term endpoints, addressed by case. */
const TERMS_BASE = '/index.php/apps/dossiq/api/cases'

/** How many days a seeded phase gets. */
const PHASE_DAYS = 14

/** The statutory lead time a seeded case type declares, in days. */
const STATUTORY_DAYS = 56

/** The service norm a seeded case type declares, in days. */
const PLANNED_DAYS = 30

/** The internal target a seeded case type declares, in days. */
const INTERNAL_DAYS = 20

/**
 * Seed a case type that declares all four clocks, and one phase inside it.
 *
 * @param api   Authenticated request context.
 * @param token CSRF request-token.
 * @param extra Extra case-type properties, for the fixed-date cases.
 */
async function seedDeclaringType(
	api: any,
	token: string,
	extra: Record<string, unknown> = {},
) {
	const suffix = Math.floor(Math.random() * 1e6)
	const caseType = await createObject(api, token, 'caseType', {
		title: `${RUN_PREFIX} Terms ${suffix}`,
		identifier: `${RUN_PREFIX.toLowerCase()}-terms-${suffix}`,
		description: 'Throwaway caseType for the four-clock e2e layer.',
		isDraft: false,
		processingDeadline: `P${STATUTORY_DAYS}D`,
		plannedLeadTime: PLANNED_DAYS,
		internalTargetDays: INTERNAL_DAYS,
		extensionAllowed: true,
		extensionPeriod: 'P42D',
		suspensionAllowed: true,
		maxSuspensionDays: 28,
		...extra,
	})
	const caseTypeId = objectId(caseType)

	// The statutory clock is bound from a deadlineDefinition keyed on the case
	// type SLUG; `processingDeadline` alone binds none ("no active
	// TermijnDefinitie for case type ..."). A fixed-date type binds its own
	// statutory term from `processingDeadlineDate` (REQ-TERM-064), so it gets
	// no definition.
	if (extra.processingDeadlineDate === undefined) {
		await createObject(api, token, 'deadlineDefinition', {
			caseType: `${RUN_PREFIX.toLowerCase()}-terms-${suffix}`,
			legalBasis: 'Awb 4:13',
			validFrom: '2026-01-01',
			standardDurationDays: STATUTORY_DAYS,
		})
	}

	const phase = await createObject(api, token, 'statusType', {
		name: `${RUN_PREFIX} Ontvankelijkheidstoets`,
		caseType: caseTypeId,
		order: 1,
		isFinal: false,
		phaseTermDays: PHASE_DAYS,
	})
	const phaseId = objectId(phase)
	const done = await createObject(api, token, 'statusType', {
		name: `${RUN_PREFIX} Afgehandeld`,
		caseType: caseTypeId,
		order: 2,
		isFinal: true,
	})

	// A case's status moves on OpenRegister's edges (dossiq#8543): a case type
	// with no active workflow template has no moves at all, and a case is born
	// in its type's initial status. So the phase is where a case starts, and
	// one active template names the phase and the way out of it.
	await updateObject(api, token, 'caseType', caseTypeId, { initialStatus: phaseId })
	await createObject(api, token, 'workflowTemplate', {
		title: `${RUN_PREFIX} Terms workflow ${suffix}`,
		caseType: caseTypeId,
		isActive: true,
		isDraft: false,
		version: 1,
		transitions: JSON.stringify([
			{ id: 't1', label: 'Afhandelen', fromStatus: phaseId, toStatus: objectId(done), guards: [] },
		]),
	})

	return { caseTypeId, phaseId }
}

/**
 * Read dossiq's term answer for one case.
 *
 * @param api    Authenticated request context.
 * @param caseId The case uuid.
 */
async function readTerms(api: any, caseId: string) {
	const response = await api.get(`${TERMS_BASE}/${caseId}/terms`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(response.ok(), 'the terms endpoint answers').toBeTruthy()
	return response.json()
}

/**
 * Open the case page and its Terms tab, and wait until the clocks are drawn.
 *
 * Terms is a tab of the case SIDEBAR (CaseTermsTab), which opens from the
 * header's More menu.
 *
 * @param page   The page.
 * @param caseId The case uuid.
 */
async function openTermsTab(page: Page, caseId: string) {
	await navToRoute(page, `/cases/${caseId}`)
	await (await openCaseSidebar(page))
		.getByRole('tab', { name: /^(Terms|Termijnen)$/i })
		.click()
	await expect(page.getByTestId('case-terms-tab')).toBeVisible(PAGE_LOAD)
	await expect(page.getByTestId('case-terms-progress')).toBeVisible(PAGE_LOAD)
}

/**
 * The end date one clock row shows, as the ISO date the panel prints.
 *
 * @param page The page.
 * @param kind The term kind.
 */
async function shownEndDate(page: Page, kind: string): Promise<string> {
	const cell = page.getByTestId(`case-terms-row-${kind}`).locator('td').nth(1)
	return (await cell.innerText()).trim()
}

/** An ISO date `days` calendar days from today. */
function isoInDays(days: number): string {
	return new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 10)
}

/** The hint a clock the applicant never sees carries, in either locale. */
const NOT_FOR_THE_APPLICANT = /Not shown to the applicant|Niet zichtbaar voor de aanvrager/

/** Dossiq's app config, through the provisioning API. */
const APP_CONFIG = '/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/dossiq'

/**
 * Set one of dossiq's app config keys, and answer what it was, so it can be put back.
 *
 * @param api   Authenticated (admin) request context.
 * @param token The request token.
 * @param key   The config key.
 * @param value The value to write, or null to delete the key.
 */
async function pinAppConfig(
	api: any,
	token: string,
	key: string,
	value: string | null,
): Promise<string | null> {
	const headers = { 'OCS-APIRequest': 'true', requesttoken: token }
	const read = await api.get(`${APP_CONFIG}/${key}?format=json`, { headers })
	const before = String((await read.json().catch(() => ({})))?.ocs?.data?.data ?? '')
	const written = value === null
		? await api.delete(`${APP_CONFIG}/${key}?format=json`, { headers })
		: await api.post(`${APP_CONFIG}/${key}?format=json`, { headers, form: { value } })
	expect(written.ok(), `setting dossiq ${key}: ${await written.text()}`).toBeTruthy()
	return before === '' ? null : before
}

/** The sender address dossiq's mail to an applicant leaves from (OutboundCaseMail). */
const SENDER_KEY = 'email_from_address'

/**
 * Fill the ask form on the case page and send it; answer the server's response.
 *
 * @param page   The page, on the case.
 * @param caseId The case uuid.
 */
async function askFromTheCasePage(page: Page, caseId: string) {
	await dismissSupportDialog(page)
	await clickHeaderAction(page, 'cn-action-request-information')
	const form = page.getByTestId('aanvulling-vragen-modal')
	await expect(form).toBeVisible({ timeout: 20_000 })
	await form.getByTestId('aanvulling-vragen-items').fill('Bankafschrift\nBouwtekening')
	await form.getByTestId('aanvulling-vragen-recipient').fill('aanvrager@example.org')
	await form.getByTestId('aanvulling-vragen-days').fill('14')
	await form.getByTestId('aanvulling-vragen-rationale').fill(`${RUN_PREFIX} Aanvraag is onvolledig`)

	const asked = page.waitForResponse(
		(response) =>
			response.url().includes(`/api/cases/${caseId}/information-request`)
			&& response.request().method() === 'POST',
	)
	await form.getByTestId('aanvulling-vragen-send').click()
	return { form, answered: await asked }
}

/**
 * Every information request on a case, as the read answers them.
 *
 * @param api    Authenticated request context.
 * @param token  The request token.
 * @param caseId The case uuid.
 */
async function requestsOn(api: any, token: string, caseId: string) {
	return (
		await api.get(`${TERMS_BASE}/${caseId}/aanvullingsverzoeken`, {
			headers: { requesttoken: token },
		})
	).json()
}

test.describe('The four clocks on a case', () => {
	// @e2e termijn-binding::four-clocks-on-one-case-are-four-instances
	// @e2e termijn-reporting::a-handler-triages-by-progress
	test('four clocks on one case are four rows, each naming its kind, under a progress figure', async ({
		request,
		page,
	}) => {
		const token = await getRequestToken(request)
		const { caseTypeId, phaseId } = await seedDeclaringType(request, token)

		const caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Four clocks`,
				caseType: caseTypeId,
				status: phaseId,
			}),
		)
		// Entering the phase is what starts its clock, and the listener that
		// starts it runs on an UPDATE, so the case is saved into it.
		await updateObject(request, token, 'case', caseId, { status: phaseId })

		const errors = trackDossiqErrors(page)
		await openTermsTab(page, caseId)

		const rows = page.locator('[data-testid^="case-terms-row-"]')
		await expect(rows, 'four clocks are four rows, not one collapsed field').toHaveCount(4)
		for (const kind of ['statutory', 'planned', 'internal', 'phase']) {
			const row = page.getByTestId(`case-terms-row-${kind}`)
			await expect(row, `the ${kind} clock is its own row`).toBeVisible()
			await expect(
				row.locator('.case-terms-tab__kind'),
				`the ${kind} row names its kind`,
			).not.toHaveText('')
			expect(await shownEndDate(page, kind), `the ${kind} row has an end date`).toMatch(
				/^\d{4}-\d{2}-\d{2}$/,
			)
		}

		// The triage pair: a progress figure and a days-left count.
		await expect(page.getByTestId('case-terms-progress-figure')).toHaveText(/^\s*\d+\s*%\s*$/)
		await expect(
			page.getByTestId('case-terms-row-statutory').locator('.case-terms-tab__sentence'),
			'the statutory row counts the days left',
		).toHaveText(/\d+/)
		expect(errors, 'the Terms tab logs no dossiq error').toEqual([])
	})

	// @e2e termijn-binding::an-ontvankelijkheidstoets-has-two-weeks-inside-eight
	test('an ontvankelijkheidstoets shows its own two weeks inside the eight', async ({
		request,
		page,
	}) => {
		const token = await getRequestToken(request)
		const { caseTypeId, phaseId } = await seedDeclaringType(request, token)

		const caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Phase clock`,
				caseType: caseTypeId,
				status: phaseId,
			}),
		)
		await updateObject(request, token, 'case', caseId, { status: phaseId })

		await openTermsTab(page, caseId)
		await expect(page.getByTestId('case-terms-row-phase'), 'entering the phase started its clock').toBeVisible()

		const phaseEnd = await shownEndDate(page, 'phase')
		const caseEnd = await shownEndDate(page, 'statutory')
		// Fourteen WORKING days lie at least fourteen calendar days out, and
		// never past the statutory end the phase runs inside.
		expect(phaseEnd >= isoInDays(PHASE_DAYS), `the phase ends ${phaseEnd}, two weeks out or later`).toBe(true)
		expect(phaseEnd < caseEnd, `the phase (${phaseEnd}) ends inside the case term (${caseEnd})`).toBe(true)
		await expect(page.getByTestId('case-terms-row-phase')).toHaveAttribute('data-tone', /ontime|soon/)
	})

	// @e2e termijn-binding::an-overrunning-phase-is-visible-before-the-case-is
	test('an overrunning phase reads overdue while the case term reads on time', async ({
		request,
		page,
	}) => {
		const token = await getRequestToken(request)
		const { caseTypeId, phaseId } = await seedDeclaringType(request, token)

		const caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Overrunning phase`,
				caseType: caseTypeId,
				status: phaseId,
			}),
		)
		await updateObject(request, token, 'case', caseId, { status: phaseId })

		// Push the phase clock into the past, leaving the case term where it is.
		const terms = await readTerms(request, caseId)
		const phaseTerm = terms.terms.find((term: any) => term.kind === 'phase')
		expect(phaseTerm, 'entering the phase bound a phase clock').toBeTruthy()

		await updateObject(request, token, 'deadlineInstance', phaseTerm.id, {
			endDateCurrent: isoInDays(-6),
		})

		const errors = trackDossiqErrors(page)
		await openTermsTab(page, caseId)
		await expect(page.getByTestId('case-terms-row-phase')).toHaveAttribute(
			'data-tone',
			'overdue',
			PAGE_LOAD,
		)
		await expect(page.getByTestId('case-terms-row-statutory')).toHaveAttribute(
			'data-tone',
			'ontime',
		)
		await expect(page.getByTestId('case-terms-attention'), 'the run-out phase asks for attention').toBeVisible()
		expect(errors, 'the Terms tab logs no dossiq error').toEqual([])
	})

	// @e2e termijn-binding::late-against-the-plan-on-time-against-the-law
	test('late against the plan and on time against the law reads as both', async ({
		request,
		page,
	}) => {
		const token = await getRequestToken(request)
		const { caseTypeId } = await seedDeclaringType(request, token)

		const caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Late against the plan`,
				caseType: caseTypeId,
			}),
		)

		const terms = await readTerms(request, caseId)
		const planned = terms.terms.find((term: any) => term.kind === 'planned')
		expect(planned, 'a planned end was bound').toBeTruthy()

		await updateObject(request, token, 'deadlineInstance', planned.id, {
			endDateCurrent: isoInDays(-3),
		})

		await openTermsTab(page, caseId)
		await expect(
			page.getByTestId('case-terms-row-planned'),
			'the plan is missed',
		).toHaveAttribute('data-tone', 'overdue', PAGE_LOAD)
		await expect(
			page.getByTestId('case-terms-row-statutory'),
			'the Awb is not',
		).toHaveAttribute('data-tone', 'ontime')
	})

	// @e2e termijn-binding::a-teamleider-steers-on-a-number-the-citizen-never-sees
	test('the internal target runs beside the statutory term and stays off the citizen read', async ({
		request,
		page,
	}) => {
		const token = await getRequestToken(request)
		const { caseTypeId } = await seedDeclaringType(request, token)

		const caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Internal target`,
				caseType: caseTypeId,
			}),
		)

		await openTermsTab(page, caseId)
		const internal = page.getByTestId('case-terms-row-internal')
		const statutory = page.getByTestId('case-terms-row-statutory')
		await expect(internal, 'the teamleider sees the internal target').toBeVisible()
		await expect(statutory, 'and the statutory term runs beside it').toBeVisible()
		await expect(internal, 'the page says the applicant never sees it').toContainText(
			NOT_FOR_THE_APPLICANT,
		)
		await expect(statutory).not.toContainText(NOT_FOR_THE_APPLICANT)
		expect(
			(await shownEndDate(page, 'internal')) < (await shownEndDate(page, 'statutory')),
			'thirty days to steer on, inside the fifty-six of the law',
		).toBe(true)

		// The portal reads the citizen view; the internal target is not in it.
		const citizen = await request.get(`${TERMS_BASE}/${caseId}/terms/citizen`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(citizen.ok()).toBeTruthy()
		const body = await citizen.json()
		expect(
			body.terms.map((term: any) => term.kind),
			'the citizen read carries the statutory term and nothing else',
		).not.toContain('internal')
		expect(body.terms.every((term: any) => term.kind === 'statutory')).toBe(true)
	})

	// @e2e termijn-binding::a-subsidy-round-closes-on-a-date
	test('a subsidy round closes on a date, and every case in it shows that date', async ({
		request,
		page,
	}) => {
		const token = await getRequestToken(request)
		// A WORKING day: a statutory end on a Saturday or Sunday is rolled to
		// the Monday (every-term-on-the-working-calendar), and that is not what
		// this scenario is about. Ninety days out keeps clear of Christmas.
		const closing = new Date(Date.now() + 90 * 86_400_000)
		while ([0, 6].includes(closing.getUTCDay())) {
			closing.setUTCDate(closing.getUTCDate() + 1)
		}
		const closesOn = closing.toISOString().slice(0, 10)
		const { caseTypeId } = await seedDeclaringType(request, token, {
			processingDeadlineDate: closesOn,
		})

		for (const title of ['Early', 'Later']) {
			const caseId = objectId(
				await seedCase(request, token, {
					title: `${RUN_PREFIX} ${title}`,
					caseType: caseTypeId,
				}),
			)
			await openTermsTab(page, caseId)
			await expect(page.getByTestId('case-terms-row-statutory')).toBeVisible()
			expect(
				await shownEndDate(page, 'statutory'),
				`the ${title.toLowerCase()} application ends when the round closes`,
			).toBe(closesOn)
		}
	})

	// @e2e termijn-binding::an-application-to-a-closed-round-is-still-a-case
	test('an application to a closed round is still a case, its term visibly expired', async ({
		request,
		page,
	}) => {
		const token = await getRequestToken(request)
		const { caseTypeId: closedType } = await seedDeclaringType(request, token, {
			processingDeadlineDate: isoInDays(-30),
		})
		const late = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Late application`,
				caseType: closedType,
			}),
		)

		await openTermsTab(page, late)
		await expect(
			page.getByTestId('case-terms-row-statutory'),
			'its term reads expired rather than the application being refused',
		).toHaveAttribute('data-tone', 'overdue', PAGE_LOAD)
		await expect(page.getByTestId('case-terms-attention')).toBeVisible()
	})

	test('an extension beyond the declared period is refused, and one inside it is not', async ({
		request,
	}) => {
		const token = await getRequestToken(request)
		const { caseTypeId } = await seedDeclaringType(request, token)
		const caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Extension`,
				caseType: caseTypeId,
			}),
		)

		const terms = await readTerms(request, caseId)
		const statutory = terms.terms.find((term: any) => term.kind === 'statutory')

		const tooFar = new Date(Date.now() + (STATUTORY_DAYS + 60) * 86_400_000)
			.toISOString()
			.slice(0, 10)
		const refused = await request.post(
			`/index.php/apps/dossiq/api/deadlines/instances/${statutory.id}/extend`,
			{
				headers: { requesttoken: token },
				data: { rationale: 'Extra onderzoek', newEinddatum: tooFar },
			},
		)

		expect(
			refused.status(),
			'a sixty day move on a forty-two day period is a 4xx',
		).toBeGreaterThanOrEqual(400)
		expect(refused.status()).toBeLessThan(500)
		const refusal = await refused.json()
		expect(
			refusal.error ?? refusal.message,
			'the refusal names its rule',
		).toBeTruthy()
	})

	// @e2e termijn-pause-extension::the-letter-and-the-pause-happen-together
	// @e2e termijn-pause-extension::receiving-the-aanvulling-resumes-the-term
	test('asking from the case page sends, records and suspends in one act, and the answer resumes the clock', async ({
		request,
		page,
	}) => {
		test.setTimeout(120_000)
		const token = await getRequestToken(request)
		const { caseTypeId } = await seedDeclaringType(request, token)
		const caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Aanvulling`,
				caseType: caseTypeId,
			}),
		)
		// The letter leaves through Nextcloud's mailer from dossiq's sender.
		const sender = await pinAppConfig(request, token, SENDER_KEY, 'zaken@gemeente.test')

		try {
			await openTermsTab(page, caseId)
			await expect(page.getByTestId('case-terms-row-statutory')).toBeVisible()
			await expect(
				page.getByTestId('case-terms-pause-statutory'),
				'the clock runs before anything is asked',
			).toHaveCount(0)

			const { form, answered } = await askFromTheCasePage(page, caseId)
			expect(answered.ok(), `the ask went out, got ${answered.status()}`).toBe(true)
			const body = await answered.json()
			expect(body.sent, 'the request went out').toBe(true)
			expect(body.suspended, 'and the term stopped in the same act').toBe(true)
			await expect(form, 'a sent request closes the form').toBeHidden({ timeout: 20_000 })

			// One record carries what was asked, and points at the suspension.
			const records = await requestsOn(request, token, caseId)
			expect(records.open, 'one open request').toBe(1)
			const asking = records.requests[0]
			expect(
				asking.missingItems.map((item: any) => item.item),
				'the record carries what was asked',
			).toEqual(['Bankafschrift', 'Bouwtekening'])
			expect(String(asking.deadlineInstance), 'and points at the suspension').not.toBe('')

			// The case page shows the clock stopped.
			await openTermsTab(page, caseId)
			await expect(
				page.getByTestId('case-terms-pause-statutory'),
				'the statutory clock reads suspended on the case',
			).toBeVisible(PAGE_LOAD)

			// The applicant answers everything (through the intake channel).
			const resumed = await request.post(
				`${TERMS_BASE}/${caseId}/information-request/received`,
				{
					headers: { requesttoken: token },
					data: { items: ['Bankafschrift', 'Bouwtekening'], complete: true },
				},
			)
			expect(resumed.ok(), `the answer is taken, got ${resumed.status()}`).toBeTruthy()

			await openTermsTab(page, caseId)
			await expect(page.getByTestId('case-terms-row-statutory')).toBeVisible()
			await expect(
				page.getByTestId('case-terms-pause-statutory'),
				'the statutory clock runs again',
			).toHaveCount(0)

			const after = await requestsOn(request, token, caseId)
			expect(after.open, 'the request is closed').toBe(0)
			expect(
				after.requests[0].missingItems.every((item: any) => item.received === true),
				'the record carries what was received',
			).toBe(true)
		} finally {
			await pinAppConfig(request, token, SENDER_KEY, sender)
		}
	})

	// @e2e termijn-pause-extension::a-failed-letter-leaves-the-clock-running
	test('a letter that cannot go out says so on the case and leaves the clock running', async ({
		request,
		page,
	}) => {
		test.setTimeout(120_000)
		const token = await getRequestToken(request)
		const { caseTypeId } = await seedDeclaringType(request, token)
		const caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Unsent letter`,
				caseType: caseTypeId,
			}),
		)
		// No sender address: the mailer refuses, which is an unreachable transport.
		const sender = await pinAppConfig(request, token, SENDER_KEY, null)

		try {
			await openTermsTab(page, caseId)
			await expect(page.getByTestId('case-terms-row-statutory')).toBeVisible()

			const { form, answered } = await askFromTheCasePage(page, caseId)
			expect(answered.ok(), 'a letter that did not go out is not answered 2xx').toBe(false)
			expect(answered.status()).toBeGreaterThanOrEqual(400)
			const body = await answered.json()
			const sentence = String(body.message ?? body.error ?? '')
			expect(sentence, 'the refusal says why').not.toBe('')
			await expect(
				form.getByTestId('aanvulling-vragen-error'),
				'the failure is visible on the case',
			).toContainText(sentence)

			// Nothing was recorded, and the clock did not stop.
			expect((await requestsOn(request, token, caseId)).open, 'no request was recorded').toBe(0)
			await openTermsTab(page, caseId)
			await expect(page.getByTestId('case-terms-row-statutory')).toBeVisible()
			await expect(
				page.getByTestId('case-terms-pause-statutory'),
				'the statutory clock is still running',
			).toHaveCount(0)
		} finally {
			await pinAppConfig(request, token, SENDER_KEY, sender)
		}
	})

	test('the age of the open workload is answered per status, over open cases', async ({
		request,
	}) => {
		const token = await getRequestToken(request)
		const { caseTypeId, phaseId } = await seedDeclaringType(request, token)
		await seedCase(request, token, {
			title: `${RUN_PREFIX} Standing work`,
			caseType: caseTypeId,
			status: phaseId,
		})

		const response = await request.get(
			'/index.php/apps/dossiq/api/deadlines/reports/open-workload-age',
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		expect(response.ok(), 'the workload report answers').toBeTruthy()

		const body = await response.json()
		expect(body.generatedAt, 'the report says when it was read').toBeTruthy()
		expect(Array.isArray(body.perStatus), 'it answers per status').toBe(true)
		expect(body.openCases, 'it counted the open cases it read').toBeGreaterThan(
			0,
		)

		for (const row of body.perStatus) {
			expect(row.status, 'every row names its status').toBeTruthy()
			expect(row.cases, 'every row counts its cases').toBeGreaterThan(0)
			expect(
				row.oldestDays,
				'every row carries an age',
			).toBeGreaterThanOrEqual(0)
		}
	})

	test('a case whose type declares no term says so rather than showing a blank panel', async ({
		request,
		page,
	}) => {
		const token = await getRequestToken(request)
		const suffix = Math.floor(Math.random() * 1e6)
		const bare = await createObject(request, token, 'caseType', {
			title: `${RUN_PREFIX} No terms ${suffix}`,
			identifier: `${RUN_PREFIX.toLowerCase()}-noterms-${suffix}`,
			description: 'A case type that declares no clock at all.',
			isDraft: false,
		})
		const caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} No clock`,
				caseType: objectId(bare),
			}),
		)

		const stored = await showObject(request, 'case', caseId)
		expect(objectId(stored), 'the case exists').toBe(caseId)

		const errors = trackDossiqErrors(page)
		await navToRoute(page, `/cases/${caseId}`)
		// Terms is a tab of the case SIDEBAR (CaseTermsTab), which opens
		// from the header's More menu.
		await (await openCaseSidebar(page))
			.getByRole('tab', { name: /^(Terms|Termijnen)$/i })
			.click()
		await expect(page.getByTestId('case-terms-tab')).toBeVisible(PAGE_LOAD)
		await expect(
			page.getByTestId('case-terms-unreadable'),
			'a case type with no term is not an unreadable case',
		).toHaveCount(0)
		expect(errors, 'the Terms tab logs no dossiq error').toEqual([])
	})
})
