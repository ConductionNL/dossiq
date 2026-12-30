/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * grant-cases-from-application-to-settlement task 3.1: both scenarios of
 * REQ-SUB-CASE-01 (a handler runs a grant from its case page).
 *
 * Each scenario is proven in two halves:
 *
 *  - THE ROUTES THE ACTIONS CALL. The requirement says every action "SHALL use
 *    the existing grant routes", and those routes are live:
 *    `POST /api/subsidies/uitvoeringen/{uitvoeringId}/tussenrapportages`,
 *    `POST /api/subsidies/tussenrapportages/{reportId}/beoordelen` and
 *    `POST /api/subsidies/vaststellingen/{determinationId}/vast`. They run
 *    here against a grant chain seeded on a case (case <- subsidieAanvraag <-
 *    subsidieUitvoering), and the settlement is read back through
 *    `GET /api/cases/{caseId}/settlements`, the endpoint the case page's
 *    Settlement card reads.
 *  - THE CASE PAGE (board DqGrant). The page halves run on the subsidie
 *    package's case type, the one that sets `grantChain` and lists the grant
 *    cards in its overviewCards: the header actions `interim-report-record`,
 *    `interim-report-assess`, `grant-settle` and `grant-recover` open their
 *    dialogs, and the Interim reports, Settlement and Recovery cards
 *    (`case-grant-interim-reports`, `case-settlement`, `case-grant-recovery`,
 *    drawn on the simple layout's Overview) read the result back. The package
 *    is installed when the instance lacks it, except on a shared instance,
 *    where the page halves skip.
 *
 * Settling writes nothing to the case's costs (decision 258, ADR-081): the
 * settled amount stays on the vaststelling, which is what is asserted.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { IS_SHARED_INSTANCE } from './base-url.ts'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

/** dossiq's grant routes. */
const SUBSIDIES = `/index.php/apps/${REGISTER}/api/subsidies`

/** dossiq's package catalogue and settings. */
const PACKAGES = `/index.php/apps/${REGISTER}/api/packages`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

/** The package whose case type sets grantChain (lib/Settings/packages/subsidie). */
const PACKAGE_ID = 'subsidie'

/** The figures of the settlement scenario, in euro. */
const GRANTED = 50_000
const ADVANCES = 40_000
const SETTLED = 35_000

let api: APIRequestContext
let token = ''

/** The subsidie package's case type, or '' when the page halves skip. */
let grantCaseTypeId = ''
let skipReason = ''
let menuBefore = ''

/**
 * Save the menu structure setting.
 *
 * @param value 'simple' or 'full'.
 */
async function saveMenuStructure(value: string): Promise<void> {
	const saved = await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: value },
	})
	expect(saved.status(), `POST /api/settings menu_structure=${value}`).toBe(200)
}

/**
 * The case type of the subsidie package, installing the package when the
 * instance lacks it (never on a shared instance).
 *
 * @return The case type id, or '' with skipReason set.
 */
async function subsidieCaseType(): Promise<string> {
	const catalogue = await api.get(PACKAGES, { headers: { requesttoken: token } })
	expect(catalogue.ok(), `package catalogue -> ${catalogue.status()}`).toBeTruthy()
	const entry = ((await catalogue.json()).results as any[]).find(
		(row) => row.id === PACKAGE_ID,
	)
	if (!entry?.installed) {
		if (IS_SHARED_INSTANCE) {
			skipReason =
				'the subsidie package is not installed on this shared instance, and installing it would write its case type into the register everybody works in'
			return ''
		}
		const installed = await api.post(`${PACKAGES}/${PACKAGE_ID}/install`, {
			headers: { requesttoken: token },
		})
		expect(installed.status(), await installed.text()).toBe(200)
	}
	const found = await api.get(
		`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?grantChain=true&_limit=20`,
		{
			headers: { requesttoken: token },
		},
	)
	expect(found.ok(), `grantChain case types -> ${found.status()}`).toBeTruthy()
	const types = ((await found.json()).results ?? []) as any[]
	const type = types.find((row) => row.grantChain === true && row.isDraft !== true)
	expect(
		type,
		'the subsidie package writes a published case type with grantChain',
	).toBeTruthy()

	return objectId(type)
}

/**
 * Headers for a CSRF-protected dossiq write.
 *
 * @return The headers.
 */
function writeHeaders(): Record<string, string> {
	return {
		requesttoken: token,
		'OCS-APIRequest': 'true',
		'Content-Type': 'application/json',
	}
}

/**
 * A granted subsidy on a fresh case: application, decision and execution.
 *
 * @param label      A label after the run prefix.
 * @param caseTypeId The case type of the case; a throwaway one when empty.
 * @return The ids along the chain.
 */
async function grantedSubsidy(
	label: string,
	caseTypeId = '',
): Promise<{ caseId: string; applicationId: string; executionId: string }> {
	const caseType =
		caseTypeId !== '' ? { id: caseTypeId } : await ensureCaseType(api, token)
	const caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} grant ${label}`,
			caseType: caseType.id,
		}),
	)
	const applicationId = objectId(
		await createObject(api, token, 'subsidieAanvraag', {
			case: caseId,
			aanvraagnummer: `${RUN_PREFIX}-${label}`,
			subsidyScheme: caseType.id,
			requestedAmount: GRANTED,
			status: 'granted',
		}),
	)
	const decisionId = objectId(
		await createObject(api, token, 'subsidieBeschikking', {
			subsidieaanvraag: applicationId,
			beschikkingnummer: `${RUN_PREFIX}-${label}-B`,
			beschikkingtype: 'verleningsbeschikking',
			grantedAmount: GRANTED,
			status: 'granted',
		}),
	)
	const executionId = objectId(
		await createObject(api, token, 'subsidieUitvoering', {
			subsidieaanvraag: applicationId,
			subsidyDecision: decisionId,
			status: 'in_execution',
			betaaldeVoorschotten: String(ADVANCES),
		}),
	)

	return { caseId, applicationId, executionId }
}

test.describe('A handler runs a grant from its case page', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		grantCaseTypeId = await subsidieCaseType()
		if (grantCaseTypeId !== '') {
			// The grant cards are drawn on the simple layout's Overview (DqGrant).
			const current = await api.get(SETTINGS_API, {
				headers: { 'OCS-APIRequest': 'true' },
			})
			const body = await current.json()
			menuBefore = String((body.config ?? body).menu_structure ?? '')
			await saveMenuStructure('simple')
		}
	})

	test.afterAll(async () => {
		if (menuBefore !== '') {
			await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
		}
		await cleanupRunObjects(api, token, [
			'terugvordering',
			'subsidieVaststelling',
			'interimReport',
			'subsidieUitvoering',
			'subsidieBeschikking',
			'subsidieAanvraag',
			'case',
		])
		await api?.dispose()
	})

	// @e2e openspec/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
	test('an interim report is recorded and assessed as sufficient through the grant routes', async () => {
		const { caseId, applicationId, executionId } =
			await grantedSubsidy('interim')

		const recorded = await api.post(
			`${SUBSIDIES}/uitvoeringen/${executionId}/tussenrapportages`,
			{
				headers: writeHeaders(),
				data: {
					rapportagenummer: `${RUN_PREFIX}-TR-1`,
					rapportagePeriodStart: '2026-01-01',
					rapportagePeriodEnd: '2026-06-30',
					substantiveProgress: 'Activiteiten volgens plan uitgevoerd.',
				},
			},
		)
		const recordedBody = await recorded.json().catch(() => ({}))
		expect(recorded.status(), `record -> ${JSON.stringify(recordedBody)}`).toBe(
			201,
		)
		const reportId = trackCreatedObject('interimReport', objectId(recordedBody))
		expect(reportId, 'the recorded report has an id').not.toBe('')

		const assessed = await api.post(
			`${SUBSIDIES}/tussenrapportages/${reportId}/beoordelen`,
			{
				headers: writeHeaders(),
				data: { beoordelingsoordeel: 'voldoende' },
			},
		)
		const assessedBody: any = await assessed.json().catch(() => ({}))
		expect(assessed.status(), `assess -> ${JSON.stringify(assessedBody)}`).toBe(
			200,
		)
		expect(assessedBody.status).toBe('approved')
		expect(assessedBody.beoordelingsoordeel).toBe('voldoende')

		// Read back from the store: the assessment reached it, and the report
		// hangs off this case through its execution and application.
		const report = await showObject(api, 'interimReport', reportId)
		expect(report.beoordelingsoordeel, 'the assessment is stored').toBe(
			'voldoende',
		)
		expect(
			String(report.assessor ?? ''),
			'the assessor comes from the session',
		).not.toBe('')
		expect(report.subsidieuitvoering).toBe(executionId)
		const execution = await showObject(api, 'subsidieUitvoering', executionId)
		expect(execution.subsidieaanvraag).toBe(applicationId)
		const application = await showObject(api, 'subsidieAanvraag', applicationId)
		expect(application.case, 'the report is linked to the case').toBe(caseId)

		// Board DqGrant 'Ontvangen 15 jul': the store stamped the day the report
		// came in (interimReport.receivedAt), and the case reads it as receivedOn.
		expect(
			String(report.receivedAt ?? ''),
			'the report carries the day it came in',
		).toMatch(/^\d{4}-\d{2}-\d{2}/)
		const accountability = await api.get(
			`/index.php/apps/${REGISTER}/api/cases/${caseId}/grant-accountability`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		const accounted: any = await accountability.json()
		expect(
			accounted.interimReports?.[0]?.receivedOn,
			'the case reads the received day',
		).toBe(String(report.receivedAt).slice(0, 10))
	})

	// @e2e openspec/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
	test('the handler records and assesses the report from the case page and the history shows both', async ({
		page,
	}) => {
		test.skip(grantCaseTypeId === '', skipReason)

		const { caseId } = await grantedSubsidy('interim-page', grantCaseTypeId)
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const number = `${RUN_PREFIX}-TRP-1`
		await clickHeaderAction(page, 'cn-action-interim-report-record')
		const record = page.getByTestId('interim-report-record')
		await expect(record).toBeVisible()
		await record.getByLabel('Report number').fill(number)
		await record
			.getByLabel('Progress')
			.fill('Activiteiten volgens plan uitgevoerd.')
		await record.getByTestId('interim-report-record-submit').click()
		await expect(record).toBeHidden({ timeout: 20_000 })

		await clickHeaderAction(page, 'cn-action-interim-report-assess')
		const assess = page.getByTestId('interim-report-assess')
		await expect(assess).toBeVisible()
		await expect(assess.getByText(/voldoende/i).first()).toBeVisible()
		await assess.getByTestId('interim-report-assess-submit').click()
		await expect(assess).toBeHidden({ timeout: 20_000 })

		// The Interim reports card (DqGrant, Verantwoording en vaststelling) reads
		// the report back with its assessment. The case page mounts a card when its
		// slot scrolls into view, so scroll to it first.
		await page.reload(PAGE_LOAD)
		// DqGrant: the reports stand on their own tab, "Rapportages 1". The board
		// strip folds tabs that do not fit under More (CnTabs fitWidth), so the
		// shared helper opens it wherever it sits.
		await openCaseTab(page, /^Reports\b/)
		const cardTitle = page
			.getByText('Interim reports', { exact: true })
			.filter({ visible: true })
			.first()
		await cardTitle.scrollIntoViewIfNeeded()
		const row = page.getByRole('row').filter({ hasText: number })
		await expect(row).toBeVisible({ timeout: 20_000 })
		await expect(row).toContainText(/voldoende/i)
		// The card's pill reads the board's word for an approved report (DqGrant
		// 'Akkoord', manifest case-grant-interim-reports pill labels).
		await expect(row).toContainText(/Agreed|Akkoord/)
		await page.screenshot({ path: test.info().outputPath('interim-card.png') })

		// The history shows both steps, as Documenten entries naming the report.
		await openCaseTab(page, /^History\b/)
		await expect(
			page.getByText('Interim report received', { exact: false }).first(),
		).toBeVisible({ timeout: 20_000 })
		await expect(
			page.getByText(/Interim report assessed as voldoende/).first(),
		).toBeVisible()
		await expect(
			page.getByText(number).filter({ visible: true }).first(),
		).toBeVisible()
		await page.screenshot({
			path: test.info().outputPath('interim-history.png'),
		})
	})

	// @e2e openspec/specs/subsidieverlening-keten/spec.md#scenario-settling-lower-than-granted-starts-a-recovery
	test('settling 35.000 of a 50.000 grant with 40.000 advanced proposes a 5.000 recovery', async () => {
		const { caseId, executionId } = await grantedSubsidy('settle')
		const determinationId = objectId(
			await createObject(api, token, 'subsidieVaststelling', {
				subsidieuitvoering: executionId,
				actualCostTotal: SETTLED,
				status: 'draft',
			}),
		)

		const res = await api.post(
			`${SUBSIDIES}/vaststellingen/${determinationId}/vast`,
			{
				headers: writeHeaders(),
				data: {
					grantedAmount: GRANTED,
					werkelijkeKosten: SETTLED,
					totaalVoorschotten: ADVANCES,
				},
			},
		)
		const body: any = await res.json().catch(() => ({}))
		expect(res.status(), `settle -> ${JSON.stringify(body)}`).toBe(200)

		const recovery = body.terugvordering
		expect(recovery, 'a recovery is proposed').toBeTruthy()
		trackCreatedObject('terugvordering', objectId(recovery))
		expect(
			Number(recovery.amount),
			'for the advances above the settled amount',
		).toBe(ADVANCES - SETTLED)
		expect(recovery.status, 'proposed, awaiting the manager, not imposed').toBe(
			'draft',
		)
		expect(recovery.subsidieuitvoering, 'on this grant').toBe(executionId)

		expect(Number(body.determination?.determinedAmount)).toBe(SETTLED)
		expect(body.determination?.recoveryTrigger).toBe(true)

		// The case page's Settlement card reads this endpoint.
		// The case page reads it through @nextcloud/axios, which sends the
		// request token; the controller is CSRF-checked like every dossiq read.
		const overview = await api.get(
			`/index.php/apps/${REGISTER}/api/cases/${caseId}/settlements`,
			{
				headers: { requesttoken: token },
			},
		)
		expect(overview.status(), await overview.text()).toBe(200)
		const settlements = ((await overview.json()).settlements ?? []) as any[]
		const row = settlements.find((s) => s.id === determinationId)
		expect(
			row,
			`the settlement shows on the case: ${JSON.stringify(settlements)}`,
		).toBeTruthy()
		expect(row.determinedAmount).toBe(SETTLED)
		expect(row.recovery, 'the case reads that a recovery follows').toBe(true)
		expect(row.status).toBe('determined')
	})

	// @e2e openspec/specs/subsidieverlening-keten/spec.md#scenario-settling-lower-than-granted-starts-a-recovery
	test('the handler settles from the case page and the proposed recovery shows on the case', async ({
		page,
	}) => {
		test.skip(grantCaseTypeId === '', skipReason)

		const { caseId, executionId } = await grantedSubsidy(
			'settle-page',
			grantCaseTypeId,
		)
		trackCreatedObject(
			'subsidieVaststelling',
			objectId(
				await createObject(api, token, 'subsidieVaststelling', {
					subsidieuitvoering: executionId,
					actualCostTotal: SETTLED,
					status: 'draft',
				}),
			),
		)
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		// Settling is the subsidie case type's primary button (board DqGrant: the
		// primaryAction of the package's case type), not an entry of the More menu.
		await page.getByRole('button', { name: 'Settle grant' }).click()
		const settle = page.getByTestId('grant-settle')
		await expect(settle).toBeVisible()
		await settle.getByLabel('Granted amount').fill(String(GRANTED))
		await settle.getByLabel('Actual costs').fill(String(SETTLED))
		await settle.getByLabel('Advances paid').fill(String(ADVANCES))
		await settle.getByTestId('grant-settle-submit').click()
		await expect(settle).toBeHidden({ timeout: 20_000 })

		// The Settlement and Recovery cards (DqGrant, Verantwoording en
		// vaststelling) read the settled amount and the proposed recovery back.
		await page.reload(PAGE_LOAD)
		await openCaseTab(page, /^Reports\b/)
		await page
			.getByText('Settlement', { exact: true })
			.filter({ visible: true })
			.first()
			.scrollIntoViewIfNeeded()
		const settled = page
			.getByRole('row')
			.filter({ hasText: '€35,000.00' })
			.filter({ hasText: 'Settled' })
		await expect(settled, 'the settlement reads settled at 35.000').toBeVisible({
			timeout: 20_000,
		})
		await expect(
			settled,
			'a settled settlement carries the day it was settled',
		).not.toContainText('Not yet')
		await page
			.getByText('Recovery', { exact: true })
			.filter({ visible: true })
			.first()
			.scrollIntoViewIfNeeded()
		const proposed = page.getByRole('row').filter({ hasText: '€5,000.00' })
		await expect(
			proposed,
			'a recovery of 5.000 is proposed on the case',
		).toBeVisible({ timeout: 20_000 })
		await expect(proposed).toContainText('Proposed')
		await page.screenshot({
			path: test.info().outputPath('settle-recovery.png'),
		})

		// The manager imposes the proposed recovery (header action grant-recover).
		await clickHeaderAction(page, 'cn-action-grant-recover')
		const recover = page.getByTestId('grant-recover')
		await expect(recover).toBeVisible()
		await expect(recover.getByTestId('grant-recover-summary')).toContainText(
			/5[.,]000/,
		)
		await recover.getByTestId('grant-recover-submit').click()
		await expect(recover).toBeHidden({ timeout: 20_000 })
		await page.reload(PAGE_LOAD)
		await openCaseTab(page, /^Reports\b/)
		await page
			.getByText('Recovery', { exact: true })
			.filter({ visible: true })
			.first()
			.scrollIntoViewIfNeeded()
		const imposed = page.getByRole('row').filter({ hasText: '€5,000.00' })
		await expect(imposed).toBeVisible({ timeout: 20_000 })
		await expect(imposed).toContainText('Imposed')
		await page.screenshot({
			path: test.info().outputPath('recovery-imposed.png'),
		})
	})
})
