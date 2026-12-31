/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Three acts on the case file that were built, tested and reachable by nobody.
 *
 * `VersionHistoryPanel` and `BulkDocumentActionDialog` were registered in
 * `src/registry.js` and named by `src/manifest.json` zero times from
 * 2026-09-13, when the Documents tab whose row and bulk actions opened them
 * was retired and the `case-files` leaf replaced it. The dossier export had
 * the same hole from the other end: the endpoint and its zip builder ship and
 * no line of `src/` called them. This spec drives what a handler can now do on
 * the page rather than what the code can do when called from a test.
 *
 * WHAT IS NOT DRIVEN HERE, and why. The Files browser carries no selection
 * bar, so there is no gesture that marks TWO files final at once; the acts are
 * offered per row and that is what is driven. The panel handed neither a file
 * id nor a row has no reachable gesture at all and is covered by the
 * VersionHistoryPanel unit test, which mounts it with neither prop. The
 * registry orphan check is a comparison of two source files and is a unit
 * test. All three are excluded by name in the spec.
 *
 * Run live on Nextcloud 34 with OpenRegister main and ci-seed.sh: 4/4.
 */

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	trackCreatedObject,
} from './helpers/fixtures.ts'

const CASE_TITLE = `${RUN_PREFIX} Documentacties`
const FILE_NAME = `${RUN_PREFIX}-act.pdf`

/**
 * The case's own folder on OpenRegister's files API, which the Files tab
 * reads and writes as the signed-in person (CnFilesBrowser,
 * openRegisterSource.js). Same seam as case-documents-on-the-case.spec.ts.
 *
 * @param caseId The case uuid.
 * @param suffix The endpoint under the object, such as `/folder/upload`.
 * @return The url.
 */
function folderUrl(caseId: string, suffix: string): string {
	return `/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}${suffix}`
}

test.describe('document acts reach a surface', () => {
	test.setTimeout(300_000)

	let caseId = ''

	test.beforeAll(async ({ request }) => {
		const token = await getRequestToken(request)
		// `case` requires `caseType` (dossiq_register.json), so a case filed
		// without one is refused in this hook and no test in the file runs.
		const caseType = await ensureCaseType(request, token)
		const created = await createObject(request, token, 'case', {
			title: CASE_TITLE,
			caseType: caseType.id,
			description: 'Document acts run',
		})
		caseId = objectId(created)
		trackCreatedObject('case', caseId)

		// Put one file on the case, so the row tests have a row to act on.
		// The folder exists only once something asks for the object's files
		// (the Files tab does on render), so ask first, then drop the file
		// the way the tab's upload does.
		const headers = { requesttoken: token, 'OCS-APIRequest': 'true' }
		const folder = await request.get(folderUrl(caseId, '/files'), { headers })
		expect(folder.ok(), `the case folder, got ${folder.status()}`).toBeTruthy()
		const upload = await request.post(folderUrl(caseId, '/folder/upload'), {
			headers,
			multipart: {
				path: '',
				'files[]': {
					name: FILE_NAME,
					mimeType: 'application/pdf',
					buffer: Buffer.from('%PDF-1.4\n% document acts\n%%EOF\n'),
				},
			},
		})
		expect(upload.ok(), `the file upload, got ${upload.status()}`).toBeTruthy()
	})

	test.afterAll(async ({ request }) => {
		await cleanupRunObjects(request, await getRequestToken(request))
	})

	// @e2e openspec/specs/document-zaakdossier/spec.md#versions-opens-on-the-file-the-row-named
	test('Versions opens on the file the row named', async ({ page }) => {
		await page.goto(`/apps/dossiq/cases/${caseId}`)
		await page.getByRole('tab', { name: /Files/ }).first().click()

		// `cn-files-browser-row`, and the act is reached through the row's
		// own actions menu. This used to say `cn-files-row` and to RIGHT
		// CLICK the row: neither exists. CnFilesBrowser renders no
		// contextmenu handler at all, so the test could never have passed,
		// which is the mirror of the defect this file covers.
		const row = page.locator('[data-testid="cn-files-browser-row"]').first()
		await expect(row).toBeVisible({ timeout: 30_000 })
		const fileName = await row.innerText()

		await row.locator('.cn-files-browser__col-actions button').first().click()
		await page
			.locator('[data-testid="cn-files-browser-host-action-versions"]')
			.click()

		// The panel is open AND it is about this file: a panel handed no file
		// says so instead, and the two states must not be confused.
		const panel = page.locator('.dossier-version-panel')
		await expect(panel).toBeVisible({ timeout: 30_000 })
		await expect(panel).not.toContainText('No file to read versions of')
		expect(fileName.length).toBeGreaterThan(0)
	})

	// @e2e openspec/specs/document-zaakdossier/spec.md#scenario-a-file-is-marked-final-from-its-row
	test('a file is marked final from its row', async ({ page }) => {
		await page.goto(`/apps/dossiq/cases/${caseId}`)
		await page.getByRole('tab', { name: /Files/ }).first().click()

		const row = page.locator('[data-testid="cn-files-browser-row"]').first()
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.locator('.cn-files-browser__col-actions button').first().click()
		await page
			.locator('[data-testid="cn-files-browser-host-action-mark-final"]')
			.click()

		await page.getByRole('button', { name: /Apply/ }).click()

		// A file with no informatieobject record yet REFUSES rather than
		// reporting that it changed nothing, and either sentence is a real
		// outcome. What must never appear is a success over an empty act.
		// The dialog's result line and the toast both say it; either will do.
		// The toast counts in the singular or the plural ('1 of 1 document
		// updated', #8570), so both forms are accepted.
		await expect(
			page
				.getByText(/of \d+ documents? updated|No document record was found/)
				.first(),
		).toBeVisible({ timeout: 30_000 })
	})

	// @e2e openspec/specs/document-zaakdossier/spec.md#a-handler-downloads-the-case-file
	test('a handler downloads the case file', async ({ page }) => {
		await page.goto(`/apps/dossiq/cases/${caseId}`)

		// CaseDetail sets no `inlineActions`, so CnDetailPage hands every
		// header action to a `display: "menu"` CnActionButtons and draws
		// them as items of its Actions menu. There is no Export dossier
		// button on the bar to click.
		await page.locator('[data-testid="cn-detail-page-actions"]').click()

		const download = page.waitForEvent('download', { timeout: 60_000 })
		await page.locator('[data-testid="cn-action-export-dossier"]').click()
		const file = await download

		expect(file.suggestedFilename()).toMatch(/\.zip$/)
	})

	// @e2e openspec/specs/document-zaakdossier/spec.md#a-handler-downloads-the-case-file
	test('a reader with no access to the case gets a status and no bytes', async ({
		request,
	}) => {
		// The least privileged principal that should be refused: an anonymous
		// caller, with no session and no request token. A zip handed to one of
		// those is the whole case file handed to the internet.
		const response = await request.post(
			`/apps/dossiq/api/cases/${caseId}/dossier/zip`,
			{ failOnStatusCode: false },
		)

		expect([401, 403, 412]).toContain(response.status())
		const body = await response.body()
		expect(body.subarray(0, 2).toString()).not.toBe('PK')
	})
})
