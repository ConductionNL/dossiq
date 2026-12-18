/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The search page finds a document on a case (dossiq#6606, board
 * DqSearchResults): a file uploaded to a case is found by a word of its name,
 * counted under Documents, names its case under Linked, and stays out of the
 * results of a reader who may not see the case.
 *
 * The Documents kind reads the document records (`informatieobject`) through
 * OpenRegister's search, as the reader. Nextcloud's file search, which the
 * kind used before, never returned a case file: case files sit in
 * OpenRegister's folder, not in the reader's own files.
 *
 * WHAT THIS SPEC WRITES, AND WHAT IT LEAVES. One case (archival, purged), one
 * document type, and one file uploaded through the case's dossier with the
 * record and join that makes. The join, the record and the type are removed
 * in afterAll; the case is purged.
 *
 * @spec openspec/specs/search-result/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { readFileSync } from 'fs'
import { resolve } from 'path'
import {
	captureStorageState,
	STORAGE_STATE,
	storageStatePath,
} from './helpers/auth.ts'
import {
	adoptableCaseTypes,
	createObject,
	getRequestToken,
	objectId,
	purgeObject,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	tryDeleteObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

/** A word only this run's file carries, so the search finds this file and nothing else. */
const WORD = `Zoekproef${Date.now().toString(36)}`
const FILE_NAME = `${WORD} kapvergunning.pdf`

/** The ordinary user `ci-seed.sh` creates; it is not on the case. */
const PLAIN_USER = process.env.E2E_USER_NAME || 'e2euser'
const PLAIN_PASS = process.env.E2E_USER_PASS || 'e2e-user-pass'

/**
 * Whether the installed nextcloud-vue resolves a result's owner through a join
 * (`relatedThrough`, nextcloud-vue#3340). Without it the documents are found
 * and counted, but the Linked cell stays empty, so that one test waits for the
 * library version that has it.
 */
const LIBRARY_RESOLVES_THROUGH_A_JOIN = (() => {
	try {
		return readFileSync(
			resolve(
				__dirname,
				'../../node_modules/@conduction/nextcloud-vue/dist/esm/composables/indexSources.js',
			),
			'utf8',
		).includes('relatedThrough')
	} catch {
		return false
	}
})()

let api: APIRequestContext
let token: string
let caseId = ''
let caseIdentifier = ''
let recordId = ''
let typeId = ''

test.describe('Search finds a document on a case', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(120_000)
		api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		token = await getRequestToken(api)

		const chosen = (await adoptableCaseTypes(api))[0]
		expect(
			chosen,
			'the instance must ship at least one published case type',
		).toBeTruthy()
		const created = await seedCase(api, token, {
			title: `${RUN_PREFIX} Search finds its documents`,
			caseType: objectId(chosen),
			startDate: new Date().toISOString().slice(0, 10),
		})
		caseId = objectId(created)
		caseIdentifier = String(
			created.identifier
				?? (await showObject(api, 'case', caseId)).identifier
				?? '',
		)

		// Upload through the case's dossier, as the Documents card does. OpenRegister's own folder upload
		// refuses every file while no files_antivirus scanner is configured (REQ-UMS-001), which a test
		// instance does not have; the dossier upload files the record and its join the same way.
		const type = await createObject(api, token, 'informatieobjecttype', {
			description: `${RUN_PREFIX} Search document`,
			informatieobjectcategorie: 'incoming',
			vertrouwelijkheidaanduiding: 'openbaar',
		})
		typeId = objectId(type)
		const put = await api.post(
			`/index.php/apps/dossiq/api/cases/${caseId}/dossier`,
			{
				headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
				multipart: {
					metadata: JSON.stringify({ informatieobjecttype: typeId }),
					'files[]': {
						name: FILE_NAME,
						mimeType: 'application/pdf',
						buffer: Buffer.from('%PDF-1.4\n% search fixture\n%%EOF\n'),
					},
				},
			},
		)
		expect(
			put.ok(),
			`the upload must succeed, got ${put.status()} ${await put.text()}`,
		).toBeTruthy()

		// Wait for OpenRegister's search to find the document record.
		await expect
			.poll(
				async () => {
					const res = await api.get(
						`/index.php/apps/openregister/api/objects/${REGISTER}/informatieobject`,
						{
							headers: { 'OCS-APIRequest': 'true' },
							params: { _search: WORD },
						},
					)
					const rows: any[] = res.ok()
						? ((await res.json())?.results ?? [])
						: []
					recordId = rows.length > 0 ? objectId(rows[0]) : ''
					return recordId
				},
				{
					timeout: 30_000,
					message: 'the uploaded file must gain a document record',
				},
			)
			.not.toBe('')
	})

	test.afterAll(async () => {
		if (recordId !== '') {
			const joins = await api
				.get(
					`/index.php/apps/openregister/api/objects/${REGISTER}/zaakinformatieobject`,
					{
						headers: { 'OCS-APIRequest': 'true' },
						params: { informatieobject: recordId },
					},
				)
				.catch(() => null)
			const rows: any[] =
				joins && joins.ok() ? ((await joins.json())?.results ?? []) : []
			for (const join of rows) {
				await tryDeleteObject(
					api,
					token,
					'zaakinformatieobject',
					objectId(join),
				).catch(() => undefined)
			}
		}
		if (recordId !== '') {
			await tryDeleteObject(api, token, 'informatieobject', recordId).catch(
				() => undefined,
			)
		}
		if (caseId !== '') {
			await purgeObject(api, token, 'case', caseId).catch(() => undefined)
		}
		if (typeId !== '') {
			await tryDeleteObject(api, token, 'informatieobjecttype', typeId).catch(
				() => undefined,
			)
		}
		await api.dispose()
	})

	test('finds the document by a word of its name and counts it under Documents', async ({
		page,
	}) => {
		await page.goto(`/apps/dossiq/search?q=${encodeURIComponent(WORD)}`)
		await dismissSupportDialog(page)
		const row = page.getByRole('row', { name: new RegExp(WORD) })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText(/Document/)
		// Documents counts it: the All chip and the count line name one result.
		await expect(page.getByText(/^1 /).first()).toBeVisible()
	})

	test('names the case under Linked', async ({ page }) => {
		test.skip(
			!LIBRARY_RESOLVES_THROUGH_A_JOIN,
			'The installed @conduction/nextcloud-vue has no search relatedThrough yet (nextcloud-vue#3340); the Linked cell needs it (dossiq#6606).',
		)
		await page.goto(`/apps/dossiq/search?q=${encodeURIComponent(WORD)}`)
		await dismissSupportDialog(page)
		const row = page.getByRole('row', { name: new RegExp(WORD) })
		await expect(row).toBeVisible({ timeout: 30_000 })
		// The subtitle names the case file and the Linked cell the case, by its identifier
		// ("case file 2026-0110" / "dossier zaak 2026-0110", "Case 2026-0110" / "Zaak 2026-0110").
		await expect(row).toContainText(caseIdentifier)
		await expect(
			row
				.getByRole('cell')
				.filter({ hasText: new RegExp(`(Case|Zaak) ${caseIdentifier}`) }),
		).toHaveCount(1)
	})

	test('stays out of the results of a reader who may not see the case', async ({
		browser,
		baseURL,
	}) => {
		const plainState = storageStatePath(PLAIN_USER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: PLAIN_USER,
			password: PLAIN_PASS,
			statePath: plainState,
		})
		const context = await browser.newContext({
			baseURL,
			storageState: plainState,
		})
		const page = await context.newPage()
		await page.goto(`/apps/dossiq/search?q=${encodeURIComponent(WORD)}`)
		await dismissSupportDialog(page)
		await expect(page.locator('.cn-index-page')).toBeVisible({ timeout: 30_000 })
		await expect(page.getByRole('row', { name: new RegExp(WORD) })).toHaveCount(
			0,
		)
		await context.close()
	})
})
