/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case Files tab shows a document's type, direction and sender in their
 * own columns, read from the dossier listing.
 *
 * The listing is asserted first, through the API, so a failure says whether
 * the projection or the page is wrong. The row is addressed by its run
 * prefix, never by position: a shared instance collects other sessions'
 * fixtures while this one runs.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-the-case-files-list-shows-the-document-columns-of-the-board-req-zak-col-01
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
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
 * Seed a person party. OpenRegister has no `POST /api/parties`: a party is an
 * object of a schema that declares `x-openregister-party`, here `brpPerson`
 * (kind person, name from `displayName`; its `name` block is required). The schema is addressed by id,
 * because the objects route does not resolve the camel-case slug.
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
		// The register is read off the instance, not assumed: brpPerson ships
		// in dossiq's own register (lib/Settings/dossiq_mock_register.json),
		// and there is no register called `brp`.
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
	// The Columns chooser stores the ticks as admin's preference; put it back
	// so a later spec, or a person on this instance, sees the default columns.
	await api.put(`/index.php/apps/${REGISTER}/api/preferences/case-files-columns`, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { value: null },
	})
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

test.describe('the case files list columns', () => {
	// @e2e document-zaakdossier::a-received-letter-shows-its-sender-and-type
	test('a received letter shows its sender and type', async ({ page }) => {
		const caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} files columns`,
				caseType: caseTypeId,
			}),
		)

		const partyId = await seedPerson(`${RUN_PREFIX} J. de Vries`)

		const linked = await api.post(
			`${PARTIES_BASE}/objects/${REGISTER}/case/${caseId}/parties`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { partyUuid: partyId, role: 'afzender' },
			},
		)
		expect(linked.ok(), await linked.text()).toBeTruthy()

		const filed = await api.post(`${DOSSIER_BASE}/${caseId}/dossier`, {
			headers: { requesttoken: token },
			multipart: {
				files: {
					name: `${RUN_PREFIX}-aanvraag.md`,
					mimeType: 'text/markdown',
					buffer: Buffer.from('# Aanvraag'),
				},
				metadata: JSON.stringify({
					title: `${RUN_PREFIX} aanvraag`,
					informatieobjecttype: 'Aanvraag',
					direction: 'incoming',
					sender: partyId,
				}),
			},
		})
		expect(filed.ok(), await filed.text()).toBeTruthy()

		const listed = await api.get(`${DOSSIER_BASE}/${caseId}/dossier`, {
			headers: { requesttoken: token },
		})
		expect(listed.ok(), await listed.text()).toBeTruthy()
		const document = (await listed.json()).informatieobjecten.find((row: any) =>
			String(row.title || '').startsWith(RUN_PREFIX),
		)
		expect(document, 'the letter this run filed is in the dossier').toBeTruthy()
		expect(document.documentType).toBe('Aanvraag')
		expect(document.direction).toBe('incoming')
		expect(document.partyName).toBe(`${RUN_PREFIX} J. de Vries`)

		const errors = trackDossiqErrors(page)
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await page.getByRole('tab', { name: 'Files' }).click()

		// The three columns sit in the Columns chooser, off by default. The
		// choice is a stored user preference, so an earlier run may have left
		// them on: tick only what is off, or a second run hides them again.
		await expect(
			page.getByRole('row', { name: new RegExp(RUN_PREFIX) }),
		).toBeVisible()
		await page
			.getByTestId('cn-files-browser-columns')
			.getByRole('button')
			.first()
			.click()
		for (const key of ['documentType', 'direction', 'partyName']) {
			const item = page.getByTestId(`cn-files-browser-column-${key}`)
			if (
				(await item.locator('input[type="checkbox"]').isChecked()) === false
			) {
				await item.click()
			}
		}
		await page.keyboard.press('Escape')

		const row = page.getByRole('row', { name: new RegExp(RUN_PREFIX) })
		await expect(
			row.getByTestId('cn-files-browser-cell-documentType'),
		).toHaveText('Aanvraag')
		await expect(row.getByTestId('cn-files-browser-cell-direction')).toHaveText(
			/Incoming|Inkomend/,
		)
		await expect(row.getByTestId('cn-files-browser-cell-partyName')).toHaveText(
			`${RUN_PREFIX} J. de Vries`,
		)

		expect(errors).toHaveLength(0)
	})
})
