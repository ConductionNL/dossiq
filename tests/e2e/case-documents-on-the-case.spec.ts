/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Documents live on the case: a file in the case folder is a document, its
 * properties are edited on its row, and a case joined to a document held
 * elsewhere sees it as a linked row.
 *
 * WHAT THIS SPEC WRITES, AND WHAT IT LEAVES. Two cases (archival, purged
 * through the case purge helper), one file in case A's folder over WebDAV,
 * the informatieobject and joins the projection makes for it. The file, the
 * record and the joins are removed in afterAll; the cases are purged.
 *
 * WHAT IT DOES NOT COVER, AND WHY. The API-first move (REQ-DPR-003) needs
 * the ZGW APIs, which take a JWT this suite has no helper for; it is pinned
 * in tests/Unit/Service/CaseDocuments/DocumentJoinHomingTest.php and
 * DocumentProjectionServiceTest.php, and the spec says so.
 *
 * @spec openspec/specs/document-projection/spec.md
 * @spec openspec/specs/case-dashboard-view/spec.md
 * @spec openspec/specs/case-dashboard-view/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	adoptableCaseTypes,
	getRequestToken,
	objectId,
	purgeObject,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	tryDeleteObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const FILE_NAME = `${RUN_PREFIX}-drop.pdf`
const FILE_BODY = '%PDF-1.4\n% documents live on the case\n%%EOF\n'

let api: APIRequestContext
let token: string
let caseA = ''
let caseB = ''
let caseAIdentifier = ''
let recordId = ''

/**
 * The case's own folder on OpenRegister's files API.
 *
 * An object's files live in the `openregister` account's home, outside every
 * person's Files app, so there is no WebDAV path to them: the Files tab reads
 * and writes them through these endpoints, as the signed-in person
 * (nextcloud-vue CnFilesBrowser, openRegisterSource.js). The spec drops its
 * file the same way.
 *
 * @param caseId The case uuid.
 * @param suffix The endpoint under the object, such as `/folder/upload`.
 * @return The url.
 */
function folderUrl(caseId: string, suffix: string): string {
	return `/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}${suffix}`
}

/**
 * Drop one file into the root of a case's folder, as the Files tab uploads.
 *
 * @param caseId The case uuid.
 * @param body The file content.
 * @return The response.
 */
async function dropFile(caseId: string, body: string) {
	return api.post(folderUrl(caseId, '/folder/upload'), {
		headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
		multipart: {
			path: '',
			'files[]': {
				name: FILE_NAME,
				mimeType: 'application/pdf',
				buffer: Buffer.from(body),
			},
		},
	})
}

/**
 * The file ids of the dropped file in a case's folder root.
 *
 * @param caseId The case uuid.
 * @return The ids, empty when the file is not there.
 */
async function droppedFileIds(caseId: string): Promise<number[]> {
	const res = await api.get(folderUrl(caseId, '/folder'), {
		headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
		params: { path: '' },
	})
	if (!res.ok()) {
		return []
	}
	const entries: any[] = (await res.json())?.entries ?? []
	return entries
		.filter((entry) => entry.name === FILE_NAME)
		.map((entry) => Number(entry.id))
}

/**
 * Give a case its own folder, the way opening its Files tab does.
 *
 * A case seeded through the object API has no folder: OpenRegister creates
 * one the first time something asks for the object's files, and until then
 * the path this spec writes to answers 404. The Files tab asks on render, so
 * a handler never sees this; a spec that goes straight to WebDAV must ask
 * first, or it measures the absent folder rather than the projection.
 *
 * @param caseId The case uuid.
 * @return Nothing; the folder exists when it resolves.
 */
async function materialiseFolder(caseId: string): Promise<void> {
	const res = await api.get(
		`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/files`,
		{ headers: { requesttoken: token, 'OCS-APIRequest': 'true' } },
	)
	expect(
		res.ok(),
		`the case's folder must be created, got ${res.status()}`,
	).toBeTruthy()
}

/**
 * The case's dossier as the app lists it.
 *
 * @param caseId The case uuid.
 * @return The informatieobjecten rows.
 */
async function dossierOf(caseId: string): Promise<any[]> {
	const res = await api.get(`/index.php/apps/dossiq/api/cases/${caseId}/dossier`, {
		headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
	})
	if (!res.ok()) {
		return []
	}
	const body = await res.json()
	return Array.isArray(body?.informatieobjecten) ? body.informatieobjecten : []
}

test.describe('Documents live on the case', () => {
	test.describe.configure({ mode: 'serial' })

	// 🔴 A BROWSER TEST NEEDS MORE THAN THE CONFIG'S 30s DEFAULT. Two tests here
	// open a case page, and one page load is budgeted `PAGE_LOAD_MS` = 45s
	// (helpers/nav.ts): more than the whole test had. Both then died as
	// `Test timeout of 30000ms exceeded` inside `page.goto`, naming nothing,
	// which is exactly the failure nav.ts#journeyBudget documents. Every other
	// browser spec in this suite sets this; this one did not.
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		// The describe's budget governs TESTS, not hooks: a hook gets the
		// config default unless it sets its own.
		test.setTimeout(120_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const caseTypes = await adoptableCaseTypes(api)
		const chosen = caseTypes[0]
		expect(
			chosen,
			'the instance must ship at least one published case type',
		).toBeTruthy()

		const a = await seedCase(api, token, {
			title: `${RUN_PREFIX} Documents on the case A`,
			caseType: objectId(chosen),
			startDate: new Date().toISOString().slice(0, 10),
		})
		caseA = objectId(a)
		caseAIdentifier = String(
			a.identifier ?? (await showObject(api, 'case', caseA)).identifier ?? '',
		)
		const b = await seedCase(api, token, {
			title: `${RUN_PREFIX} Documents on the case B`,
			caseType: objectId(chosen),
			startDate: new Date().toISOString().slice(0, 10),
		})
		caseB = objectId(b)

		// Both cases need their folder before anything can be dropped into it.
		await materialiseFolder(caseA)
		await materialiseFolder(caseB)
	})

	test.afterAll(async () => {
		// The file first, so the projection retires the record and the joins
		// itself (REQ-DPR-002); what it leaves is removed by hand.
		for (const fileId of await droppedFileIds(caseA).catch(() => [])) {
			await api
				.delete(folderUrl(caseA, `/files/${fileId}`), {
					headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
				})
				.catch(() => undefined)
		}
		if (recordId !== '') {
			await tryDeleteObject(api, token, 'informatieobject', recordId).catch(
				() => undefined,
			)
		}
		for (const id of [caseA, caseB]) {
			if (id !== '') {
				await purgeObject(api, token, 'case', id).catch(() => undefined)
			}
		}
		await api.dispose()
	})

	// @e2e openspec/specs/document-projection/spec.md#a-drop-in-the-files-tab-creates-the-record
	test('a file dropped into the case folder is a document with derived defaults', async () => {
		// Through the object's folder API, the way the Files tab's browser
		// uploads: no dialog, no metadata, just the file in the folder. The
		// folder is there (materialiseFolder ran in beforeAll): a refusal here
		// would mean the case never got one, not that the projection failed.
		const folder = await api.get(folderUrl(caseA, '/folder'), {
			headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
			params: { path: '' },
		})
		expect(
			folder.status(),
			`the case folder must exist before the drop, got ${folder.status()}`,
		).toBeLessThan(400)

		const put = await dropFile(caseA, FILE_BODY)
		expect(
			put.ok(),
			`the upload must succeed, got ${put.status()} ${await put.text()}`,
		).toBeTruthy()
		expect(
			(await put.json())?.stored ?? [],
			'the upload stored the file',
		).toHaveLength(1)

		// The record appears within the request that stored the file; the
		// poll is for the list, not for a job.
		await expect
			.poll(
				async () =>
					(await dossierOf(caseA)).find(
						(row) => row.fileName === FILE_NAME,
					) ?? null,
				{
					timeout: 30_000,
					message: 'the dropped file must gain an informatieobject',
				},
			)
			.not.toBeNull()

		const record = (await dossierOf(caseA)).find(
			(row) => row.fileName === FILE_NAME,
		)
		recordId = String(record.id ?? record['@self']?.id ?? '')
		expect(recordId).not.toBe('')
		expect(record.title).toBe(FILE_NAME.replace(/\.pdf$/, ''))
		expect(record.format).toBe('application/pdf')
		expect(record.status).toBe('draft')
		expect(String(record.auteur ?? '')).not.toBe('')
		expect(String(record.informatieobjecttype ?? '')).not.toBe('')
		expect(String(record.vertrouwelijkheidaanduiding ?? '')).not.toBe('')
		expect(Number(record.fileId)).toBeGreaterThan(0)

		// A second write refreshes, never duplicates.
		// The folder API refuses a second file of the same name (409), so a
		// second write is a new version of the stored file, through the
		// object's file update.
		const [fileId] = await droppedFileIds(caseA)
		expect(fileId, 'the dropped file is in the folder').toBeGreaterThan(0)
		const again = await api.put(folderUrl(caseA, `/files/${fileId}`), {
			headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
			data: { content: FILE_BODY + '% second write\n' },
		})
		expect(
			again.ok(),
			`the second write must succeed, got ${again.status()} ${await again.text()}`,
		).toBeTruthy()
		await expect
			.poll(
				async () =>
					(await dossierOf(caseA)).filter(
						(row) => row.fileName === FILE_NAME,
					).length,
				{ timeout: 20_000 },
			)
			.toBe(1)
	})

	// @e2e openspec/specs/case-dashboard-view/spec.md#a-row-edits-its-documents-properties
	test('Document properties on the row edits the record', async ({ page }) => {
		test.skip(recordId === '', 'no record was projected for the dropped file')
		await page.goto(`/apps/${REGISTER}/cases/${caseA}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const strip = page.locator('.cn-tabs-widget')
		await expect(strip).toBeVisible({ timeout: 30_000 })
		await strip.getByRole('tab', { name: /^(Files|Bestanden)\b/ }).click()

		const row = page.locator(
			`[data-testid="cn-files-browser-row"][data-name="${FILE_NAME}"]`,
		)
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.locator('.cn-files-browser__col-actions button').first().click()
		await page
			.getByTestId('cn-files-browser-host-action-document-properties')
			.click()

		await expect(page.getByTestId('document-properties-file')).toHaveText(
			FILE_NAME,
			{ timeout: 15_000 },
		)
		await expect(page.getByTestId('document-properties-missing')).toHaveCount(0)
		// 🔴 NOT `.dossier-metadata-dialog input` FIRST. The first input in this
		// dialog is the Document type NcSelect's own search box
		// (`role="combobox"`, `type="search"`); the title is the fourth field
		// down. Filling the first one typed the new title into a combobox
		// search, left the record's title as it was, and the PATCH that
		// followed carried `"title":"…-drop"` — a save that changed nothing,
		// reported as the projection failing to store it.
		const title = page
			.locator('.dossier-metadata-dialog')
			.getByRole('textbox', { name: /^(Title|Titel)$/ })
		// 🔴 NEITHER GATE ABOVE MEANS THE FORM HOLDS THE RECORD YET. The
		// dialog renders at once and `created()` starts `loadRecord()`; when
		// that resolves it writes every field from the record, the title
		// included, over whatever is in the form. The file name is a prop, so
		// it is there before the fetch, and `document-properties-missing`
		// renders only once the fetch has come back empty-handed, so its
		// absence is equally true before the fetch. Measured on the trace of
		// this test: the title input was `""`, took the typed value, and
		// reverted to the record's title 237 ms later, and the PATCH that
		// followed carried the OLD title. So wait for the value the record
		// puts in the field; anything typed earlier is typed into a field
		// that is about to be overwritten.
		await expect(title).toHaveValue(FILE_NAME.replace(/\.pdf$/, ''), {
			timeout: 15_000,
		})
		await title.fill(`${RUN_PREFIX} Aanvraagformulier, herzien`)
		await page.getByTestId('document-properties-save').click()

		await expect
			.poll(
				async () =>
					(await dossierOf(caseA)).find(
						(row) => row.fileName === FILE_NAME,
					)?.title ?? '',
				{
					timeout: 20_000,
					message: 'the title must be saved onto the record',
				},
			)
			.toBe(`${RUN_PREFIX} Aanvraagformulier, herzien`)
		// The file itself is untouched: still one row under the same name.
		await expect(
			page.locator(
				`[data-testid="cn-files-browser-row"][data-name="${FILE_NAME}"]`,
			),
		).toHaveCount(1)
	})

	// @e2e openspec/specs/case-dashboard-view/spec.md#add-files-is-a-button
	// @e2e openspec/specs/case-dashboard-view/spec.md#dragging-files-over-the-list-shows-the-drop-state
	test('Add files is a button, and a drag shows the drop state on the list', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${caseA}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const strip = page.locator('.cn-tabs-widget')
		await expect(strip).toBeVisible({ timeout: 30_000 })
		await strip.getByRole('tab', { name: /^(Files|Bestanden)\b/ }).click()

		const browser = page.getByTestId('cn-files-browser')
		await expect(browser).toBeVisible({ timeout: 30_000 })
		await expect(page.getByTestId('cn-files-browser-upload-button')).toHaveText(
			/^\s*(Add files|Bestanden toevoegen)\s*$/,
		)
		// The hint stands UNDER A LIST, so CnFilesBrowser draws it only when the
		// folder holds something; an empty folder shows the empty state instead.
		// The row is the file the first test in this file dropped. When that
		// upload was refused (OpenRegister refuses every upload until
		// files_antivirus has a working scanner, REQ-UMS-001) the folder is
		// empty and this says so, instead of failing on a missing hint.
		await expect(
			page.locator(
				`[data-testid="cn-files-browser-row"][data-name="${FILE_NAME}"]`,
			),
			'the case folder holds the file the first test dropped; without it there is no list to stand under',
		).toHaveCount(1, { timeout: 20_000 })
		await expect(page.getByTestId('cn-files-browser-drop-hint')).toHaveText(
			/(Or drag files onto this list\.|Of sleep bestanden op deze lijst\.)/,
		)

		// A drag that carries a file, entering and leaving the browser. Nothing
		// is dropped, so the case folder is left as the earlier tests made it.
		const drag = await page.evaluateHandle(() => {
			const data = new DataTransfer()
			data.items.add(new File(['x'], 'drag.txt', { type: 'text/plain' }))
			return data
		})
		await browser.dispatchEvent('dragenter', { dataTransfer: drag })
		const overlay = page.getByTestId('cn-files-browser-drop-overlay')
		await expect(overlay).toHaveText(/(Drop to add|Laat los om toe te voegen)/)
		await expect(page.getByTestId('cn-files-browser-drop-status')).toHaveText(
			/(Drop to add|Laat los om toe te voegen)/,
		)
		await browser.dispatchEvent('dragleave', { dataTransfer: drag })
		await expect(overlay).toHaveCount(0)
	})

	// @e2e openspec/specs/document-projection/spec.md#case-b-sees-as-document-as-a-linked-row
	// @e2e openspec/specs/case-dashboard-view/spec.md#a-document-from-another-case-is-a-linked-row
	test('a document joined from another case is a linked row on that case', async ({
		page,
	}) => {
		test.skip(recordId === '', 'no record was projected for the dropped file')
		const link = await api.post(
			`/index.php/apps/dossiq/api/cases/${caseB}/dossier/${recordId}/link`,
			{
				headers: {
					requesttoken: token,
					'OCS-APIRequest': 'true',
					'Content-Type': 'application/json',
				},
				data: {},
			},
		)
		// 🔴 A 500 HERE IS USUALLY ANOTHER APP, NOT THIS ONE. Measured
		// 2026-09-14 on the shared instance: dossiq creates the join and then
		// zaakafhandelapp's ZGWLogicService::createOio() throws on it
		// ("Argument #1 ($objectUrl) must be of type string, null given"), so
		// the response is 500 while the join exists. That checkout is 41
		// commits stale and its own #665 fixes it. The assertion stays strict
		// on purpose: the endpoint must answer 2xx, and a 500 from a
		// listener is a real failure of the request even when the write
		// landed. Read the server log before reading this as dossiq's bug.
		expect(
			link.ok(),
			`the join must be created, got ${link.status()}`,
		).toBeTruthy()

		await page.goto(`/apps/${REGISTER}/cases/${caseB}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const strip = page.locator('.cn-tabs-widget')
		await expect(strip).toBeVisible({ timeout: 30_000 })
		await strip.getByRole('tab', { name: /^(Files|Bestanden)\b/ }).click()

		const linked = page.locator(
			`[data-testid="cn-files-browser-linked-row"][data-name="${FILE_NAME}"]`,
		)
		await expect(linked).toBeVisible({ timeout: 30_000 })
		await expect(linked.locator('.cn-files-browser__note')).toContainText(
			caseAIdentifier || 'In ',
		)
		// Not a file of this folder: no own row, and nothing that changes the file.
		await expect(
			page.locator(
				`[data-testid="cn-files-browser-row"][data-name="${FILE_NAME}"]`,
			),
		).toHaveCount(0)
		await linked.locator('.cn-files-browser__col-actions button').first().click()
		// The testids sit on the action items; the href is on their anchor.
		await expect(
			page.getByTestId('cn-files-browser-linked-open').locator('a'),
		).toHaveAttribute('href', /\/f\/\d+/)
		// The signed-in download route (REQ-ZAK-009b, #9483); the ZGW DRC URL is
		// for ZGW clients with a token and signs a session user out.
		await expect(
			page.getByTestId('cn-files-browser-linked-download').locator('a'),
		).toHaveAttribute(
			'href',
			/\/api\/informatieobjecten\/[0-9a-f-]{36}\/download$/,
		)
		await expect(page.getByTestId('cn-files-browser-action-rename')).toHaveCount(
			0,
		)

		// Unlinking B leaves A's file alone (REQ-DPR-004).
		const unlink = await api.delete(
			`/index.php/apps/dossiq/api/cases/${caseB}/dossier/${recordId}/link`,
			{
				headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
			},
		)
		expect(unlink.ok()).toBeTruthy()
		expect(
			(await dossierOf(caseA)).some((row) => row.fileName === FILE_NAME),
		).toBe(true)
	})
})
