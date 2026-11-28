/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case's money lives in the finance app, and the case shows it there
 * (case-money-is-configuration REQ-DQM-001, REQ-DQM-005).
 *
 * The leges request is raised in shillinq directly, as its own payment flow
 * would; the penalty payout goes through dossiq's payout route, so the payable
 * shillinq keeps names its case through `linkedObjects` (REQ-DQM-002). The
 * case page then reads both through shillinq's financial documents panel.
 *
 * Without shillinq the panel is missing rather than empty, so the suite skips
 * on an install without it.
 *
 * @spec openspec/changes/archive/2026-11-28-case-money-is-configuration/specs/case-money-is-configuration/spec.md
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
import { PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

const APP = '/index.php/apps/dossiq/api'
const OBJECTS = '/index.php/apps/openregister/api/objects'
const FINANCE = 'shillinq'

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

let token = ''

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

/**
 * The case's statutory term, given dates that let a notice of default count.
 *
 * @param api    The API context.
 * @param caseId The case.
 * @return The term's id.
 */
async function lateStatutoryTerm(api: APIRequestContext, caseId: string): Promise<string> {
	const fields = {
		startDate: `${day(-60)}T09:00:00+00:00`,
		endDateCalculated: day(-3),
		endDateCurrent: day(-3),
		status: 'exceeded',
	}
	const terms = (await listObjects(api, 'deadlineInstance', { case: caseId })).filter(
		(term: any) => term.kind === 'statutory',
	)
	if (terms.length === 0) {
		return objectId(
			await createObject(api, token, 'deadlineInstance', { case: caseId, kind: 'statutory', ...fields }),
		)
	}
	const id = objectId(terms[0])
	const res = await api.patch(`${OBJECTS}/${REGISTER}/deadlineInstance/${id}`, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: fields,
	})
	expect(res.ok(), `patch deadlineInstance -> ${res.status()} ${await res.text()}`).toBeTruthy()
	return id
}

test.describe('Case money is configuration', () => {
	test.setTimeout(180_000)

	let caseId = ''
	let legesId = ''
	let payableId = ''
	const finance: string[] = []

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		test.skip(!(await financeInstalled(api)), 'shillinq is not installed: the panel is missing by design (REQ-DQM-001)')

		const caseType = await ensureCaseType(api, token)
		caseId = objectId(await seedCase(api, token, { title: 'Leges and a penalty on one case', caseType: caseType.id }))

		// The leges, paid, as shillinq's own payment flow leaves it.
		const leges = await api.post(`${OBJECTS}/${FINANCE}/PaymentRequest`, {
			headers: { requesttoken: token, 'OCS-APIREQUEST': 'true' },
			data: {
				amount: 75,
				currency: 'EUR',
				paymentGateway: 'mollie',
				state: 'captured',
				requestType: 'leges',
				subjectKind: 'object',
				description: 'Leges omgevingsvergunning',
				linkedObjects: [{ app: 'dossiq', type: 'case', register: REGISTER, schema: 'case', id: caseId }],
			},
		})
		expect(leges.ok(), `create leges -> ${leges.status()} ${await leges.text()}`).toBeTruthy()
		legesId = objectId(await leges.json())
		finance.push(`PaymentRequest/${legesId}`)

		// The penalty payout, prepared through dossiq's own route.
		const term = await lateStatutoryTerm(api, caseId)
		const notice = await createObject(api, token, 'noticeOfDefault', {
			deadlineInstance: term,
			receiptDate: day(-40),
			notificationChannel: 'post',
			validityStatus: 'valid',
		})
		const calculation = await createObject(api, token, 'penaltyPaymentCalculation', {
			noticeOfDefault: objectId(notice),
			deadlineInstance: term,
			startDate: day(-26),
			status: 'completed',
			cumulativeAmount: 35700,
			definitiveAmount: 35700,
		})
		const payout = await api.post(`${APP}/accruing-amounts/${objectId(calculation)}/payout`, {
			headers: { requesttoken: token, 'OCS-APIREQUEST': 'true' },
			data: { accountHolderName: 'J. de Vries', iban: 'NL91ABNA0417164300' },
		})
		expect(payout.status(), await payout.text()).toBe(201)
		const body = await payout.json()
		payableId = String(body.payableId ?? '')
		if (body.id && !body.payableId) {
			trackCreatedObject('dwangsomUitbetaling', String(body.id))
		}
		if (payableId !== '') {
			finance.push(`InboundPayable/${payableId}`)
		}
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const fresh = await getRequestToken(api)
		for (const ref of finance) {
			await api.delete(`${OBJECTS}/${FINANCE}/${ref}`, { headers: { requesttoken: fresh, 'OCS-APIREQUEST': 'true' } })
		}
		await cleanupRunObjects(api, fresh, [
			'dwangsomUitbetaling',
			'penaltyPaymentCalculation',
			'noticeOfDefault',
			'deadlineInstance',
			'case',
		])
	})

	test('the payout reaches finance as a payable of the case (REQ-DQM-002)', async () => {
		expect(payableId, 'with shillinq installed the payout is kept by finance').not.toBe('')
	})

	test('a handler sees the leges and the penalty on one case (REQ-DQM-001)', async ({ page }) => {
		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		// The widget mounts its leaf when its slot scrolls into view.
		const slot = page.getByRole('group', { name: 'case-payment-requests' })
		await expect(slot).toBeAttached({ timeout: 60_000 })
		await slot.scrollIntoViewIfNeeded()
		const panel = slot.getByTestId('shillinq-financial-documents-panel')
		await expect(panel).toBeVisible({ timeout: 60_000 })
		await expect(panel.getByTestId(`shillinq-financial-document-${legesId}`)).toBeVisible({ timeout: 30_000 })
		await expect(panel.getByTestId(`shillinq-financial-document-${payableId}`)).toBeVisible()
		await expect(panel.locator('.shillinq-leaf__row')).toHaveCount(2)
		for (const row of await panel.locator('.shillinq-leaf__state').all()) {
			await expect(row).not.toBeEmpty()
		}
	})
})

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
		const before = await occRun(['config:app:get', 'shillinq', 'paymentActionApps'])
		const previous = before.code === 0 ? before.output.trim() : ''
		let parsed: Record<string, string[]>
		try {
			parsed = previous === '' ? {} : JSON.parse(previous)
		} catch {
			parsed = {}
		}
		const apps = new Set([...(parsed['payment.request'] || []), 'dossiq'])
		parsed['payment.request'] = [...apps]
		const set = await occRun(['config:app:set', 'shillinq', 'paymentActionApps', `--value=${JSON.stringify(parsed)}`])
		expect(set.code, set.output).toBe(0)
		return previous
	}

	/**
	 * Set the admin's email address, which the payer link carries.
	 *
	 * @param api   The API context.
	 * @param email The address.
	 */
	async function setAdminEmail(api: APIRequestContext, email: string): Promise<void> {
		const res = await api.put(OCS_USER, {
			headers: { 'OCS-APIREQUEST': 'true', requesttoken: token },
			form: { key: 'email', value: email },
		})
		expect(res.ok(), `set email -> ${res.status()} ${await res.text()}`).toBeTruthy()
	}

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		test.skip(!(await financeInstalled(api)), 'shillinq is not installed: nothing is raised without it (REQ-DQM-005)')

		grants = await grantPaymentRequest()

		const me = await api.get(`${OCS_USER}?format=json`, { headers: { 'OCS-APIREQUEST': 'true' } })
		adminEmail = String((await me.json())?.ocs?.data?.email ?? '')
		if (adminEmail === '') {
			await setAdminEmail(api, 'handhaving-e2e@example.org')
		}

		const administrations = await api.get(`${OBJECTS}/${FINANCE}/Administration?_limit=1`, {
			headers: { 'OCS-APIREQUEST': 'true' },
		})
		const administration = objectId(((await administrations.json()).results || [])[0] || {})
		expect(administration, 'shillinq ships a default administration').not.toBe('')

		// The payer's role type: the first of the case's link vocabulary.
		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Forfeit raises an invoice`,
			identifier: `${RUN_PREFIX.toLowerCase()}-forfeit-invoice`,
			isDraft: false,
			forfeitRaisesInvoice: true,
			forfeitAdministration: administration,
			forfeitRequestType: 'dwangsom',
		})
		caseId = objectId(await seedCase(api, token, { title: 'Penalty forfeited on the enforcement case', caseType: objectId(caseType) }))

		const contacts = `${OBJECTS}/${REGISTER}/case/${caseId}/contacts`
		const vocabulary = await (await api.get(contacts, { headers: { 'OCS-APIREQUEST': 'true' } })).json()
		const roleType = String(vocabulary?.roles?.[0]?.key ?? '')
		expect(roleType, 'the instance declares role types').not.toBe('')
		const patched = await api.patch(`${OBJECTS}/${REGISTER}/caseType/${objectId(caseType)}`, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { forfeitPayerRoleType: roleType },
		})
		expect(patched.ok(), `set payer role -> ${patched.status()}`).toBeTruthy()
		const linked = await api.post(contacts, {
			headers: { requesttoken: token, 'OCS-APIRequest': 'true', 'Content-Type': 'application/json' },
			data: { userId: ADMIN, role: roleType, note: `${RUN_PREFIX} payer` },
		})
		expect(linked.ok(), `link the payer -> ${linked.status()} ${await linked.text()}`).toBeTruthy()

		actId = objectId(await createObject(api, token, 'handhavingsactie', {
			case: caseId,
			type: 'last_under_penaltypayment',
			behaviour: 'onverschillig',
			severity: 'aanzienlijk',
			status: 'opgelegd',
			penaltyPaymentAmount: 2500,
		}))
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const fresh = await getRequestToken(api)
		token = fresh
		if (grants !== null) {
			await occRun(grants === ''
				? ['config:app:delete', 'shillinq', 'paymentActionApps']
				: ['config:app:set', 'shillinq', 'paymentActionApps', `--value=${grants}`])
		}
		if (adminEmail === '') {
			await setAdminEmail(api, '').catch(() => undefined)
		}
		if (caseId !== '') {
			for (const schema of ['PaymentRequest', 'ARInvoice']) {
				const rows = await (await api.get(`${OBJECTS}/${FINANCE}/${schema}?_limit=50&_search=${caseId}`, {
					headers: { 'OCS-APIREQUEST': 'true' },
				})).json().catch(() => ({ results: [] }))
				for (const row of rows.results || []) {
					if (JSON.stringify(row.linkedObjects || []).includes(caseId)) {
						await api.delete(`${OBJECTS}/${FINANCE}/${schema}/${objectId(row)}`, {
							headers: { requesttoken: fresh, 'OCS-APIREQUEST': 'true' },
						})
					}
				}
			}
		}
		await cleanupRunObjects(api, fresh, ['handhavingsactie', 'case', 'caseType'])
	})

	test('a forfeited penalty becomes an invoice on the enforcement case (REQ-DQM-005)', async ({ page, request }) => {
		const forfeited = await request.patch(`${OBJECTS}/${REGISTER}/handhavingsactie/${actId}`, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { status: 'verbeurd' },
		})
		expect(forfeited.ok(), `mark forfeited -> ${forfeited.status()} ${await forfeited.text()}`).toBeTruthy()

		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		const slot = page.getByRole('group', { name: 'case-payment-requests' })
		await expect(slot).toBeAttached({ timeout: 60_000 })
		await slot.scrollIntoViewIfNeeded()
		const panel = slot.getByTestId('shillinq-financial-documents-panel')
		await expect(panel).toBeVisible({ timeout: 60_000 })
		// One invoice, raised once, with the payment request behind it.
		const invoices = panel.locator('.shillinq-leaf__row').filter({ hasText: /^\s*(Invoice|Factuur)\b/ })
		await expect(invoices).toHaveCount(1, { timeout: 30_000 })
		await expect(invoices.first()).toContainText(/2\.500,00/)
	})
})
