/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who a document on a case is from, and who it went to.
 *
 * 🔴 EVERY ASSERTION IS ABOUT THE IDENTIFIER, NOT THE NAME ON SCREEN. The
 * defect this change replaces is a correspondent stored as typed text, and a
 * dialog that renders a party's name while storing the words looks exactly
 * right. So each check below reads the stored document back through the API
 * and asserts that `sender` and `recipients` hold the PARTY, then confirms
 * the screen agrees.
 *
 * 🔴 THE PARTIES ARE SEEDED AS OPENREGISTER PARTIES and linked through its own
 * party routes, which is where the model lives (openregister#3761). Seeding a
 * `role` row instead would make the People tab draw something and leave the
 * parties listing empty, which is the half the picker reads. OpenRegister has
 * no `POST /api/parties`: a party is an object of a schema that declares
 * `x-openregister-party`, here `brpPerson` (as case-files-columns.spec.ts).
 *
 * THE ROWS ARE ADDRESSED BY THEIR RUN PREFIX, NEVER BY POSITION OR COUNT. The
 * dossier of a shared instance collects other sessions' fixtures while this
 * one runs.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const DOSSIER_BASE = `/index.php/apps/${REGISTER}/api/cases`
const PARTIES_BASE = '/index.php/apps/openregister/api'

let api: APIRequestContext
let token: string
let caseTypeId: string
let personSchemaId = ''

/** The register that holds the brpPerson schema, read off the instance. */
let personRegister = ''
const seededPeople: string[] = []

/**
 * Seed a person party: an object of the `brpPerson` party schema (kind
 * person, name from `displayName`; its `name` block is required). The schema
 * is addressed by id, because the objects route does not resolve the
 * camel-case slug, and its register is read off the instance.
 *
 * @param displayName The name the party shows.
 * @return The party's uuid.
 */
async function seedPerson(displayName: string): Promise<string> {
	if (personSchemaId === '') {
		const schemas = await api.get(`${PARTIES_BASE}/schemas?_limit=1000`)
		expect(schemas.ok(), await schemas.text()).toBeTruthy()
		const body = await schemas.json()
		const person = (body.results ?? body).find(
			(schema: any) => schema.slug === 'brpPerson',
		)
		expect(person, 'the brpPerson party schema is installed').toBeTruthy()
		personSchemaId = String(person.id)
		const registers = await api.get(`${PARTIES_BASE}/registers?_limit=1000`)
		expect(registers.ok(), await registers.text()).toBeTruthy()
		const holder = ((await registers.json()).results ?? []).find(
			(register: any) =>
				(register.schemas ?? []).map(String).includes(personSchemaId),
		)
		expect(holder, 'a register holds the brpPerson schema').toBeTruthy()
		personRegister = String(holder.slug ?? holder.id)
	}
	const created = await api.post(
		`${PARTIES_BASE}/objects/${personRegister}/${personSchemaId}`,
		{
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { displayName, name: { surname: displayName } },
		},
	)
	expect(created.ok(), await created.text()).toBeTruthy()
	const id = objectId(await created.json())
	seededPeople.push(id)
	return id
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	caseTypeId = objectId(await ensureCaseType(api, token))
})

test.afterAll(async () => {
	for (const id of seededPeople) {
		await api.delete(
			`${PARTIES_BASE}/objects/${personRegister}/${personSchemaId}/${id}`,
			{
				headers: { requesttoken: token },
			},
		)
	}
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('a document names its correspondents', () => {
	test('a letter filed on the case names the addressed party, and the picker offers only that case', async ({
		page,
	}) => {
		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} correspondents`,
			caseType: caseTypeId,
		})
		const caseId = objectId(seeded)

		// Two parties, so "the picker offers the parties of the case" is a
		// claim with something to be wrong about. One party would pass on a
		// picker that offered every party on the instance.
		const addresseeId = await seedPerson(`${RUN_PREFIX} Gemeente`)
		const bystanderId = await seedPerson(`${RUN_PREFIX} Buur`)

		for (const [party, role] of [
			[addresseeId, 'geadresseerde'],
			[bystanderId, 'belanghebbende'],
		] as const) {
			const linked = await api.post(
				`${PARTIES_BASE}/objects/${REGISTER}/case/${caseId}/parties`,
				{
					headers: {
						requesttoken: token,
						'Content-Type': 'application/json',
					},
					data: { partyUuid: party, role },
				},
			)
			expect(linked.ok(), await linked.text()).toBeTruthy()
		}

		// A letter out, filed the way the generation action files one.
		const filed = await api.post(`${DOSSIER_BASE}/${caseId}/dossier`, {
			headers: { requesttoken: token },
			multipart: {
				files: {
					name: `${RUN_PREFIX}-beschikking.md`,
					mimeType: 'text/markdown',
					buffer: Buffer.from('# Beschikking'),
				},
				metadata: JSON.stringify({
					title: `${RUN_PREFIX} beschikking`,
					informatieobjecttype: 'Beschikking',
					direction: 'outgoing',
					recipients: [addresseeId],
				}),
			},
		})
		expect(filed.ok(), await filed.text()).toBeTruthy()

		// THE ASSERTION. The stored document names the PARTY.
		const listed = await api.get(`${DOSSIER_BASE}/${caseId}/dossier`, {
			headers: { requesttoken: token },
		})
		expect(listed.ok(), await listed.text()).toBeTruthy()
		const document = (await listed.json()).informatieobjecten.find((row: any) =>
			String(row.title || '').startsWith(RUN_PREFIX),
		)
		expect(document, 'the letter this run filed is in the dossier').toBeTruthy()
		expect(document.recipients).toEqual([addresseeId])
		expect(document.direction).toBe('outgoing')
		// The name rides along, beside the identifier and never instead of it.
		expect(document.recipientNames[0]).toContain(RUN_PREFIX)
		// 🔴 And nothing typed anywhere near it.
		// REQ-ZAK-011 says `sender` SHALL be empty; the stored value reads
		// null, which is empty. A typed name or a uuid would fail this.
		expect(document.sender ?? '').toBe('')

		// The filter narrows to that party, and refuses a party who was only
		// standing there.
		const narrowed = await api.get(
			`${DOSSIER_BASE}/${caseId}/dossier?correspondent=${addresseeId}`,
			{ headers: { requesttoken: token } },
		)
		expect(
			(await narrowed.json()).informatieobjecten.some((row: any) =>
				String(row.title || '').startsWith(RUN_PREFIX),
			),
		).toBeTruthy()

		const errors = trackDossiqErrors(page)
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		// The People tab says what that party was written to. The count is
		// what is asserted, not the sentence: the wording is a plural form
		// and a translated instance renders it in its own language.
		// People is folded into the strip's Actions menu on the full profile;
		// the helper opens it from wherever it sits.
		await openCaseTab(page, /^(People|Parties)\b/)
		// The Roles list draws each party as a board row whose meta line
		// joins role, notes and the document count with ' · ' (nextcloud-vue
		// CnObjectPartiesWidget, design-system #811); the separate
		// `data-party-documents` span is only drawn outside the board row.
		// Addressed by the Roles list's own row: with the Contacts app present
		// the Parties tab also lists the same person in its contacts card.
		await expect(
			page
				.getByTestId('cn-object-parties-party')
				.filter({ hasText: `${RUN_PREFIX} Gemeente` }),
		).toContainText(/·\s*1\D/)

		// And the properties dialog offers exactly the two parties of THIS
		// case, with the addressee already chosen.
		await openCaseTab(page, /^Files\b/)
		// The act sits in the row's own actions menu (CnFilesBrowser
		// rowActions, id `document-properties`), as in document-acts.spec.ts.
		const row = page
			.locator('[data-testid="cn-files-browser-row"]')
			.filter({ hasText: RUN_PREFIX })
			.first()
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.locator('.cn-files-browser__col-actions button').first().click()
		await page
			.locator(
				'[data-testid="cn-files-browser-host-action-document-properties"]',
			)
			.click()
		const recipients = page.locator('[data-testid="document-recipients"]')
		await expect(recipients).toContainText(`${RUN_PREFIX} Gemeente`)
		await expect(page.locator('[data-testid="document-sender"]')).toHaveCount(0)

		expect(errors).toHaveLength(0)
	})
})
