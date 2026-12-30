/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case shows its leges and its penalty payout (case-money-is-configuration,
 * task 6; REQ-DQM-001 scenario "A handler sees the leges and the penalty on
 * one case", and the case link of REQ-DQM-002), and a forfeited penalty
 * raises one invoice on its case when the case type says so (REQ-DQM-005,
 * scenario "A forfeited penalty becomes an invoice on the enforcement case").
 *
 * WHAT ONLY A BROWSER CAN SHOW HERE
 * ---------------------------------
 * `PayoutRequesterTest` pins that dossiq puts the case in the payout
 * command's `linkedObjects`, and shillinq's own tests pin that its payable
 * keeps them. Each half is green on its own. What neither can show is the
 * handler's view: that a payout prepared on an accruing amount lands in the
 * finance app with its case, and that the case, through the financial
 * documents leaf shillinq renders from those links, then lists it.
 *
 * So the test prepares the payout through the route the payout dialog calls,
 * reads the payable back from shillinq's register, gives the same case a paid
 * leges request in shillinq's register, and opens the case: both are listed,
 * each with its state.
 *
 * WITHOUT A FINANCE APP
 * ---------------------
 * Without shillinq the payout is prepared in dossiq and nothing reaches a
 * finance app, so there is nothing to show on the case: the test skips with
 * that reason rather than passing on an empty card.
 *
 * LOCALE
 * ------
 * The Linked card is found by its title in English or Dutch; the payout by
 * its kind and the amount this spec wrote, in either number format.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

const APP = '/index.php/apps/dossiq/api'

/** The finance app's register and the schema its payables live in. */
const SHILLINQ_PAYABLES =
	'/index.php/apps/openregister/api/objects/shillinq/InboundPayable'

/** The finance app's payment requests (leges asked of the applicant). */
const SHILLINQ_PAYMENT_REQUESTS =
	'/index.php/apps/openregister/api/objects/shillinq/PaymentRequest'

/** The definitive penalty, in cents: the scenario's 357 euros. */
const AMOUNT_CENTS = 35700

/** The leges, in euros as shillinq's payment request stores them. */
const LEGES_EUROS = 58.75

let token = ''

/**
 * A day relative to today, as YYYY-MM-DD.
 *
 * @param offset Days from today.
 * @return The calendar day.
 */
function day(offset: number): string {
	const d = new Date()
	d.setDate(d.getDate() + offset)
	return d.toISOString().slice(0, 10)
}

/**
 * Give a case's statutory term dates that ran out, so an accruing amount on
 * it is a definitive penalty a payout may be prepared for.
 *
 * A new case already carries its statutory term; the payout route reads THAT
 * term, so it is patched rather than a second one seeded beside it.
 *
 * @param api    The API context.
 * @param caseId The case.
 * @return The term's id.
 */
async function exceedStatutoryTerm(
	api: APIRequestContext,
	caseId: string,
): Promise<string> {
	const fields = {
		startDate: `${day(-60)}T09:00:00+00:00`,
		endDateCalculated: day(-3),
		endDateCurrent: day(-3),
		status: 'exceeded',
	}
	const terms = (
		await listObjects(api, 'deadlineInstance', { case: caseId })
	).filter((term: any) => term.kind === 'statutory')
	if (terms.length === 0) {
		return objectId(
			await createObject(api, token, 'deadlineInstance', {
				case: caseId,
				kind: 'statutory',
				...fields,
			}),
		)
	}
	const id = objectId(terms[0])
	const res = await api.patch(
		`/index.php/apps/openregister/api/objects/${REGISTER}/deadlineInstance/${id}`,
		{
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: fields,
		},
	)
	expect(
		res.ok(),
		`patch deadlineInstance -> ${res.status()} ${await res.text()}`,
	).toBeTruthy()
	return id
}

test.describe('A penalty payout shows on its case', () => {
	test.setTimeout(180_000)

	let caseId = ''
	let calculation = ''
	let paymentRequest = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseType = await ensureCaseType(api, token)

		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Payout on its case`,
				caseType: caseType.id,
			}),
		)
		const term = await exceedStatutoryTerm(api, caseId)
		const notice = await createObject(api, token, 'noticeOfDefault', {
			deadlineInstance: term,
			receiptDate: day(-40),
			notificationChannel: 'post',
			validityStatus: 'valid',
		})
		calculation = objectId(
			await createObject(api, token, 'penaltyPaymentCalculation', {
				noticeOfDefault: objectId(notice),
				deadlineInstance: term,
				startDate: day(-26),
				status: 'completed',
				cumulativeAmount: AMOUNT_CENTS,
				definitiveAmount: AMOUNT_CENTS,
			}),
		)
		// The leges, paid: shillinq raises these from its fee schedule; the
		// request is written straight into its register here because the
		// scenario is about what the case SHOWS, not how leges are raised.
		const raised = await api.post(SHILLINQ_PAYMENT_REQUESTS, {
			headers: {
				requesttoken: token,
				'OCS-APIRequest': 'true',
				'Content-Type': 'application/json',
			},
			data: {
				amount: LEGES_EUROS,
				currency: 'EUR',
				paymentGateway: 'mollie',
				state: 'captured',
				description: `${RUN_PREFIX} Leges`,
				linkedObjects: [{ register: REGISTER, schema: 'case', id: caseId }],
			},
		})
		if (raised.ok()) {
			paymentRequest = objectId(await raised.json())
		}
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		if (paymentRequest !== '') {
			await api
				.delete(`${SHILLINQ_PAYMENT_REQUESTS}/${paymentRequest}`, {
					headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
				})
				.catch(() => undefined)
		}
		await cleanupRunObjects(api, await getRequestToken(api), [
			'dwangsomUitbetaling',
			'penaltyPaymentCalculation',
			'noticeOfDefault',
			'deadlineInstance',
			'case',
		])
		await api.dispose()
	})

	// @e2e case-money-is-configuration::the-penalty-payout-reaches-finance-with-its-case
	// @e2e case-money-is-configuration::a-handler-sees-the-leges-and-the-penalty-on-one-case
	test('the leges and the penalty payout are listed on the case, each with its state', async ({
		page,
		request,
	}) => {
		const res = await request.post(
			`${APP}/accruing-amounts/${calculation}/payout`,
			{
				headers: { requesttoken: token, 'OCS-APIREQUEST': 'true' },
				data: {
					accountHolderName: 'J. de Vries',
					iban: 'NL91ABNA0417164300',
				},
			},
		)
		expect(res.status(), await res.text()).toBe(201)
		const payout = await res.json()
		if (payout.id && !payout.payableId) {
			trackCreatedObject('dwangsomUitbetaling', String(payout.id))
		}
		test.skip(
			!payout.payableId,
			'no finance app answered the payout command, so nothing was raised to show on the case',
		)

		// THEN the finance app holds a payable whose links name this case.
		const stored = await request.get(
			`${SHILLINQ_PAYABLES}/${String(payout.payableId)}`,
			{
				headers: { 'OCS-APIRequest': 'true' },
			},
		)
		expect(
			stored.ok(),
			`read the payable -> ${stored.status()} ${await stored.text()}`,
		).toBeTruthy()
		const body = await stored.json()
		const payable = body.object ?? body
		const links = JSON.stringify(payable.linkedObjects ?? [])
		expect(links, 'the payable should link its case').toContain(caseId)

		// AND the case lists both: shillinq's financial documents leaf is a row
		// group of the case's Linked card (nextcloud-vue
		// linked-integrations-card), each document with its kind, amount and
		// state.
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, { timeout: 60_000 })
		await dismissSupportDialog(page)
		// The case page mounts a widget when its slot scrolls into view.
		const slot = page.getByRole('group', { name: 'case-linked' })
		await expect(slot).toBeAttached({ timeout: 60_000 })
		await slot.scrollIntoViewIfNeeded()
		const card = page
			.locator('.cn-widget-wrapper')
			.filter({ hasText: /^\s*(Linked|Gekoppeld)/ })
			.last()
		await expect(card).toBeVisible({ timeout: 60_000 })
		await expect(card).toContainText(
			/(Payout|Uitbetaling)[^\n]*?357[.,]00[^\n]*?(Outstanding|Open)/,
			{ timeout: 30_000 },
		)
		expect(
			paymentRequest,
			'the leges request should have been written to shillinq',
		).not.toBe('')
		await expect(card).toContainText(
			/(Payment request|Betaalverzoek)[^\n]*?58[.,]75[^\n]*?(Paid|Betaald)/,
		)
	})
})

/** OpenRegister's object routes, and the finance app's register. */
const OBJECTS = '/index.php/apps/openregister/api/objects'
const FINANCE = 'shillinq'

/**
 * Whether the finance app answers on this install.
 *
 * @param api The API context.
 * @return True when shillinq's register is there.
 */
async function financeInstalled(api: APIRequestContext): Promise<boolean> {
	const res = await api.get(`${OBJECTS}/${FINANCE}/PaymentRequest?_limit=1`, {
		headers: { 'OCS-APIREQUEST': 'true' },
	})
	return res.ok()
}

test.describe('A forfeited penalty raises an invoice, by configuration', () => {
	test.setTimeout(180_000)

	const ADMIN = process.env.ADMIN_USER || process.env.NC_ADMIN_USER || 'admin'
	const OCS_USER = `/ocs/v2.php/cloud/users/${ADMIN}`
	let caseId = ''
	let actId = ''
	let adminEmail = ''
	let grants: string | null = null

	/**
	 * Grant dossiq shillinq's payment.request action, as an administrator
	 * does in shillinq's settings; no app carries it by default.
	 *
	 * @return The setting as it was, or '' when it was unset.
	 */
	async function grantPaymentRequest(): Promise<string> {
		const before = await occRun([
			'config:app:get',
			'shillinq',
			'paymentActionApps',
		])
		const previous = before.code === 0 ? before.output.trim() : ''
		let parsed: Record<string, string[]>
		try {
			parsed = previous === '' ? {} : JSON.parse(previous)
		} catch {
			parsed = {}
		}
		const apps = new Set([...(parsed['payment.request'] || []), 'dossiq'])
		parsed['payment.request'] = [...apps]
		const set = await occRun([
			'config:app:set',
			'shillinq',
			'paymentActionApps',
			`--value=${JSON.stringify(parsed)}`,
		])
		expect(set.code, set.output).toBe(0)
		return previous
	}

	/**
	 * Set the admin's email address, which the payer link carries.
	 *
	 * @param api   The API context.
	 * @param email The address.
	 */
	async function setAdminEmail(
		api: APIRequestContext,
		email: string,
	): Promise<void> {
		const res = await api.put(OCS_USER, {
			headers: { 'OCS-APIREQUEST': 'true', requesttoken: token },
			form: { key: 'email', value: email },
		})
		expect(
			res.ok(),
			`set email -> ${res.status()} ${await res.text()}`,
		).toBeTruthy()
	}

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		test.skip(
			!(await financeInstalled(api)),
			'shillinq is not installed: nothing is raised without it (REQ-DQM-005)',
		)

		grants = await grantPaymentRequest()

		const me = await api.get(`${OCS_USER}?format=json`, {
			headers: { 'OCS-APIREQUEST': 'true' },
		})
		adminEmail = String((await me.json())?.ocs?.data?.email ?? '')
		if (adminEmail === '') {
			await setAdminEmail(api, 'handhaving-e2e@example.org')
		}

		const administrations = await api.get(
			`${OBJECTS}/${FINANCE}/Administration?_limit=1`,
			{
				headers: { 'OCS-APIREQUEST': 'true' },
			},
		)
		const administration = objectId(
			((await administrations.json()).results || [])[0] || {},
		)
		expect(administration, 'shillinq ships a default administration').not.toBe(
			'',
		)

		// The payer's role type: the first of the case's link vocabulary.
		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Forfeit raises an invoice`,
			identifier: `${RUN_PREFIX.toLowerCase()}-forfeit-invoice`,
			isDraft: false,
			forfeitRaisesInvoice: true,
			forfeitAdministration: administration,
			forfeitRequestType: 'dwangsom',
		})
		caseId = objectId(
			await seedCase(api, token, {
				title: 'Penalty forfeited on the enforcement case',
				caseType: objectId(caseType),
			}),
		)

		const contacts = `${OBJECTS}/${REGISTER}/case/${caseId}/contacts`
		const vocabulary = await (
			await api.get(contacts, { headers: { 'OCS-APIREQUEST': 'true' } })
		).json()
		const roleType = String(vocabulary?.roles?.[0]?.key ?? '')
		expect(roleType, 'the instance declares role types').not.toBe('')
		const patched = await api.patch(
			`${OBJECTS}/${REGISTER}/caseType/${objectId(caseType)}`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { forfeitPayerRoleType: roleType },
			},
		)
		expect(patched.ok(), `set payer role -> ${patched.status()}`).toBeTruthy()
		const linked = await api.post(contacts, {
			headers: {
				requesttoken: token,
				'OCS-APIRequest': 'true',
				'Content-Type': 'application/json',
			},
			data: { userId: ADMIN, role: roleType, note: `${RUN_PREFIX} payer` },
		})
		expect(
			linked.ok(),
			`link the payer -> ${linked.status()} ${await linked.text()}`,
		).toBeTruthy()

		actId = objectId(
			await createObject(api, token, 'enforcementAction', {
				case: caseId,
				type: 'last_under_penaltypayment',
				behaviour: 'onverschillig',
				severity: 'aanzienlijk',
				status: 'opgelegd',
				penaltyPaymentAmount: 2500,
			}),
		)
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const fresh = await getRequestToken(api)
		token = fresh
		if (grants !== null) {
			await occRun(
				grants === ''
					? ['config:app:delete', 'shillinq', 'paymentActionApps']
					: [
							'config:app:set',
							'shillinq',
							'paymentActionApps',
							`--value=${grants}`,
						],
			)
		}
		if (adminEmail === '') {
			await setAdminEmail(api, '').catch(() => undefined)
		}
		if (caseId !== '') {
			for (const schema of ['PaymentRequest', 'ARInvoice']) {
				const rows = await (
					await api.get(
						`${OBJECTS}/${FINANCE}/${schema}?_limit=50&_search=${caseId}`,
						{
							headers: { 'OCS-APIREQUEST': 'true' },
						},
					)
				)
					.json()
					.catch(() => ({ results: [] }))
				for (const row of rows.results || []) {
					if (JSON.stringify(row.linkedObjects || []).includes(caseId)) {
						await api.delete(
							`${OBJECTS}/${FINANCE}/${schema}/${objectId(row)}`,
							{
								headers: {
									requesttoken: fresh,
									'OCS-APIREQUEST': 'true',
								},
							},
						)
					}
				}
			}
		}
		await cleanupRunObjects(api, fresh, ['enforcementAction', 'case', 'caseType'])
	})

	// @e2e case-money-is-configuration::a-forfeited-penalty-becomes-an-invoice-on-the-enforcement-case
	test('a forfeited penalty becomes an invoice on the enforcement case (REQ-DQM-005)', async ({
		page,
		request,
	}) => {
		const forfeited = await request.patch(
			`${OBJECTS}/${REGISTER}/enforcementAction/${actId}`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { status: 'verbeurd' },
			},
		)
		expect(
			forfeited.ok(),
			`mark forfeited -> ${forfeited.status()} ${await forfeited.text()}`,
		).toBeTruthy()

		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		const slot = page.getByRole('group', { name: 'case-payment-requests' })
		await expect(slot).toBeAttached({ timeout: 60_000 })
		await slot.scrollIntoViewIfNeeded()
		const panel = slot.getByTestId('shillinq-financial-documents-panel')
		await expect(panel).toBeVisible({ timeout: 60_000 })
		// One invoice, raised once, with the payment request behind it.
		const invoices = panel
			.locator('.shillinq-leaf__row')
			.filter({ hasText: /^\s*(Invoice|Factuur)\b/ })
		await expect(invoices).toHaveCount(1, { timeout: 30_000 })
		await expect(invoices.first()).toContainText(/2\.500,00/)
	})
})
