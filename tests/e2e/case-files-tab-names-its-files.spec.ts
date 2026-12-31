/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case Files tab names its files: a case with two documents in its
 * folder lists both, each row carrying the file's own name (the rehearsal of
 * 15 Oct showed icon-only rows when the name column was dropped).
 *
 * The two documents are filed through the dossier API, which puts them in the
 * case's folder; the rows are then read on screen. The names are
 * run-prefixed, so other sessions' fixtures on a shared instance cannot pass
 * for them.
 *
 * @spec openspec/specs/case-management/spec.md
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

const DOSSIER_BASE = `/index.php/apps/${REGISTER}/api/cases`

let api: APIRequestContext
let token = ''
let caseId = ''

const FILES = [`${RUN_PREFIX}-aanvraag.md`, `${RUN_PREFIX}-bouwtekening.md`]

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} files tab`,
			caseType: caseTypeId,
		}),
	)
	for (const name of FILES) {
		const filed = await api.post(`${DOSSIER_BASE}/${caseId}/dossier`, {
			headers: { requesttoken: token },
			multipart: {
				files: {
					name,
					mimeType: 'text/markdown',
					buffer: Buffer.from(`# ${name}`),
				},
				metadata: JSON.stringify({
					title: name,
					informatieobjecttype: 'Aanvraag',
					direction: 'incoming',
				}),
			},
		})
		expect(filed.ok(), await filed.text()).toBeTruthy()
	}
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

// @e2e case-management::the-files-tab-names-its-files
test("the Files tab shows each file's name on its row", async ({ page }) => {
	test.setTimeout(120_000)
	const errors = trackDossiqErrors(page)
	await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await page.getByRole('tab', { name: 'Files' }).click()

	const rows = page.getByRole('row', { name: new RegExp(RUN_PREFIX) })
	await expect(rows).toHaveCount(FILES.length, { timeout: 30_000 })
	for (const name of FILES) {
		const row = page
			.getByTestId('cn-files-browser-row')
			.and(page.locator(`[data-name="${name}"]`))
		await expect(row, `a row holds ${name}`).toHaveCount(1)
		const cell = row.getByTestId('cn-files-browser-cell-name')
		await expect(cell.getByText(name, { exact: true })).toBeVisible()
	}
	expect(errors).toHaveLength(0)
})
