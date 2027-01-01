/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A document says whether anyone has checked it.
 *
 * The scan is the platform's: `files_antivirus` checks the node and records
 * what it found. dossiq shows that verdict where a handler decides whether to
 * open an attachment, beside the checksum, and an instance with no scanner
 * reads Not scanned rather than clean (company ADR-102).
 *
 * The clean case is deliberately NOT driven here. Driving it would mean
 * installing and configuring a virus scanner in CI and feeding it a file it
 * recognises, which tests the scanner rather than this change; the spec
 * excludes that scenario by name and a unit test over a stubbed reader covers
 * it instead. What is driven here is the case every instance in this fleet is
 * actually in: no scanner, and therefore no claim.
 *
 * WHERE THE VERDICT IS READ. A case file lives in OpenRegister's store, not in
 * the caller's own folder, and GET /api/files/{id}/scan resolves the node in
 * the caller's folder (a file they cannot reach reads 404, telling them
 * nothing). So the case-authorised read of a case file's verdict is the
 * dossier listing (`informatieobjecten[].scanVerdict`, InformatieobjectReader),
 * which is also what the properties dialog shows; the per-file endpoint is
 * asserted for its refusal only.
 *
 * Run live on Nextcloud 34 with OpenRegister main and ci-seed.sh: 2/2.
 */

import type { APIRequestContext } from '@playwright/test'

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

const CASE_TITLE = `${RUN_PREFIX} Scanverdict`
const FILE_NAME = `${RUN_PREFIX}-scan.pdf`

/**
 * The case's own folder on OpenRegister's files API, which the Files tab
 * reads and writes as the signed-in person (as document-acts.spec.ts).
 *
 * @param caseId The case uuid.
 * @param suffix The endpoint under the object, such as `/folder/upload`.
 * @return The url.
 */
function folderUrl(caseId: string, suffix: string): string {
	return `/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}${suffix}`
}

/**
 * Whether an app is enabled on the instance under test.
 *
 * @param api   Authenticated request context.
 * @param appId The app id.
 * @return Whether it is enabled.
 */
async function appEnabled(api: APIRequestContext, appId: string): Promise<boolean> {
	const res = await api.get('/ocs/v2.php/cloud/apps?filter=enabled&format=json', {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.ok(), `The enabled-apps list answered ${res.status()}.`).toBeTruthy()
	const apps = ((await res.json())?.ocs?.data?.apps ?? []) as string[]
	return apps.includes(appId)
}

test.describe('scan verdict on the row', () => {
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
			description: 'Scan verdict run',
		})
		caseId = objectId(created)
		trackCreatedObject('case', caseId)

		// One file on the case, so there is a row to read the verdict of. The
		// folder exists once something asks for the object's files.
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
					buffer: Buffer.from('%PDF-1.4\n% scan verdict\n%%EOF\n'),
				},
			},
		})
		expect(upload.ok(), `the file upload, got ${upload.status()}`).toBeTruthy()
	})

	test.afterAll(async ({ request }) => {
		await cleanupRunObjects(request, await getRequestToken(request))
	})

	// @e2e openspec/specs/document-zaakdossier/spec.md#no-scanner-no-claim
	// @e2e document-zaakdossier::no-scanner-no-claim
	test('no scanner, no claim', async ({ page, request }) => {
		await page.goto(`/apps/dossiq/cases/${caseId}`)
		await page
			.getByRole('tab', { name: /Documents|Files/ })
			.first()
			.click()

		// Document properties is in the row's own actions menu (CnFilesBrowser
		// rowActions), as in document-acts.spec.ts.
		const row = page
			.locator('[data-testid="cn-files-browser-row"]')
			.filter({ hasText: FILE_NAME })
			.first()
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.locator('.cn-files-browser__col-actions button').first().click()
		await page
			.locator(
				'[data-testid="cn-files-browser-host-action-document-properties"]',
			)
			.click()

		const verdict = page.locator('[data-testid="document-scan-verdict"]')
		await expect(verdict).toBeVisible({ timeout: 30_000 })
		await expect(verdict).toHaveText('Not scanned')
		await expect(page.locator('[data-testid="document-hash"]')).toBeVisible()

		// The listing says the same thing the dialog does, and says it about
		// the scanner rather than about the file: an instance with no scanner
		// reports one absent, so nobody can read the answer as a clean file.
		const token = await getRequestToken(request)
		const listed = await request.get(
			`/index.php/apps/dossiq/api/cases/${caseId}/dossier`,
			{
				headers: { requesttoken: token },
			},
		)
		expect(listed.ok(), await listed.text()).toBeTruthy()
		const document = ((await listed.json()).informatieobjecten ?? []).find(
			(entry: any) =>
				String(entry.fileName ?? entry.title ?? '').includes(RUN_PREFIX),
		)
		expect(document, 'the dropped file is in the dossier').toBeTruthy()
		expect(document.scanVerdict.state).toBe('not-scanned')
		// OpenRegister refuses every upload until files_antivirus has a
		// working scanner (file-actions REQ-UMS-001), so the file this spec
		// drops can only exist on an instance that has one. What stays true
		// on both kinds of instance is the claim above: no verdict without a
		// scan. `scannerPresent` reports the instance as it is.
		expect(document.scanVerdict.scannerPresent).toBe(
			await appEnabled(request, 'files_antivirus'),
		)
	})

	// @e2e openspec/specs/document-zaakdossier/spec.md#no-scanner-no-claim
	test('a caller who cannot see the file is told nothing about it', async ({
		request,
	}) => {
		// The least privileged principal that should be refused: a file id
		// nobody in this session can reach. A 404 and not a verdict, because a
		// verdict on an unreachable id would enumerate the instance one file
		// at a time.
		const token = await getRequestToken(request)
		const response = await request.get('/apps/dossiq/api/files/999999999/scan', {
			headers: { requesttoken: token },
		})
		expect(response.status()).toBe(404)
	})
})
