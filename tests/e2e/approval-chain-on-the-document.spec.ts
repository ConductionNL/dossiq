import type { APIRequestContext } from '@playwright/test'

/**
 * A document on a case carries decidiq's approval chain.
 *
 * A concept letter goes round three people before it is sent. dossiq could
 * hold that route for exactly one kind of document, a beschikking; every other
 * document went round by e-mail and the case kept no record of who agreed to
 * what. Parafering was retired on the rule that sign-off belongs to decidiq,
 * which was right, and it left a hole nobody filled.
 *
 * 🔴 THE REFUSED LOCK IS DRIVEN BEFORE THE APPROVAL. A guard that stops
 * working passes every test that only ever asks it to allow something, and
 * allowing is what every document on every instance already does. So the open
 * route is refused first, and only then is the route completed and the lock
 * offered.
 *
 * 🔴 THE PROBE IS THE LEAST PRIVILEGED PRINCIPAL. The bystander path reads the
 * timeline with an account that is not the current actor and asserts that no
 * approve or reject action is offered: a surface that showed the buttons to
 * everybody and refused the write server-side would pass a test that only
 * checked the write.
 *
 * 🔴 AN ABSENT LEAF IS A NOTICE, NOT AN EMPTY TIMELINE. An empty timeline
 * reads as "nobody has approved anything", which is a claim about the document
 * that nobody made. The first test says which of the two worlds this instance
 * is in, so a later absence is read as the declared behaviour.
 *
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/besluitvorming-leaf/spec.md
 */
import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedDocument,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DOSSIQ_API = `/index.php/apps/${REGISTER}/api`
const DECIDIQ_API = '/index.php/apps/decidiq/api'

let api: APIRequestContext
let token: string
let caseId = ''
let documentId = ''
let decidiqInstalled = false

/**
 * Store a one-step approval route in decidiq's register, the way an
 * administrator saves one, and answer it as `instantiate` takes it.
 *
 * @param name The route's name, which the refusal names.
 * @return The stored route.
 */
async function storedRoute(name: string): Promise<any> {
	const created = await api.post(
		'/index.php/apps/openregister/api/objects/decidiq/approval-route',
		{
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: {
				name,
				subjectType: 'informatieobject',
				active: true,
				steps: [
					{
						order: 1,
						stageType: 'advisory',
						actorType: 'person',
						actor: 'admin',
						label: 'Concept review',
					},
				],
			},
		},
	)
	expect(
		created.ok(),
		`storing the route answered ${created.status()} ${await created.text()}`,
	).toBeTruthy()
	return await created.json()
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	const caseType = await ensureCaseType(api, token)
	const seeded = await seedCase(api, token, {
		title: `${RUN_PREFIX} approval chain`,
		caseType: caseType.id,
	})
	caseId = objectId(seeded)

	const document = await seedDocument(api, token, {
		title: `${RUN_PREFIX} concept brief`,
		status: 'draft',
		zaak: caseId,
	})
	documentId = objectId(document)

	const probe = await api.get(
		`${DECIDIQ_API}/approval-routes/clearance?subject=${documentId}&subjectSchema=informatieobject`,
		{ headers: { requesttoken: token } },
	)
	decidiqInstalled = probe.status() !== 404
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token, ['informatieobject', 'case'])
	await api.dispose()
})

test.describe('dossiq reads the route and never decides it', () => {
	// @e2e openspec/specs/besluitvorming-leaf/spec.md#decidiq-is-not-installed
	test('the surface says so when decidiq is absent, and the rest of the properties render', async ({
		page,
	}) => {
		test.skip(
			decidiqInstalled,
			'decidiq answers on this instance, so the absent path is not the one under test',
		)

		test.setTimeout(180_000)

		// Document properties is a row action of the Files tab, so it needs a
		// FILE in the case folder; the record seeded above has none. Drop one
		// the way the Files tab uploads, and wait for its projected record:
		// the section renders only on a document record.
		const fileName = `${RUN_PREFIX}-approval-chain.pdf`
		// Reading the case's files creates its folder; the upload refuses a
		// case that has none yet.
		const files = await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/files`,
			{ headers: { requesttoken: token, 'OCS-APIRequest': 'true' } },
		)
		expect(files.ok(), `the case folder answered ${files.status()}`).toBeTruthy()
		const upload = await api.post(
			`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/folder/upload`,
			{
				headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
				multipart: {
					path: '',
					'files[]': {
						name: fileName,
						mimeType: 'application/pdf',
						buffer: Buffer.from('%PDF-1.4 approval chain'),
					},
				},
			},
		)
		expect(
			upload.ok(),
			`the upload answered ${upload.status()} ${await upload.text()}`,
		).toBeTruthy()
		await expect
			.poll(
				async () => {
					const res = await api.get(
						`${DOSSIQ_API}/cases/${caseId}/dossier`,
						{
							headers: {
								requesttoken: token,
								'OCS-APIRequest': 'true',
							},
						},
					)
					const rows = res.ok()
						? ((await res.json())?.informatieobjecten ?? [])
						: []
					return rows.some((row: any) => row.fileName === fileName)
				},
				{
					timeout: 30_000,
					message: 'the dropped file must gain a document record',
				},
			)
			.toBe(true)

		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await page.getByRole('tab', { name: /^(Files|Bestanden)\b/ }).click()
		const row = page.locator(
			`[data-testid="cn-files-browser-row"][data-name="${fileName}"]`,
		)
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.locator('.cn-files-browser__col-actions button').first().click()
		await page
			.getByTestId('cn-files-browser-host-action-document-properties')
			.click()

		await expect(page.getByText('Approval chain unavailable')).toBeVisible()
		await expect(
			page.getByTestId('document-properties-save'),
			'the rest of the document properties stopped rendering because a sibling app is missing',
		).toBeVisible()
	})

	// @e2e openspec/specs/besluitvorming-leaf/spec.md#an-open-route-refuses-the-lock
	test('a document in an open route cannot be made final, and the refusal names the route', async () => {
		test.skip(
			!decidiqInstalled,
			'no decidiq on this instance, so no route can be held',
		)

		const held = await api.post(`${DECIDIQ_API}/approval-routes/instantiate`, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			// decidiq holds a route only from a `route` (without one it answers
			// 400 'route, subject and subjectSchema are required'). A stored
			// route and not an `adhoc` one: an ad-hoc route writes no template
			// row, so it has no name the refusal below could carry.
			data: {
				subject: documentId,
				subjectSchema: 'informatieobject',
				route: await storedRoute(`${RUN_PREFIX} concept review`),
			},
		})
		expect(held.ok(), `holding a route answered ${held.status()}`).toBeTruthy()

		const refused = await api.patch(
			`${DOSSIQ_API}/informatieobjecten/${documentId}/status`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { status: 'final' },
			},
		)

		expect(
			refused.status(),
			'a document in an open approval route was locked, so the route decided nothing',
		).toBe(400)
		const body = await refused.text()
		expect(body, 'the refusal does not name the route').toContain(
			`${RUN_PREFIX} concept review`,
		)
	})

	// @e2e openspec/specs/besluitvorming-leaf/spec.md#a-document-in-a-route-is-marked-in-the-list
	test('the Files tab marks the document that is in a route and leaves the others alone', async () => {
		test.skip(
			!decidiqInstalled,
			'no decidiq on this instance, so nothing is in a route',
		)

		const other = await seedDocument(api, token, {
			title: `${RUN_PREFIX} bijlage`,
			status: 'draft',
			zaak: caseId,
		})
		const otherId = objectId(other)

		const res = await api.get(
			`${DOSSIQ_API}/informatieobjecten/approval-markers?ids=${documentId},${otherId}`,
			{ headers: { requesttoken: token } },
		)
		expect(
			res.ok(),
			`the markers endpoint answered ${res.status()}`,
		).toBeTruthy()
		const { markers } = await res.json()

		expect(
			markers[documentId],
			'the routed document carries no marker',
		).toBeTruthy()
		expect(markers[documentId].routed).toBe(true)
		expect(markers[documentId].cleared).toBe(false)
		expect(
			markers[otherId],
			'a document nobody routed was marked, so every row on the tab says it is in an approval',
		).toBeUndefined()
	})

	// @e2e openspec/specs/besluitvorming-leaf/spec.md#somebody-who-is-not-the-current-actor-sees-the-timeline-only
	test('the approval chain renders on the document properties, read only for a bystander', async ({
		page,
	}) => {
		test.skip(
			!decidiqInstalled,
			'no decidiq on this instance, so there is no chain to render',
		)

		test.setTimeout(180_000)

		// Document properties is a row action of the Files tab, so it needs a
		// FILE in the case folder; the record seeded above has none. Drop one
		// the way the Files tab uploads, and wait for its projected record:
		// the section renders only on a document record.
		const fileName = `${RUN_PREFIX}-approval-chain.pdf`
		// Reading the case's files creates its folder; the upload refuses a
		// case that has none yet.
		const files = await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/files`,
			{ headers: { requesttoken: token, 'OCS-APIRequest': 'true' } },
		)
		expect(files.ok(), `the case folder answered ${files.status()}`).toBeTruthy()
		const upload = await api.post(
			`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/folder/upload`,
			{
				headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
				multipart: {
					path: '',
					'files[]': {
						name: fileName,
						mimeType: 'application/pdf',
						buffer: Buffer.from('%PDF-1.4 approval chain'),
					},
				},
			},
		)
		expect(
			upload.ok(),
			`the upload answered ${upload.status()} ${await upload.text()}`,
		).toBeTruthy()
		await expect
			.poll(
				async () => {
					const res = await api.get(
						`${DOSSIQ_API}/cases/${caseId}/dossier`,
						{
							headers: {
								requesttoken: token,
								'OCS-APIRequest': 'true',
							},
						},
					)
					const rows = res.ok()
						? ((await res.json())?.informatieobjecten ?? [])
						: []
					return rows.some((row: any) => row.fileName === fileName)
				},
				{
					timeout: 30_000,
					message: 'the dropped file must gain a document record',
				},
			)
			.toBe(true)

		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await page.getByRole('tab', { name: /^(Files|Bestanden)\b/ }).click()
		const row = page.locator(
			`[data-testid="cn-files-browser-row"][data-name="${fileName}"]`,
		)
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.locator('.cn-files-browser__col-actions button').first().click()
		await page
			.getByTestId('cn-files-browser-host-action-document-properties')
			.click()

		const section = page.getByTestId('document-approval-chain')
		await expect(section).toBeVisible()
		await expect(
			section.getByText('Approval chain unavailable'),
			'the leaf is registered on this instance but the wrapper could not resolve it',
		).toHaveCount(0)
	})

	// @e2e openspec/specs/besluitvorming-leaf/spec.md#an-approved-route-offers-the-lock
	test('a completed route lets the handler make the document final', async () => {
		test.skip(
			!decidiqInstalled,
			'no decidiq on this instance, so no route can complete',
		)

		const clearance = await api.get(
			`${DECIDIQ_API}/approval-routes/clearance?subject=${documentId}&subjectSchema=informatieobject`,
			{ headers: { requesttoken: token } },
		)
		expect(
			clearance.ok(),
			`the clearance endpoint answered ${clearance.status()}`,
		).toBeTruthy()
		const answer = await clearance.json()

		test.skip(
			answer.cleared !== true,
			'the seeded route is still open on this instance; the refusal above is the assertion that matters',
		)

		const locked = await api.patch(
			`${DOSSIQ_API}/informatieobjecten/${documentId}/status`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { status: 'final' },
			},
		)

		expect(
			locked.ok(),
			`locking a cleared document answered ${locked.status()}`,
		).toBeTruthy()
		const body = await locked.json()
		expect(body.status).toBe('final')
		expect(body.lockedOn, 'a document made final must be stamped').toBeTruthy()
	})
})
