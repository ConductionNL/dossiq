/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A final document's earlier versions are listed and none of them can be
 * restored (REQ-ZAK-006b).
 *
 * The scenario's old home, `case-documents.spec.ts`, left the tree around
 * 11 Nov, and its check sat in a loop over `restore.count()`, so a panel with
 * no Restore button at all was green (e2e-citation-integrity 1.8). This spec
 * counts the rows and the buttons before it reads their state.
 *
 * WHAT THIS SPEC WRITES, AND WHAT IT LEAVES. One case (purged), one file in
 * its folder written three times over WebDAV, so the versions backend holds
 * two earlier versions, and the informatieobject the projection makes for it,
 * marked final through dossiq's own bulk status route (the route the row's
 * Mark as final posts to). The file and the record are removed in afterAll.
 *
 * The versions are read through dossiq's case route
 * (`/api/cases/{caseId}/files/{fileId}/versions`), not the reader's versions
 * DAV: OpenRegister keeps object folders in its system user's home, so that
 * DAV holds none of them (decision 29 Nov, option a).
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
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
	tryDeleteObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const FILE_NAME = `${RUN_PREFIX}-besluit.pdf`

/** Three writes leave the current file and two earlier versions. */
const WRITES = 3

let api: APIRequestContext
let token: string
let caseId = ''
let recordId = ''
let fileId = 0

/**
 * The case's dossier listing: one row per document, with its file id and status.
 *
 * @return The rows.
 */
async function dossier(): Promise<any[]> {
	const res = await api.get(`/index.php/apps/dossiq/api/cases/${caseId}/dossier`, {
		headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
	})
	if (!res.ok()) {
		return []
	}
	const body = await res.json()
	return Array.isArray(body?.informatieobjecten) ? body.informatieobjecten : []
}

/**
 * The file's earlier versions, as dossiq's case route lists them.
 *
 * @return The versions.
 */
async function versions(): Promise<any[]> {
	const res = await api.get(
		`/index.php/apps/dossiq/api/cases/${caseId}/files/${fileId}/versions`,
		{
			headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
		},
	)
	if (!res.ok()) {
		return []
	}
	const body = await res.json()
	return Array.isArray(body?.versions) ? body.versions : []
}

test.describe('a final document cannot be restored to an earlier version', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(150_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const caseTypes = await adoptableCaseTypes(api)
		expect(
			caseTypes[0],
			'the instance must ship at least one published case type',
		).toBeTruthy()
		const created = await seedCase(api, token, {
			title: `${RUN_PREFIX} Final document versions`,
			caseType: objectId(caseTypes[0]),
			startDate: new Date().toISOString().slice(0, 10),
		})
		caseId = objectId(created)

		// Through OpenRegister's object files API, not WebDAV: the case's folder
		// sits in OpenRegister's own home and the signed-in user's DAV has no
		// path to it. The first write adds the file, each later one replaces
		// its content and keeps the previous content as a version. A version is
		// named by its second, so the writes are spaced a little over one apart.
		const filesUrl = `/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/files`
		const headers = { requesttoken: token, 'OCS-APIRequest': 'true' }
		const added = await api.post(filesUrl, {
			headers,
			data: { name: FILE_NAME, content: '%PDF-1.4\n% write 1\n%%EOF\n' },
		})
		expect(
			added.ok(),
			`adding the file must succeed, got ${added.status()} ${await added.text()}`,
		).toBeTruthy()
		const addedBody = await added.json()
		fileId = Number(addedBody?.id ?? addedBody?.fileId ?? 0)
		expect(fileId, 'the added file must carry its id').toBeGreaterThan(0)
		for (let write = 2; write <= WRITES; write++) {
			await new Promise((resolve) => setTimeout(resolve, 1_200))
			const put = await api.put(`${filesUrl}/${fileId}`, {
				headers,
				data: { content: `%PDF-1.4\n% write ${write}\n%%EOF\n` },
			})
			expect(
				put.ok(),
				`write ${write} must succeed, got ${put.status()}`,
			).toBeTruthy()
		}

		await expect
			.poll(
				async () =>
					(await dossier()).find((row) => row.fileName === FILE_NAME)
					?? null,
				{
					timeout: 30_000,
					message: 'the file must gain an informatieobject',
				},
			)
			.not.toBeNull()
		const record = (await dossier()).find((row) => row.fileName === FILE_NAME)
		recordId = String(record.id ?? record['@self']?.id ?? '')
		expect(recordId).not.toBe('')
		expect(Number(record.fileId), 'the record must be the added file').toBe(
			fileId,
		)

		// Final through the route the row's Mark as final posts to.
		const final = await api.post(
			'/index.php/apps/dossiq/api/informatieobjecten/bulk/status',
			{
				headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
				data: { ids: [recordId], status: 'final' },
			},
		)
		expect(
			final.ok(),
			`marking the document final must succeed, got ${final.status()}`,
		).toBeTruthy()
		await expect
			.poll(
				async () =>
					(await dossier()).find((row) => row.fileName === FILE_NAME)
						?.status,
				{
					timeout: 20_000,
					message: 'the document must read as final',
				},
			)
			.toBe('final')
		await expect
			.poll(async () => (await versions()).length, {
				timeout: 20_000,
				message: `the versions backend must hold ${WRITES - 1} earlier versions`,
			})
			.toBe(WRITES - 1)
	})

	test.afterAll(async () => {
		if (fileId > 0) {
			await api
				.delete(
					`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/files/${fileId}`,
					{
						headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
					},
				)
				.catch(() => undefined)
		}
		if (recordId !== '') {
			await tryDeleteObject(api, token, 'informatieobject', recordId).catch(
				() => undefined,
			)
		}
		if (caseId !== '') {
			await purgeObject(api, token, 'case', caseId).catch(() => undefined)
		}
		await api.dispose()
	})

	// @e2e openspec/specs/document-zaakdossier/spec.md#req-zak-006b-restore-is-disabled-for-definitief-documents
	test('lists both earlier versions with Restore disabled on each', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const strip = page.locator('.cn-tabs-widget')
		await expect(strip).toBeVisible({ timeout: 30_000 })
		await strip.getByRole('tab', { name: /^(Files|Bestanden)\b/ }).click()

		const row = page.locator(
			`[data-testid="cn-files-browser-row"][data-name="${FILE_NAME}"]`,
		)
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.locator('.cn-files-browser__col-actions button').first().click()
		await page.getByTestId('cn-files-browser-host-action-versions').click()

		const panel = page.locator('.dossier-version-panel')
		await expect(panel).toBeVisible({ timeout: 30_000 })

		// Both versions are listed. Counted first: every check below is over
		// these rows, and over zero rows each of them would hold.
		const items = panel.locator('.dossier-version-panel__item')
		await expect(items).toHaveCount(WRITES - 1, { timeout: 20_000 })

		const restore = items.getByRole('button', { name: /^(Restore|Herstellen)$/ })
		await expect(restore).toHaveCount(WRITES - 1)
		for (let i = 0; i < WRITES - 1; i++) {
			await expect(restore.nth(i)).toBeDisabled()
			await expect(restore.nth(i)).toHaveAttribute(
				'title',
				/^(Final documents cannot be modified|Definitieve documenten kunnen niet worden gewijzigd)$/,
			)
		}

		// Download stays offered: a final document's history is readable.
		await expect(
			items.getByRole('button', { name: /^(Download|Downloaden)$/ }),
		).toHaveCount(WRITES - 1)
	})
})
