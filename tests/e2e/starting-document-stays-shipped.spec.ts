/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A starting document that stays the shipped file, byte for byte
 * (case-management spec, "A starting document can follow the organisation's
 * house style"): with the setting off ("The setting is off"), and with the
 * setting on while theming names the file's own organisation and sets no
 * colour and no logo ("Theming names the file's own organisation").
 *
 * A case type of this run offers the Collegeadvies the besluitvorming package
 * ships, with the `startingFileStyle` declaration the package carries. In the
 * first test theming names another organisation ("Gemeente Baarn"), so a
 * document that followed the house style anyway would differ from the
 * shipped file.
 *
 * A handler then makes the document from the case's Files tab (New document,
 * pick the type, Make and open), and the stored file is downloaded and
 * compared with the shipped file read from this checkout.
 *
 * The setting and theming's name and colour are app config with no HTTP setter a test
 * may use, so they are set through occ (NEXTCLOUD_ROOT or DOSSIQ_E2E_OCC, as
 * the suite's global setup already requires) and put back afterwards.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { openCasePanel } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

const ADMIN = process.env.ADMIN_USER ?? 'admin'
const STARTING_FILE = 'packages/besluitvorming/documents/Collegeadvies.docx'
const SHIPPED = readFileSync(resolve(__dirname, '../../lib/Settings', STARTING_FILE))
const TYPE_NAME = `${RUN_PREFIX} Collegeadvies`
const SETTING = 'starting_documents_follow_house_style'

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'
const configBefore: Array<[string, string, string]> = []
let caseId = ''
const madeFiles: string[] = []

/**
 * WebDAV refuses this context's session cookie without the request token
 * (Nextcloud's CSRF check on a cookie session), so the token rides along.
 *
 * @return The headers.
 */
function davHeaders(): Record<string, string> {
	return { requesttoken: token, 'OCS-APIRequest': 'true' }
}

/**
 * A WebDAV search for one file by its id, in the admin's files.
 *
 * @param fileId The file id.
 * @return The request body.
 */
function searchByFileId(fileId: number): string {
	return `<?xml version="1.0" encoding="UTF-8"?>
<d:searchrequest xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns">
 <d:basicsearch>
  <d:select><d:prop><oc:fileid/></d:prop></d:select>
  <d:from><d:scope><d:href>/files/${ADMIN}</d:href><d:depth>infinity</d:depth></d:scope></d:from>
  <d:where><d:eq><d:prop><oc:fileid/></d:prop><d:literal>${fileId}</d:literal></d:eq></d:where>
 </d:basicsearch>
</d:searchrequest>`
}

/**
 * Read one app config value through occ, '' when it is not set.
 *
 * @param app The app id.
 * @param key The key.
 * @return The value.
 */
async function appValue(app: string, key: string): Promise<string> {
	const { code, output } = await occRun(['config:app:get', app, key])
	return code === 0 ? output.trim() : ''
}

/**
 * Set or remove one app config value through occ.
 *
 * @param app   The app id.
 * @param key   The key.
 * @param value The value, '' to remove it.
 */
async function setAppValue(app: string, key: string, value: string): Promise<void> {
	const args =
		value === ''
			? ['config:app:delete', app, key]
			: ['config:app:set', app, key, `--value=${value}`]
	const { code, output } = await occRun(args)
	expect(code, `occ ${args.join(' ')}: ${output}`).toBe(0)
}

/**
 * Make the starting document on the case from its Files tab, and read back
 * the bytes that were stored.
 *
 * @param page The page.
 * @return The stored file.
 */
async function makeDocument(page: Page): Promise<Buffer> {
	await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const panel = await openCasePanel(page, 'documents')

	await panel
		.getByRole('button', { name: /^(New document|Nieuw document)$/ })
		.click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.getByTestId('starting-document-make') })
	await expect(dialog).toBeVisible({ timeout: 20_000 })
	await dialog
		.getByTestId('starting-document-type')
		.filter({ hasText: TYPE_NAME })
		.locator('label, .checkbox-radio-switch__content')
		.first()
		.click()

	// Make and open navigates to the editor straight away, which drops the
	// answer's body, so the answer is read on its way to the page.
	let answer: { status: number; body: string } | null = null
	await page.route(/\/starting-documents\/[^/?]+$/, async (route) => {
		if (route.request().method() !== 'POST') {
			await route.continue()
			return
		}
		const response = await route.fetch()
		answer = { status: response.status(), body: await response.text() }
		await route.fulfill({ response })
	})
	await dialog.getByTestId('starting-document-make').click()
	await expect.poll(() => answer?.status, { timeout: 30_000 }).toBe(200)
	const { fileId } = JSON.parse(answer!.body)
	expect(Number(fileId)).toBeGreaterThan(0)

	// The stored file, found by its id over WebDAV.
	const found = await api.fetch(`/remote.php/dav/`, {
		method: 'SEARCH',
		headers: { ...davHeaders(), 'Content-Type': 'text/xml' },
		data: searchByFileId(Number(fileId)),
	})
	expect(found.status()).toBe(207)
	const href = /<d:href>([^<]+)<\/d:href>/.exec(await found.text())?.[1]
	expect(href, `file ${fileId} is in the handler's files`).toBeTruthy()
	madeFiles.push(href!)
	const download = await api.get(href!, { headers: davHeaders() })
	expect(download.status()).toBe(200)
	return download.body()
}

test.describe('A starting document that stays the shipped file', () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: ADMIN,
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		// The full structure draws the Files tab with its New document action.
		structureBefore = await pinMenuStructure(api, token, 'full')

		for (const [app, key] of [
			['dossiq', SETTING],
			['theming', 'name'],
			['theming', 'color'],
			['theming', 'primary_color'],
		]) {
			configBefore.push([app, key, await appValue(app, key)])
		}

		const caseTypeId = (await seedStateMachine(api, token)).caseTypeId
		await createObject(api, token, 'documentType', {
			name: TYPE_NAME,
			description: 'Het voorstel-/adviesdocument',
			caseType: caseTypeId,
			startingFile: STARTING_FILE,
			// The besluitvorming package's own declaration: with the setting
			// on, this is what would be swapped.
			startingFileStyle: {
				organisation: 'Gemeente Zuiddrecht',
				texts: {
					'Gemeente Zuiddrecht is fictief; alle personen, zaken en stukken zijn verzonnen.':
						'Alle personen, zaken en stukken in dit stuk zijn verzonnen.',
				},
				colours: {
					'3669A5': 'primary',
					'234A78': 'primary-hover',
					EAF0F7: 'primary-light',
					CC0000: 'primary',
				},
				logo: 'word/media/image1.png',
			},
		})
		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Collegevoorstel zonder huisstijl`,
				caseType: caseTypeId,
			}),
		)
	})

	test.afterAll(async () => {
		for (const file of madeFiles) {
			await api.delete(file, { headers: davHeaders() })
		}
		for (const [app, key, value] of configBefore) {
			await setAppValue(app, key, value)
		}
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token, [
			'caseDocument',
			'informatieobject',
			'documentType',
		])
		await api.dispose()
	})

	// @e2e case-management::the-setting-is-off
	test('with the setting off the document is the shipped Collegeadvies', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await setAppValue('dossiq', SETTING, '')
		await setAppValue('theming', 'name', 'Gemeente Baarn')

		const stored = await makeDocument(page)
		expect(stored.length, 'the stored file has the shipped size').toBe(
			SHIPPED.length,
		)
		expect(
			Buffer.compare(stored, SHIPPED),
			'the stored file is the shipped Collegeadvies, byte for byte',
		).toBe(0)
	})

	// @e2e case-management::theming-names-the-files-own-organisation
	test("theming naming the file's own organisation leaves the document as shipped", async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await setAppValue('dossiq', SETTING, '1')
		await setAppValue('theming', 'name', 'Gemeente Zuiddrecht')
		await setAppValue('theming', 'color', '')
		await setAppValue('theming', 'primary_color', '')

		const stored = await makeDocument(page)
		expect(stored.length, 'the stored file has the shipped size').toBe(
			SHIPPED.length,
		)
		expect(
			Buffer.compare(stored, SHIPPED),
			'the stored file is the shipped Collegeadvies, byte for byte',
		).toBe(0)
	})
})
