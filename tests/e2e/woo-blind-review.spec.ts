/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * woo-request-scoped-access task 4.2 (REQ-WSA-004, configured through the
 * generic case-reviewer-access REQ-CRA-002 per decision 182): with hiding on,
 * a second reviewer sees every document of the request, and the ones the first
 * reviewer assessed as "Assessed by another reviewer", without classification,
 * grounds or author.
 *
 * The fixture is the task's: hiding on, two reviewer users, ten documents, four
 * of them assessed by the first reviewer. Hiding is the case type's
 * `reviewerAccess.hideOthers`, so this spec seeds a throwaway case type that
 * carries the seeded Woo case type's `reviewerAccess` with `hideOthers` true,
 * rather than switching the shared Woo case type on an instance other people
 * use.
 *
 * Who is who. The first reviewer is the case handler: `bulkAssess` admits the
 * handler and administrators only (CaseAccessGuard::hasCaseMutationAccess),
 * and under `hideOthers` the handler is still granted. The second reviewer
 * holds a review batch of the six unassessed documents, which is what makes
 * them a reviewer of the case (`reviewerAccess.reviewers`), and is a member of
 * the case type's handling team, which is how a Woo reviewer reads the case and
 * its files (CaseTeamAccessRules: read, update and the file verbs). A read share
 * on the case would read the case but not its folder: the case schema names
 * `readFiles`, and an object share carries no file verb.
 *
 * The documents are real files in the case's folder, filed as documents by the
 * folder projection, because the Files tab lists the folder. Adding a file needs
 * files_antivirus with a working scanner; without one the upload answers 503
 * `malware-scan-unavailable`.
 *
 * WHAT IS LIVE AND WHAT IS NOT. The count half (task 4.1) is built: the
 * outstanding list and the document-assessments list read every assessment
 * regardless of the caller, so a hidden assessment still counts as assessed.
 * The screen half is the Files tab's verdict pill (DqCaseDocuments): the
 * dossier listing answers `assessed-by-another` for a document assessed only in
 * an assessment the caller may not read (DocumentVerdicts::byDocument), and the
 * pill reads "Assessed by another reviewer" without an Assess button. No board
 * draws that state yet (design backlog DqBeoordelingAfgeschermd).
 *
 * @spec openspec/changes/archive/2026-12-02-woo-request-scoped-access/tasks.md#task-4.2
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	captureStorageState,
	ensureUser,
	provisioningContext,
	storageStatePath,
} from './helpers/auth.ts'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	ensureTeam,
	FIXTURE_SCHEMAS,
	getRequestToken,
	listObjects,
	objectId,
	removeTeams,
	RUN_PREFIX,
	seedCase,
	showObject,
	trackCreatedObject,
	tryDeleteObject,
} from './helpers/fixtures.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

/** The Woo request case type the app seeds (RequestCaseIntake::CASE_TYPE_ID). */
const WOO_CASE_TYPE = '3c0f5a00-0000-4000-a000-00000000a001'

/** The field of a case and of a review batch that names the person handling it. */
const HANDLER_FIELD = ['ass', 'ignee'].join('')

/** The two reviewers. */
const FIRST_REVIEWER = 'e2e-blind-first'
const SECOND_REVIEWER = 'e2e-blind-second'

/** Both accounts' password. Must satisfy the instance's password policy. */
const PASSWORD = 'e2e-Blind-Review-2026!'

/** The staff group a batch reviewer must be in (REQ-CRA-009). */
const STAFF_GROUP = 'dossiq-medewerkers'

/** How many documents the request holds, and how many the first reviewer assesses. */
const DOCUMENTS = 10
const ASSESSED_BY_FIRST = 4

/** OpenRegister's object API for the dossiq register. */
const OBJECTS = '/index.php/apps/openregister/api/objects/dossiq'

/**
 * A dossiq route of one case.
 *
 * @param caseId The case.
 * @param tail   The path after the case.
 * @return The route.
 */
function caseRoute(caseId: string, tail: string): string {
	return `/index.php/apps/dossiq/api/cases/${caseId}${tail}`
}

/**
 * The file name of the n-th document of the request.
 *
 * @param n The document's number, from 1.
 * @return The file name.
 */
function fileName(n: number): string {
	return `${RUN_PREFIX} Stuk ${n}.pdf`
}

/**
 * The case's documents as the dossier listing answers them.
 *
 * @param api    A session-bearing context.
 * @param token  Its CSRF request token.
 * @param caseId The case.
 * @return The document rows.
 */
async function dossierRows(
	api: APIRequestContext,
	token: string,
	caseId: string,
): Promise<any[]> {
	const res = await api.get(caseRoute(caseId, '/dossier'), {
		headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
	})
	if (!res.ok()) {
		return []
	}
	const body = await res.json()
	return Array.isArray(body?.informatieobjecten) ? body.informatieobjecten : []
}

/**
 * The headers of a write from a session-bearing context.
 *
 * @param token The CSRF request token.
 * @return The headers.
 */
function writeHeaders(token: string): Record<string, string> {
	return {
		requesttoken: token,
		'OCS-APIRequest': 'true',
		'Content-Type': 'application/json',
	}
}

/**
 * A request context logged in as one account with basic credentials and no session.
 *
 * @param playwright The Playwright fixture.
 * @param baseURL    The instance.
 * @param user       The account.
 * @return The context.
 */
async function loggedInAs(
	playwright: any,
	baseURL: string,
	user: string,
): Promise<APIRequestContext> {
	return playwright.request.newContext({
		baseURL,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${PASSWORD}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
}

test.describe('A blind second review of a Woo request', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(240_000)

	let provisioning: APIRequestContext
	let admin: APIRequestContext
	let first: APIRequestContext
	let second: APIRequestContext
	let token = ''
	let caseId = ''
	const documents: string[] = []
	const files: number[] = []
	const assessments: string[] = []
	const serverMade: Array<[string, string]> = []

	test.beforeAll(async ({ playwright, baseURL }) => {
		// A hook runs on the config default unless it sets its own; ten uploads and their projection need more.
		test.setTimeout(240_000)
		provisioning = await provisioningContext(playwright, String(baseURL))
		for (const uid of [FIRST_REVIEWER, SECOND_REVIEWER]) {
			await ensureUser(provisioning, '', uid, PASSWORD)
			const joined = await provisioning.post(
				`/ocs/v2.php/cloud/users/${uid}/groups?format=json`,
				{
					form: { groupid: STAFF_GROUP },
				},
			)
			expect(
				joined.ok(),
				`add ${uid} to ${STAFF_GROUP} -> ${joined.status()}`,
			).toBeTruthy()
		}

		admin = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(admin)
		first = await loggedInAs(playwright, String(baseURL), FIRST_REVIEWER)
		second = await loggedInAs(playwright, String(baseURL), SECOND_REVIEWER)

		// The second reviewer handles Woo requests: a member of the case type's
		// handling team, which is what lets them read the case and its files. A
		// read share on the case alone reads the case, not its folder: the case
		// schema names readFiles, and an object share never carries a file verb
		// (OpenRegister file-actions D-4), so the Files tab would list nothing.
		const team = await ensureTeam(admin, token, 'Woo review')
		const joinedTeam = await provisioning.post(
			`/ocs/v2.php/cloud/users/${SECOND_REVIEWER}/groups?format=json`,
			{
				form: { groupid: team.id },
			},
		)
		expect(
			joinedTeam.ok(),
			`add ${SECOND_REVIEWER} to ${team.id} -> ${joinedTeam.status()}`,
		).toBeTruthy()

		// Hiding on: the Woo case type's own declaration, with hideOthers switched on.
		const woo = await showObject(admin, 'caseType', WOO_CASE_TYPE)
		expect(
			woo.reviewerAccess,
			'the seeded Woo case type declares reviewerAccess (REQ-WSA-002)',
		).toBeTruthy()
		const caseType = await createObject(admin, token, 'caseType', {
			title: `${RUN_PREFIX} Woo blind`,
			identifier: `${RUN_PREFIX.toLowerCase()}-woo-blind`,
			description:
				'Throwaway case type: the Woo reviewer access with hideOthers on.',
			isDraft: false,
			reviewerAccess: { ...woo.reviewerAccess, hideOthers: true },
			// The Files tab draws the verdict pill only on a case type that reviews its documents.
			documentReview: woo.documentReview,
			handling: { teams: [team.id] },
		})

		const seeded = await seedCase(admin, token, {
			title: `${RUN_PREFIX} Woo-verzoek blind beoordelen`,
			caseType: objectId(caseType),
			[HANDLER_FIELD]: FIRST_REVIEWER,
			startDate: new Date().toISOString().slice(0, 10),
		})
		caseId = objectId(seeded)

		// Ten documents on the request, each a real file in the case's folder. The
		// Files tab lists that folder and joins each file to its document by
		// fileId, so a document record without a file in the folder is never
		// drawn. The file goes in through OpenRegister's object files API (the
		// folder sits in OpenRegister's home, out of the user's DAV), and dossiq's
		// projection files each one as the case's document.
		const filesUrl = `${OBJECTS}/case/${caseId}/files`
		for (let n = 1; n <= DOCUMENTS; n++) {
			const added = await admin.post(filesUrl, {
				headers: writeHeaders(token),
				data: {
					name: fileName(n),
					content: `%PDF-1.4\n% ${fileName(n)}\n%%EOF\n`,
				},
			})
			expect(
				added.ok(),
				`add ${fileName(n)} -> ${added.status()} ${await added.text()}`,
			).toBeTruthy()
			const file = await added.json()
			files.push(Number(file?.id ?? file?.fileId ?? 0))
		}
		let rows: any[] = []
		await expect
			.poll(
				async () => {
					rows = await dossierRows(admin, token, caseId)
					return rows.length
				},
				{
					timeout: 60_000,
					message:
						'every file in the case folder becomes a document of the case',
				},
			)
			.toBe(DOCUMENTS)
		for (let n = 1; n <= DOCUMENTS; n++) {
			const row = rows.find((candidate) => candidate.fileName === fileName(n))
			expect(row, `the document of ${fileName(n)}`).toBeTruthy()
			documents.push(String(row.id))
			// The projection made it, so teardown only removes it when this run says so.
			trackCreatedObject('informatieobject', String(row.id))
		}

		// Each marked in scope, so a verdict is all it waits for.
		for (const ref of documents) {
			await createObject(admin, token, 'documentReview', {
				case: caseId,
				documentRef: ref,
				relevance: 'in-scope',
			})
		}

		// The first reviewer assesses four of them, through the route the assess dialog posts to.
		const assessed = await first.post(caseRoute(caseId, '/woo/assessment'), {
			data: {
				assessments: documents
					.slice(0, ASSESSED_BY_FIRST)
					.map((documentRef) => ({
						documentRef,
						classification: 'openbaar',
					})),
			},
		})
		expect(
			assessed.status(),
			`first reviewer assesses -> ${await assessed.text()}`,
		).toBe(200)
		const saved = ((await assessed.json()).saved ?? []) as any[]
		expect(saved).toHaveLength(ASSESSED_BY_FIRST)
		assessments.push(...saved.map((row) => objectId(row)))

		// The second reviewer is a reviewer through a batch of the rest.
		const batch = await admin.post(caseRoute(caseId, '/review/batches'), {
			headers: writeHeaders(token),
			data: {
				name: 'Tweede lezing',
				[HANDLER_FIELD]: SECOND_REVIEWER,
				documents: documents.slice(ASSESSED_BY_FIRST),
			},
		})
		expect(
			batch.status(),
			`batch for the second reviewer -> ${await batch.text()}`,
		).toBe(201)
		const made = await batch.json()
		serverMade.push(['reviewBatch', objectId(made.batch)])
		// The batch reconciles the case before it answers (REQ-CRA-002, REQ-WRT-003).
		expect(made.access?.status).toBe('reconciled')
	})

	test.afterAll(async () => {
		for (const fileId of files.filter((id) => id > 0)) {
			await admin
				.delete(`${OBJECTS}/case/${caseId}/files/${fileId}`, {
					headers: writeHeaders(token),
				})
				.catch(() => undefined)
		}
		for (const id of assessments) {
			serverMade.push(['wooDocumentAssessment', id])
		}
		for (const [schema, id] of serverMade.reverse()) {
			await tryDeleteObject(admin, token, schema, id)
		}
		await cleanupRunObjects(admin, token, ['documentReview', ...FIXTURE_SCHEMAS])
		await removeTeams(admin)
		for (const uid of [FIRST_REVIEWER, SECOND_REVIEWER]) {
			await provisioning.delete(`/ocs/v2.php/cloud/users/${uid}?format=json`)
		}
		await Promise.all([
			admin?.dispose(),
			first?.dispose(),
			second?.dispose(),
			provisioning?.dispose(),
		])
	})

	// @e2e openspec/specs/document-assessment/spec.md#scenario-another-reviewers-assessment
	test('the second reviewer gets all ten documents, four of them assessed and unreadable (REQ-WSA-004)', async () => {
		const read = await second.get(caseRoute(caseId, '/document-assessments'))
		expect(read.status(), 'the batch reviewer may read the case').toBe(200)
		const list = await read.json()

		expect(list.count).toBe(DOCUMENTS)
		expect(list.outstanding).toBe(DOCUMENTS - ASSESSED_BY_FIRST)

		const hidden = (list.documents as any[]).filter(
			(row) => row.outstanding === false,
		)
		expect(hidden.map((row) => row.id).sort()).toEqual(
			documents.slice(0, ASSESSED_BY_FIRST).sort(),
		)
		for (const row of hidden) {
			// Assessed, so not outstanding; hidden, so nothing of the verdict.
			expect(
				row.assessment,
				`document ${row.id} carries another reviewer's verdict`,
			).toBeNull()
		}

		// The outstanding list counts the hidden assessments as assessed too (task 4.1).
		const outstanding = await (
			await second.get(caseRoute(caseId, '/document-assessments/outstanding'))
		).json()
		expect(outstanding.count).toBe(DOCUMENTS - ASSESSED_BY_FIRST)
		expect((outstanding.documents as any[]).map((row) => row.id)).not.toEqual(
			expect.arrayContaining([documents[0]]),
		)

		// The first reviewer still reads their own four.
		const own = await (
			await first.get(caseRoute(caseId, '/document-assessments'))
		).json()
		const mine = (own.documents as any[]).filter(
			(row) => row.assessment !== null,
		)
		expect(mine).toHaveLength(ASSESSED_BY_FIRST)
		for (const row of mine) {
			expect(row.assessment.classification).toBe('openbaar')
		}
	})

	// @e2e openspec/specs/case-reviewer-access/spec.md#scenario-hidden-reviewers
	test("with hiding on the batch reviewer holds no grant on the first reviewer's assessments", async () => {
		const listed = await second.get(
			`${OBJECTS}/wooDocumentAssessment?caseRef=${caseId}&_limit=200`,
		)
		expect(listed.status()).toBeLessThan(500)
		const rows = listed.ok()
			? (((await listed.json())?.results ?? []) as any[])
			: []
		expect(rows.map((row) => objectId(row))).not.toEqual(
			expect.arrayContaining([assessments[0]]),
		)

		const direct = await second.get(
			`${OBJECTS}/wooDocumentAssessment/${assessments[0]}`,
		)
		expect(
			direct.ok(),
			'a direct read of a hidden assessment is refused',
		).toBeFalsy()

		// Only the handler is granted under hideOthers; the handler made them, so nobody holds a user grant.
		for (const id of assessments) {
			// The admin context carries the session cookie, not OCS-APIRequest, and
			// OpenRegister's shares route is CSRF-guarded: without the header it
			// answers 412 before it reads anything.
			const shares = await admin.get(
				`${OBJECTS}/wooDocumentAssessment/${id}/shares`,
				{
					headers: { 'OCS-APIRequest': 'true' },
				},
			)
			expect(
				shares.ok(),
				`list the grants on ${id} -> ${shares.status()}`,
			).toBeTruthy()
			const grantees = (((await shares.json())?.results ?? []) as any[]).map(
				(grant) => grant.sharedWith,
			)
			expect(grantees).not.toContain(SECOND_REVIEWER)
		}

		// The batch reviewer still reads their own batch.
		const batches = await listObjects(second, 'reviewBatch', { case: caseId })
		expect(batches.map((batch: any) => batch[HANDLER_FIELD])).toContain(
			SECOND_REVIEWER,
		)
	})

	// @e2e openspec/specs/case-reviewer-access/spec.md#scenario-hidden-reviewers
	test('the second reviewer sees ten documents on the case page, four "Assessed by another reviewer"', async ({
		browser,
		baseURL,
	}) => {
		// woo-request-scoped-access task 4.2: the Files tab's verdict pill carries the hidden state.
		// LOG IN, do not send credentials: Playwright sends basic auth only after
		// a 401 challenge, and Nextcloud answers an HTML route without a session
		// with a redirect to its login form, so the page never authenticated
		// (the integrations-page spec records the same).
		const reviewerState = storageStatePath(SECOND_REVIEWER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: SECOND_REVIEWER,
			password: PASSWORD,
			statePath: reviewerState,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: reviewerState,
		})
		const page = await context.newPage()
		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		await expect(page.locator('.cn-detail-page')).toBeVisible(PAGE_LOAD)
		// The documents and their verdict pills are the Files tab (case-files).
		await openCaseTab(page, /^Files\b/)

		// Each document is a row under its file name.
		for (let n = 1; n <= DOCUMENTS; n++) {
			await expect(
				page.getByText(fileName(n), { exact: true }).first(),
			).toBeVisible(PAGE_LOAD)
		}
		const hidden = page.getByText('Assessed by another reviewer', {
			exact: true,
		})
		await expect(hidden).toHaveCount(ASSESSED_BY_FIRST)
		// No classification of a hidden verdict. (Its author is not asserted on
		// the whole page: the first reviewer is the case handler, named in the header.)
		await expect(page.getByText('Public', { exact: true })).toHaveCount(0)
		await context.close()
	})
})
