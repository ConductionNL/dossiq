/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The leges on a case: what is owed, whether it arrived, and what waits on it.
 *
 * 🔴 THE MONEY IS SHILLINQ'S AND THIS SPEC PROVES DOSSIQ CONSUMES IT. Every
 * amount here is read from the panel shillinq renders and from the fee
 * schedule shillinq resolves; nothing asserts a figure dossiq stores, because
 * dossiq storing one is the defect. What IS asserted on the dossiq side is the
 * word on the case, the lens on the list, and the act that is refused.
 *
 * 🔴 THE REFUSAL IS PROBED ON THE WRITE PATH, NOT ONLY IN THE MENU. A greyed
 * button proves the menu; posting the transition anyway is what proves the
 * rule. The least privileged principal that should be refused is an ordinary
 * handler on a case whose fee is outstanding, and the assertion is that the
 * answer is a 4xx naming the payment rule rather than a 500 or a success.
 *
 * 🔴 A STALE STATE MUST NEVER RENDER AS PAID. The projection is refreshed by
 * an hourly job and read live at the gate, so the case that this run leaves
 * unrefreshed is the one that catches a projection defaulting to the
 * comfortable answer.
 *
 * 🔴 EVERY CASE, CASE TYPE AND REQUEST THIS SPEC RAISES IS CLEANED UP. A
 * payment request left on a shared instance joins somebody else's reconciliation.
 *
 * Runs against the nightly instance, not in the build loop.
 *
 * @spec openspec/specs/financial-integration/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	adoptableCaseTypes,
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getAvailableTransitions,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { chooseLens } from './helpers/lens.ts'
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'
import { occRun, occRunQueuedJobs } from './helpers/occ.ts'

const APP_URL = `/apps/${REGISTER}/`
const CASES_URL = `${APP_URL}cases`
const LEGES_API = '/index.php/apps/shillinq/api/payment-requests/leges'

let api: APIRequestContext
let token: string

/** The case ids this spec seeded, for the transition probes. */
const cases: Record<string, string> = {}

/** The background job that writes the case's payment state, and how often it ran. */
const PROJECTION_JOB = 'OCA\\Dossiq\\BackgroundJob\\PaymentStateProjectionJob'
let projected = 0

/** shillinq's `paymentActionApps` before this run granted dossiq a read: null when unset, undefined before beforeAll. */
let grantBefore: string | null | undefined

/** What raising the leges answered for each of those cases. */
const raised: Record<string, { status: number; body: string }> = {}

/**
 * THE TWO CASE TYPES THIS SPEC IS ABOUT, and it used to name neither.
 *
 * `case.caseType` is required, so every `seedCase` here answered
 * `400 The required property (caseType) is missing` and the whole file died
 * in its first test. The type check added in this change is what names it.
 *
 * They are two types and not one because the tests below mean two different
 * things by a case type. `feeCaseType` is an instance type the fee schedule
 * is published against, which is why it is ADOPTED rather than seeded: a type
 * this run invents has no schedule anywhere. `freeCaseType` is seeded
 * precisely so that nothing published a fee for it, which is the whole
 * subject of "raises nothing at all".
 */
let feeCaseType = ''
let freeCaseType = ''

/** The fee schedule this run published in shillinq, removed again in afterAll. */
let feeScheduleId = ''
const FEE_SCHEDULES = '/index.php/apps/openregister/api/objects/shillinq/FeeSchedule'

/**
 * Bring a case-page card into view. The case grid mounts a cell's widget only
 * once the cell comes near the viewport, and the money row sits far below the
 * fold, so a card read straight after the page load is not in the DOM yet.
 *
 * @param page     The page.
 * @param widgetId The manifest widget id the cell carries.
 */
async function scrollToCard(page: any, widgetId: string) {
	await page
		.locator(`[data-cn-widget-id="${widgetId}"]`)
		.scrollIntoViewIfNeeded({ timeout: 30_000 })
}

/**
 * Publish the fee of `feeCaseType` in shillinq, one amount at the desk and a
 * default for every other channel.
 *
 * The spec used to assume that a fee was already published for whichever
 * case type it adopted; nothing on a fresh instance publishes one (shillinq's
 * schedules come from its example set, for `omgevingsvergunning` only), so
 * every raise answered "no published fee". The amounts are written here and
 * never asserted as figures: the tests compare the two channels and read the
 * article back, which is what a published fee is for.
 *
 * @param identifier The case type's identifier, which every case of it carries as `caseTypeIdentifier`.
 */
async function publishFee(identifier: string) {
	const res = await api.post(FEE_SCHEDULES, {
		headers: { requesttoken: token },
		data: {
			targetApp: 'dossiq',
			register: 'dossiq',
			schema: 'case',
			typeProperty: 'caseTypeIdentifier',
			typeValue: identifier,
			currency: 'EUR',
			payAtIntake: 'later',
			validFrom: '2026-01-01',
			name: `${RUN_PREFIX} leges`,
			amounts: [{ intakeChannel: 'desk', amount: 120 }, { amount: 95 }],
			legalBasis: {
				regulation: 'Legesverordening 2026',
				article: '1.1',
				effectiveDate: '2026-01-01',
			},
		},
	})
	expect(res.ok(), `the fee schedule was not published: ${await res.text()}`).toBe(
		true,
	)
	feeScheduleId = objectId(await res.json())
}

/**
 * Raise the leges for one case through shillinq, for the given intake channel.
 *
 * The amount is never sent: shillinq resolves it from the published schedule,
 * which is the whole point of the fee living there.
 *
 * @param caseId The case uuid.
 * @param intakeChannel `desk` or `web`.
 */
async function raiseLeges(caseId: string, intakeChannel: string) {
	return await api.post(LEGES_API, {
		headers: { requesttoken: token },
		data: {
			register: 'dossiq',
			schema: 'case',
			objectId: caseId,
			intakeChannel,
		},
	})
}

/**
 * The id of the first move the case's status offers.
 *
 * The spec used to post `in-behandeling`, a status name no case type uses as a
 * transition id, so every probe answered 404 "Could not execute transition"
 * and the refusal it was written to read never had a chance to happen.
 *
 * @param caseId The case uuid.
 */
async function firstMove(caseId: string): Promise<string> {
	const available = await getAvailableTransitions(api, token, caseId)
	const moves = [
		...(available.body?.transitions ?? []),
		...(available.body?.withheld ?? []),
	]
	expect(
		moves.length,
		`case ${caseId} offers no move: ${JSON.stringify(available.body)}`,
	).toBeGreaterThan(0)
	return String(moves[0].id)
}

/**
 * Make the fee case type require payment before handling, for this run.
 *
 * No shipped case type declares `paymentRequiredBeforeHandling`, and the gate
 * reads it from the case's type, so the spec sets it on the type it adopted
 * and puts the old value back in afterAll.
 *
 * @param required The value to write.
 */
async function requirePayment(required: boolean | null) {
	const res = await api.patch(
		`/index.php/apps/openregister/api/objects/${REGISTER}/caseType/${feeCaseType}`,
		{
			headers: { requesttoken: token },
			data: { paymentRequiredBeforeHandling: required },
		},
	)
	expect(
		res.ok(),
		`could not set the payment rule on the case type: ${await res.text()}`,
	).toBe(true)
}

/** The fee case type's own payment rule before this run, undefined until read. */
let ruleBefore: boolean | null | undefined

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	const feeType = await ensureCaseType(api, token)
	feeCaseType = feeType.id
	await publishFee(feeType.identifier)
	const typeRow = await (
		await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/caseType/${feeCaseType}`,
			{
				headers: { requesttoken: token },
			},
		)
	).json()
	ruleBefore = typeRow.paymentRequiredBeforeHandling ?? null
	await requirePayment(true)

	// The two cases every later test reads, seeded and charged here and not in
	// the first test: Playwright starts a fresh worker after a failure, and a
	// case id a test wrote into module state is gone in that worker, so every
	// test after the first failure opened "Not found".
	cases.desk = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Balie aanvraag`,
			caseType: feeCaseType,
			intakeChannel: 'balie',
		}),
	)
	cases.web = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Portaal aanvraag`,
			caseType: feeCaseType,
			intakeChannel: 'website',
		}),
	)
	for (const [key, channel] of [
		['desk', 'desk'],
		['web', 'web'],
	]) {
		const answer = await raiseLeges(cases[key], channel)
		raised[key] = { status: answer.status(), body: await answer.text() }
	}

	// The case's payment state (the case word and the Awaiting payment lens)
	// is a projection the hourly PaymentStateProjectionJob writes, and a test
	// cannot wait an hour: run it once, as cron would. The job has no user, so
	// it reads the requests as dossiq itself, which shillinq allows only to an
	// app an administrator granted `payment.request` (`paymentActionApps`; no
	// app holds it by default). Without the grant the job sees no request and
	// writes notRequired. Granted for this run, put back in afterAll.
	const before = await occRun(['config:app:get', 'shillinq', 'paymentActionApps'])
	grantBefore = before.code === 0 ? before.output.trim() : null
	const grant: Record<string, string[]> =
		grantBefore !== null ? JSON.parse(grantBefore || '{}') : {}
	grant['payment.request'] = Array.from(
		new Set([...(grant['payment.request'] ?? []), 'dossiq']),
	)
	const set = await occRun([
		'config:app:set',
		'shillinq',
		'paymentActionApps',
		`--value=${JSON.stringify(grant)}`,
	])
	expect(
		set.code,
		`could not grant dossiq payment.request in shillinq: ${set.output}`,
	).toBe(0)
	projected = (await occRunQueuedJobs(PROJECTION_JOB, '')).length
	freeCaseType = objectId(
		await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Melding`,
			identifier: `${RUN_PREFIX.toLowerCase()}-melding`,
			description: 'Throwaway caseType with no published fee schedule.',
			isDraft: false,
		}),
	)
})

test.afterAll(async () => {
	if (ruleBefore !== undefined) {
		await requirePayment(ruleBefore)
	}
	if (grantBefore === null) {
		await occRun(['config:app:delete', 'shillinq', 'paymentActionApps'])
	} else if (grantBefore !== undefined) {
		await occRun([
			'config:app:set',
			'shillinq',
			'paymentActionApps',
			`--value=${grantBefore}`,
		])
	}
	if (feeScheduleId !== '') {
		await api.delete(`${FEE_SCHEDULES}/${feeScheduleId}`, {
			headers: { requesttoken: token },
		})
	}
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('a case type declares its fee, per intake channel', () => {
	// @e2e financial-integration::the-balie-and-the-portal-cost-different-amounts
	test('the balie and the portal raise their own amounts', async () => {
		// Both answer, and each carries the fee shillinq resolved for its own
		// channel. Equal amounts here would mean the channel was ignored,
		// which is the failure a single amount per case type always has.
		expect(
			raised.desk.status,
			`the desk fee was not raised: ${raised.desk.body}`,
		).toBeLessThan(300)
		expect(
			raised.web.status,
			`the web fee was not raised: ${raised.web.body}`,
		).toBeLessThan(300)
		const deskFee = JSON.parse(raised.desk.body).fee
		const webFee = JSON.parse(raised.web.body).fee
		expect(deskFee.amount).not.toBe(webFee.amount)
	})

	// @e2e financial-integration::a-case-type-with-no-fee-raises-nothing
	test('a case type with no published fee raises nothing at all', async () => {
		const free = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Melding`,
				caseType: freeCaseType,
				intakeChannel: 'website',
			}),
		)
		const answer = await raiseLeges(free, 'web')

		// 404, and the body says there is no published fee: a silent success
		// raising a zero-amount request would put a €0 line in the books.
		expect(answer.status()).toBe(404)
		expect(await answer.text()).toContain('no published fee')
	})

	// @e2e financial-integration::the-citizen-can-be-told-which-article
	test('the article of the legesverordening is named on the case', async ({
		page,
	}) => {
		trackDossiqErrors(page)
		await page.goto(`${APP_URL}cases/${cases.desk}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		// Read from shillinq's panel, which is where the citation lives. A
		// citizen may ask why they are being charged, and "because the
		// configuration says so" is not an answer a gemeente may give.
		// DqCase draws one "Financiële documenten" card (Ruben, 23 Oct: one
		// Financial documents card), not a "Leges en betalingen" panel.
		await scrollToCard(page, 'case-payment-requests')
		const panel = page.getByRole('region', {
			name: /^(Financial documents|Financiële documenten)$/,
		})
		await expect(panel).toBeVisible()
		await expect(panel).toContainText(/artikel|article/i)
	})
})

test.describe('the payment state is on the case and in the list', () => {
	test('an outstanding fee shows on the case and on the Cases list', async ({
		page,
	}) => {
		trackDossiqErrors(page)

		await page.goto(`${APP_URL}cases/${cases.desk}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		// In the Financial documents card: the Linked card repeats the
		// request's line ("Payment request € 120,00 · Outstanding").
		await scrollToCard(page, 'case-payment-requests')
		await expect(
			page
				.getByRole('region', {
					name: /^(Financial documents|Financiële documenten)$/,
				})
				.getByText(/^(Outstanding|Openstaand)$/),
		).toBeVisible()

		await page.goto(CASES_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await chooseLens(page, /^(Awaiting payment|Wacht op betaling)$/)
		await expect(
			page
				.getByRole('row')
				.filter({ hasText: `${RUN_PREFIX} Balie aanvraag` }),
		).toBeVisible()
	})

	test('the case record carries the state and no amount received', async () => {
		expect(
			projected,
			'the payment state projection job is not registered',
		).toBeGreaterThan(0)
		const row = await (
			await api.get(
				`/index.php/apps/openregister/api/objects/dossiq/case/${cases.desk}`,
				{
					headers: { requesttoken: token },
				},
			)
		).json()

		expect(row.paymentState).toBe('outstanding')
		// The projection is a word and a timestamp. Anything that looks like
		// an amount here is a second set of books.
		expect(row.amountReceived).toBeUndefined()
		expect(row.paymentStateCheckedAt).toBeTruthy()
	})

	test('a state that cannot be refreshed reads stale and never paid', async ({
		page,
	}) => {
		trackDossiqErrors(page)
		// The projection is only ever written from a successful read, so a
		// case whose payment leaf answers an error keeps its last state and
		// the gate reads stale. Simulated at the boundary dossiq owns: the
		// leaf request fails while the page is open.
		await page.route('**/leaves/shillinq-payment-requests**', (route) =>
			route.fulfill({ status: 503, body: '{}' }),
		)
		await page.goto(`${APP_URL}cases/${cases.desk}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		await expect(page.getByText(/Paid|Betaald/)).toHaveCount(0)
	})
})

test.describe('the case type decides whether an unpaid case proceeds', () => {
	// @e2e financial-integration::an-unpaid-aanvraag-waits
	test('an unpaid aanvraag is refused its move, and the refusal names the rule', async () => {
		// The write path, not the menu: a greyed button is a suggestion until
		// posting the move meets the same answer. Probed as an ordinary
		// handler, the least privileged principal who could try it.
		const answer = await api.post(
			`/index.php/apps/${REGISTER}/api/case/${cases.desk}/transition`,
			{
				headers: { requesttoken: token },
				data: { transitionId: await firstMove(cases.desk) },
			},
		)

		expect(answer.status()).toBeGreaterThanOrEqual(400)
		expect(answer.status()).toBeLessThan(500)
		expect(await answer.text()).toMatch(/settled first/)
	})

	// @e2e financial-integration::a-melding-does-not-wait-for-money
	test('a melding does not wait for money', async () => {
		// A shipped case type with a status chain and no payment rule: the
		// throwaway `freeCaseType` has no statuses, so it offers no move to
		// probe, and the fee case type carries the rule for this run.
		const free = (await adoptableCaseTypes(api)).find(
			(row: any) =>
				objectId(row) !== feeCaseType
				&& row.paymentRequiredBeforeHandling !== true,
		)
		expect(free, 'no shipped case type without a payment rule').toBeTruthy()
		const melding = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Melding openbare ruimte`,
				caseType: objectId(free),
			}),
		)
		const answer = await api.post(
			`/index.php/apps/${REGISTER}/api/case/${melding}/transition`,
			{
				headers: { requesttoken: token },
				data: { transitionId: await firstMove(melding) },
			},
		)

		// Whatever else it says, it does not say the money is in the way.
		expect(await answer.text()).not.toMatch(/settled first/)
	})
})

test.describe('a case names the contract it was raised under', () => {
	test('the case shows the contract and copies none of its terms', async ({
		page,
	}) => {
		trackDossiqErrors(page)
		await page.goto(`${APP_URL}cases/${cases.web}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		await scrollToCard(page, 'case-contract')
		const panel = page.getByRole('region', { name: /Contract/ })
		await expect(panel).toBeVisible()

		const row = await (
			await api.get(
				`/index.php/apps/openregister/api/objects/dossiq/case/${cases.web}`,
				{
					headers: { requesttoken: token },
				},
			)
		).json()
		// The reference, and nothing of the contract itself: a copied term
		// goes stale and then alerts on the wrong date.
		expect(row.contractEndDate).toBeUndefined()
		expect(row.contractValue).toBeUndefined()
	})
})
