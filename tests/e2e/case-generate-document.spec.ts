/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Generate document from the case page: the header's Generate document opens
 * the template picker (board DqGenerateDocument), Ontvangstbevestiging is
 * picked and confirmed, and the letter lands on the case's Files tab as a
 * draft, outgoing, written by the person who pressed Generate.
 *
 * Filinq renders the document, so the instance needs filinq enabled: without
 * it the dialog says so and Generate stays off (GenerateDocumentDialog's
 * filinqMissing). The test skips with that reason instead of failing on it.
 *
 * The row's direction and status are read off the case's dossier listing,
 * which is what the Files tab draws: the tab's Columns chooser that would put
 * direction on screen is not reachable on this layout (case-files-columns.spec
 * is red on the same chooser). The Files tab is opened after generating: a
 * tab already open does not reload when the dialog adds the letter.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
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
import {
	dismissSupportDialog,
	openHeaderActionsMenu,
	PAGE_LOAD,
	trackDossiqErrors,
} from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`
const ADMIN = process.env.ADMIN_USER || 'admin'

let api: APIRequestContext
let token: string
let caseId: string
let menuBefore = ''

/**
 * Save the app's menu structure. Generate document sits in the header's
 * actions menu of the full layout.
 *
 * @param value `simple` or `full`.
 */
async function saveMenuStructure(value: string): Promise<void> {
	const saved = await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: value },
	})
	expect(saved.status(), `POST /api/settings menu_structure=${value}`).toBe(200)
}

/**
 * The case's Ontvangstbevestiging documents, from the dossier listing the
 * Files tab draws.
 *
 * @return The listed documents titled Ontvangstbevestiging.
 */
async function lettersOnTheCase(): Promise<any[]> {
	const listed = await api.get(
		`/index.php/apps/${REGISTER}/api/cases/${caseId}/dossier`,
		{
			headers: { 'OCS-APIRequest': 'true' },
		},
	)
	expect(listed.ok(), await listed.text()).toBeTruthy()
	return ((await listed.json()).informatieobjecten ?? []).filter(
		(document: any) => document.title === 'Ontvangstbevestiging',
	)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	const apps = await api.get('/ocs/v2.php/cloud/apps?filter=enabled&format=json', {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const enabled: string[] = apps.ok()
		? ((await apps.json()).ocs?.data?.apps ?? [])
		: []
	test.skip(
		!enabled.includes('filinq'),
		'Filinq renders the document and is not enabled on this instance',
	)

	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('full')

	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} generate a letter`,
			caseType: caseTypeId,
		}),
	)
})

test.afterAll(async () => {
	if (api === undefined) {
		return
	}
	if (menuBefore !== '') {
		await saveMenuStructure(menuBefore === 'simple' ? 'simple' : 'full')
	}
	await cleanupRunObjects(api, token, ['case'])
	await api.dispose()
})

test.describe('generate document from the case', () => {
	// @e2e beschikking-generatie::generate-a-letter-onto-the-documents-tab
	test('Ontvangstbevestiging lands on the Files tab as an outgoing draft by you', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		// Nothing on the case yet, so the row below is this run's letter.
		expect(await lettersOnTheCase(), 'a fresh case has no letter').toHaveLength(
			0,
		)

		await openHeaderActionsMenu(page)
		await page.getByTestId('cn-action-generate-document').click()

		const picker = page.getByTestId('generate-document-template')
		await expect(picker).toBeVisible({ timeout: 20_000 })
		// The library's own Ontvangstbevestiging (it states its version); Filinq
		// keeps one of the same name for the intake rule.
		await picker
			.getByText('Ontvangstbevestiging', { exact: true })
			.first()
			.click()
		await page.getByTestId('generate-document-confirm').click()
		await expect(page.getByText('Document added to the case.')).toBeVisible({
			timeout: 60_000,
		})
		await page.getByTestId('cn-dialog-close').click()

		// THEN the Files tab shows the letter.
		await page.getByRole('tab', { name: /^Files/ }).click()
		const row = page.getByRole('row', { name: /Ontvangstbevestiging/ })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText('Ontvangstbevestiging.pdf')

		// AND it is a draft, outgoing, written by whoever pressed Generate.
		const documents = await lettersOnTheCase()
		expect(documents, 'one generated letter on the case').toHaveLength(1)
		expect(documents[0].status).toBe('draft')
		expect(documents[0].direction).toBe('outgoing')
		expect(documents[0].auteur).toBe(ADMIN)

		expect(errors).toHaveLength(0)
	})
})
