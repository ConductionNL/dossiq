/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Communication tab: every call, visit and message logged on one case.
 *
 * `contactmoment` was the KCC workplace's schema alone. It carried
 * `relatedCases`, a LIST, and a list cannot be an object-list filter, so no
 * case page could show a case's contacts at all. `contactmoment.case` is the
 * single reference the filter needs, and this spec is what tells a working
 * filter apart from the two things that look exactly like it: a widget whose
 * query 404s, and a case that genuinely has no contacts. Both render the same
 * empty state, so the seeded rows are asserted by their own text and the
 * saved object is read back over the API rather than inferred from the page.
 *
 * Locale: nothing forces the language of the E2E instance, so tab and button
 * names are matched in either locale the app ships, the way the sibling
 * case-detail specs do. Rows are matched on their run-prefixed summary, which
 * is data this spec wrote and no translation touches.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	adoptableCaseTypes,
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

/**
 * The fields the Log contact dialog asks a handler to fill, by test id.
 * Since parties-and-contact-moments-consume-pipelinq 2.5 the action opens
 * LogContactDialog, which posts to dossiq's case route so ContactMomentService
 * runs (and appends to pipelinq), rather than the manifest form that saved
 * past it.
 */
const FORM_FIELDS = [
	'log-contact-channel',
	'log-contact-direction',
	'log-contact-start',
	'log-contact-summary',
	'log-contact-caller',
	'log-contact-visible',
]

/**
 * The KCC fields the form must NOT ask for. They are seeded through the
 * action's `props` and written without ever being rendered, which is the
 * whole point: a handler logging a call does not know what a
 * `identificationMethod` is.
 */
const KCC_FIELDS = [
	'log-contact-identificationMethod',
	'log-contact-nature',
	'log-contact-kccEmployeeId',
	'log-contact-case',
]

const EARLIER_SUMMARY = `${RUN_PREFIX} called about the hearing date`
const LATER_SUMMARY = `${RUN_PREFIX} e-mailed the inspection report`
const OTHER_SUMMARY = `${RUN_PREFIX} another case entirely`
const TYPED_SUMMARY = `${RUN_PREFIX} asked about the hearing date`

const EARLIER_START = '2026-05-04T09:12:00+00:00'
const LATER_START = '2026-05-06T14:30:00+00:00'

let api: APIRequestContext
let token: string
let caseTypeId = ''
/** The case the tab is read on: two contacts. */
let caseId = ''
/** A second case with one contact of its own, which must never show up. */
let otherCaseId = ''
/** A case with no contacts at all. */
let emptyCaseId = ''
/** A case the form writes to, kept apart so the logged row is unambiguous. */
let formCaseId = ''

/**
 * Seed one contact moment through the API.
 *
 * The API path goes through ContactMomentController, so the KCC fields are
 * spelled out here rather than left to the form's `props`.
 *
 * @param onCase    The case id the contact is about.
 * @param summary   The summary, carrying RUN_PREFIX so teardown finds it.
 * @param channel   The notification channel.
 * @param direction inbound or outbound.
 * @param startTime ISO start time.
 */
async function seedContact(
	onCase: string,
	summary: string,
	channel: string,
	direction: string,
	startTime: string,
): Promise<string> {
	const created = await createObject(api, token, 'contactmoment', {
		notificationChannel: channel,
		direction,
		startTime,
		summary,
		identificationMethod: 'non_geidentificeerd',
		kccEmployeeId: 'admin',
		nature: 'informatieverzoek',
		case: onCase,
		relatedCases: [onCase],
	})
	return objectId(created)
}

/**
 * Open a case and switch to its Communication tab.
 *
 * The tab panels are LAZY: the widget does not mount, and therefore does not
 * query, until its tab is opened. Without the click every assertion below
 * would time out on an unmounted panel and read as a broken filter.
 *
 * @param page The Playwright page.
 * @param id   The case id to open.
 */
async function openCommunicationTab(page, id: string) {
	await page.goto(`/apps/${REGISTER}/cases/${id}`)
	await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 30_000 })

	// The default case page (menu_structure `simple`, board DqZaakContact)
	// draws the Contact tab as the conversation with the resident: one
	// `cn-conversation-thread` whose messages are `cn-conversation-message`,
	// read from the case's contact moments. The object-list section this suite
	// first read (`cn-section-case-communication`) is only in the `full`
	// structure's manifest.
	await dismissSupportDialog(page)
	await openCaseTab(page, /^Contact\b/)
	const thread = page
		.locator('.cn-tabs__content > [role="tabpanel"]:not([hidden])')
		.getByTestId('cn-conversation-thread')
	await expect(
		thread,
		'the conversation with the resident did not render inside the Contact tab',
	).toBeVisible({ timeout: 30_000 })
	return thread
}

/**
 * The messages of the conversation thread.
 *
 * @param thread The conversation thread.
 */
function messages(thread) {
	return thread.getByTestId('cn-conversation-message')
}

/**
 * Open the Log contact form from the case page header.
 *
 * The page header draws Record contact (REQ-KWZ-13's Log contact) as its own
 * quick button, not as an entry of the header's Actions menu.
 *
 * @param page The page, already on the case.
 */
async function openLogContact(page) {
	await dismissSupportDialog(page)
	const entry = page.getByTestId('cn-detail-page-quick-log-contact')
	await expect(entry).toBeVisible({ timeout: 20_000 })
	await entry.click()
}

test.describe('Case detail — the Communication tab', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		// REUSE a seeded case type. The `case` schema is archival, so a case
		// cannot be deleted by a user; creating a case type here and deleting
		// it in teardown would leave every case pointing at a type that is
		// gone, which reddens unrelated specs.
		const caseTypes = await adoptableCaseTypes(api)
		expect(
			caseTypes.length,
			'the instance must ship at least one PUBLISHED case type — adoptableCaseTypes() excludes drafts (isDraft !== false) and fixture-owned rows',
		).toBeGreaterThan(0)
		caseTypeId = objectId(caseTypes[0])

		const seeded = await Promise.all([
			seedCase(api, token, {
				title: `${RUN_PREFIX} Communication`,
				caseType: caseTypeId,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Communication other`,
				caseType: caseTypeId,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Communication empty`,
				caseType: caseTypeId,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Communication form`,
				caseType: caseTypeId,
			}),
		])
		;[caseId, otherCaseId, emptyCaseId, formCaseId] = seeded.map(objectId)

		// Seeded in the wrong order on purpose: the list must sort on
		// `startTime`, not on the order the rows were written.
		await seedContact(caseId, EARLIER_SUMMARY, 'phone', 'inbound', EARLIER_START)
		await seedContact(caseId, LATER_SUMMARY, 'email', 'outbound', LATER_START)
		await seedContact(
			otherCaseId,
			OTHER_SUMMARY,
			'balie',
			'inbound',
			LATER_START,
		)
	})

	test.afterAll(async () => {
		if (!api) return
		// Contact moments only. The cases are archival and cannot be removed by
		// a user; they carry the family prefix, so global-setup's residue sweep
		// takes them before the next run rather than this teardown failing on
		// a 403 it was never going to win.
		await cleanupRunObjects(api, token, ['contactmoment'])
		await api.dispose()
	})

	// @e2e openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#the-tab-lists-the-cases-contacts
	test('the tab lists this case contacts and not another case one', async ({
		page,
	}) => {
		const widget = await openCommunicationTab(page, caseId)

		const rows = messages(widget)
		await expect(rows).toHaveCount(2, { timeout: 20_000 })

		// The four columns the spec names, read off the row that holds the
		// inbound phone call.
		const call = rows.filter({ hasText: EARLIER_SUMMARY })
		await expect(call).toHaveCount(1)
		await expect(call).toContainText(/phone/i)
		await expect(call).toContainText(/inbound|incoming/i)
		// The date column renders the start time. A date in the current year
		// reads without its year ("May 4", "4 mei"), so the day and month prove
		// the cell is bound.
		await expect(call).toContainText(/May 4|4 mei|2026/i)

		const mail = rows.filter({ hasText: LATER_SUMMARY })
		await expect(mail).toHaveCount(1)
		await expect(mail).toContainText(/e-?mail/i)
		await expect(mail).toContainText(/outbound|outgoing/i)

		// The other case's contact exists and is filtered out. Without the
		// filter this widget would list every contact moment on the instance,
		// which on a demo-seeded install still looks plausible.
		await expect(widget.getByText(OTHER_SUMMARY)).toHaveCount(0)
	})

	// @e2e openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#newest-first
	test('the newest contact is the first row', async ({ page }) => {
		const widget = await openCommunicationTab(page, caseId)
		await expect(messages(widget)).toHaveCount(2, {
			timeout: 20_000,
		})

		const texts = await messages(widget).allInnerTexts()
		const later = texts.findIndex((t) => t.includes(LATER_SUMMARY))
		const earlier = texts.findIndex((t) => t.includes(EARLIER_SUMMARY))
		expect(later, `rows: ${texts.join(' | ')}`).toBe(0)
		expect(earlier).toBe(1)
	})

	// @e2e openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#an-empty-case-still-shows-the-list
	test('a case without contacts shows the tab and its empty state', async ({
		page,
	}) => {
		// A widget whose query fails renders an empty state too, so the
		// REQUEST is asserted beside the text. Without it this test passes on
		// a 404 and the tab looks correct while showing nothing it should.
		const statuses: number[] = []
		page.on('response', (r) => {
			if (r.url().includes('/objects/dossiq/contactmoment')) {
				statuses.push(r.status())
			}
		})

		const widget = await openCommunicationTab(page, emptyCaseId)

		await expect(widget).toContainText(
			/No contact logged on this case yet|Nog geen contact vastgelegd op deze zaak/,
			{ timeout: 20_000 },
		)
		await expect
			.poll(() => statuses.length, { timeout: 20_000 })
			.toBeGreaterThan(0)
		expect(
			statuses.every((s) => s < 400),
			`contactmoment queries: ${statuses.join(',')}`,
		).toBe(true)
	})

	// @e2e openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#the-form-does-not-ask-for-the-kcc-fields
	// @e2e openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#the-form-never-asks-which-case
	test('the Log contact form asks for five fields and none of the KCC ones', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${formCaseId}`)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})

		await openLogContact(page)

		const dialog = page.locator('[data-testid="log-contact-dialog"]')
		await expect(dialog).toBeVisible({ timeout: 20_000 })

		for (const key of FORM_FIELDS) {
			await expect(
				dialog.locator(`[data-testid="${key}"]`),
				`the dialog should ask for ${key}`,
			).toHaveCount(1)
		}
		// The KCC fields and `case` are filled by ContactMomentService and the
		// route: the handler opened the dialog FROM the case, so being asked
		// which case it is about would be the dialog forgetting.
		for (const key of KCC_FIELDS) {
			await expect(
				dialog.locator(`[data-testid="${key}"]`),
				`${key} is filled by the server, never asked`,
			).toHaveCount(0)
		}
	})

	// @e2e openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#a-contact-logged-on-the-case-carries-the-case
	// @e2e openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#a-logged-call-shows-up-in-the-list
	// 🔴 AND THE SECOND CLAUSE OF THE TWO FORM SCENARIOS, which is why they are
	// cited HERE as well as on the form test above. Each of them is two
	// sentences, and the form test can only ever reach the first:
	//
	//   the-form-does-not-ask-for-the-kcc-fields
	//     THEN it SHALL NOT ask for the identification method, the nature or
	//          the KCC employee            <- the form test, KCC_FIELDS count 0
	//     AND  the saved contact SHALL still carry the signed-in user as
	//          `kccEmployeeId`             <- here, and nowhere else
	//   the-form-never-asks-which-case
	//     THEN it SHALL NOT ask which case <- the form test, `case` count 0
	//     AND  the saved contact SHALL still carry the open case in `case`
	//                                      <- here
	//
	// The form test saves nothing, so on its own each citation claimed a
	// scenario it proved half of. Two tests citing one scenario is the right
	// shape when they prove DIFFERENT clauses; it is only double-counting when
	// the second proves less of the same thing.
	//
	// ✅ MUTATION CHECK RUN 2026-09-12, with `tests/e2e/helpers/mutate-bundle.ts`
	// against a private disposable instance. The manifest seeds the token, so
	// the break needs no PHP:
	//
	//   find    /"kccEmployeeId":"@me"/
	//   replace '"kccEmployeeId":"somebody-else"'
	//   red on  "`@me` must resolve to the account that logged the contact"
	//           Expected: "admin", Received: "somebody-else"
	//
	// 🔴 AND THE ASSERTION THIS REPLACED WOULD HAVE PASSED THAT UNCHANGED.
	// It read `expect(String(stored.kccEmployeeId)).not.toBe('')`, and
	// "somebody-else" is not the empty string. A negation against a wide value
	// space standing in for an identity the scenario names by role is the
	// shape worth watching: ask how many values satisfy a `not.toBe(...)`
	// before trusting it to carry a requirement.
	// @e2e openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#the-form-does-not-ask-for-the-kcc-fields
	// @e2e openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#the-form-never-asks-which-case
	test('a logged call carries the case, the signed-in user, and shows up in the tab', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${formCaseId}`)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})

		await openLogContact(page)

		const dialog = page.locator('[data-testid="log-contact-dialog"]')
		await expect(dialog).toBeVisible({ timeout: 20_000 })

		// Channel and direction are selects that open on Phone and Inbound.
		await expect(dialog).toContainText('Phone')
		await expect(dialog).toContainText('Inbound')
		await dialog.locator('textarea[data-testid="log-contact-summary"]').fill(TYPED_SUMMARY)

		await dialog.locator('[data-testid="log-contact-confirm"]').click()
		await expect(
			dialog.locator('[data-testid="log-contact-saved"]'),
		).toBeVisible({ timeout: 20_000 })

		// THE SAVED OBJECT, and deliberately not a prefilled field. Seeding the
		// case through the action's `props` is the shipped mechanism, not a
		// stand-in for one: CnActionButtons resolves those props through the
		// filter-token grammar and hands them to CnFormDialog as `initial-data`.
		// REQ-KWZ-13 names the five fields the form asks for and says the case
		// is PASSED, so there is no `case` input to read it back off, and the
		// sibling test asserts that absence. The outcome is what can be
		// asserted, and it is also the only thing that matters here.
		let saved: any
		await expect(async () => {
			const rows = await listObjects(api, 'contactmoment', { _limit: '200' })
			saved = rows.find((r) => String(r.summary ?? '') === TYPED_SUMMARY)
			expect(saved, 'the contact should have been created').toBeTruthy()
		}).toPass({ timeout: 30_000 })

		const stored = await showObject(api, 'contactmoment', objectId(saved))
		expect(String(stored.case)).toBe(formCaseId)
		expect(
			(stored.relatedCases ?? []).map(String),
			'the KCC voorblad reads relatedCases, so the case belongs in it too',
		).toContain(formCaseId)
		expect(String(stored.notificationChannel)).toBe('phone')
		expect(String(stored.direction)).toBe('inbound')
		// 🔴 THE SIGNED-IN USER, BY NAME. This read `not.toBe('')`, which is
		// satisfied by any non-empty string: the manifest seeds
		// `kccEmployeeId: "@me"`, and a build that resolved that token to a
		// literal, to the case's handler, or to whoever last touched the row
		// would have passed it. The scenario says "the signed-in user", so the
		// session is asked who it is and the stored value has to be that.
		const whoami = await api.get('/ocs/v2.php/cloud/user?format=json', {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(
			whoami.ok(),
			`the session must answer whoami, got ${whoami.status()}`,
		).toBeTruthy()
		const me = String((await whoami.json())?.ocs?.data?.id ?? '')
		expect(
			me,
			'whoami must name a user, or the assertion below is empty',
		).not.toBe('')
		expect(
			String(stored.kccEmployeeId),
			'`@me` must resolve to the account that logged the contact',
		).toBe(me)

		const widget = await openCommunicationTab(page, formCaseId)
		const row = messages(widget).filter({ hasText: TYPED_SUMMARY })
		await expect(row).toHaveCount(1, { timeout: 20_000 })
		await expect(row).toContainText(/phone/i)
		await expect(row).toContainText(/inbound|incoming/i)
	})
})
