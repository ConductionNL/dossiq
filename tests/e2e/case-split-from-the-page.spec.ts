/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Splitting a case in two FROM THE CASE PAGE: the header action "Split in
 * two" opens CaseSplitDialog, the handler names the new case, ticks two of the
 * four documents and one of the two parties, and presses Split.
 *
 * splitting-a-case-and-its-incidents.spec.ts never splits: it moves one
 * caseDocument row by hand over the API and reads a case type's
 * `splittableParts` back. This file drives the act a handler performs and
 * reads both halves back: on screen through the split dialog, which lists
 * what a case holds, and on the record for the parties and the reference.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedDocument,
	showObject,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const ORIGINAL_TITLE = `${RUN_PREFIX} Twee klachten op een formulier`
const NEW_TITLE = `${RUN_PREFIX} Klacht over de groenvoorziening`
const SECOND_TITLE = `${RUN_PREFIX} Klacht over de straatverlichting`

let api: APIRequestContext
let token: string
let caseId = ''
const documentIds: string[] = []
const names = ['Foto boom', 'Foto stoep', 'Brief bewoner', 'Kaart'].map(
	(name) => `${RUN_PREFIX} ${name}`,
)
const partyIds: string[] = []

/**
 * The caseDocument rows on a case, by id.
 *
 * @param id The case uuid.
 * @return The ids of the documents on that case.
 */
async function documentsOn(id: string): Promise<string[]> {
	const rows = await listObjects(api, 'caseDocument', { case: id })
	return rows.map((row: any) => objectId(row)).sort()
}

/**
 * The role rows on a case, by id.
 *
 * @param id The case uuid.
 * @return The ids of the parties on that case.
 */
async function partiesOn(id: string): Promise<string[]> {
	const rows = await listObjects(api, 'role', { case: id })
	return rows.map((row: any) => objectId(row)).sort()
}

/**
 * Tick one of the dialog's switches, whichever element carries its testid.
 *
 * @param row The switch, by its testid.
 */
async function tick(row: Locator): Promise<void> {
	// The testid lands on the input or on its wrapper, depending on the library.
	const box = row.locator('xpath=self::input | .//input').first()
	await box.check({ force: true })
	await expect(box).toBeChecked()
}

/**
 * Open the split dialog on the case on screen and read which documents it
 * offers, then close it again without splitting.
 *
 * @param page    The page, on a case.
 * @param listed  Document titles the case must hold.
 * @param missing Document titles the case must no longer hold.
 */
async function expectDocumentsListed(
	page: Page,
	listed: string[],
	missing: string[],
): Promise<void> {
	await clickHeaderAction(page, 'cn-action-case-split')
	const documents = page.getByTestId('case-split-documents')
	await expect(documents).toBeVisible(PAGE_LOAD)
	for (const title of listed) {
		await expect(documents).toContainText(title)
	}
	for (const title of missing) {
		await expect(documents).not.toContainText(title)
	}
	await page.getByTestId('case-split-cancel').click()
	await expect(page.getByTestId('case-split-dialog')).toBeHidden()
}

/**
 * A case named on the Related tab's related-cases card, whichever relation
 * group it sits in: the group holding it is opened first.
 *
 * @param page  The page, on the Related tab.
 * @param title The other case's title.
 */
async function expectRelated(page: Page, title: string): Promise<void> {
	const widget = page.locator('.cn-related-objects-widget').first()
	await expect(widget.getByRole('tab').first()).toBeVisible(PAGE_LOAD)
	const row = widget
		.locator('.cn-related-objects-widget__row')
		.filter({ hasText: title })
	for (const tab of await widget.getByRole('tab').all()) {
		await tab.click()
		if (await row.isVisible()) {
			return
		}
	}
	await expect(
		row,
		`no relation group on the Related tab names ${title}`,
	).toBeVisible()
}

test.describe('splitting a case from the case page', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseTypeId = (await ensureCaseType(api, token)).id
		caseId = objectId(
			await seedCase(api, token, {
				title: ORIGINAL_TITLE,
				caseType: caseTypeId,
			}),
		)

		for (const name of names) {
			const document = await seedDocument(api, token, { title: name })
			const link = await createObject(api, token, 'caseDocument', {
				case: caseId,
				document: document['@self']?.uri,
				title: name,
			})
			documentIds.push(objectId(link))
		}

		const roleType = (await listObjects(api, 'roleType'))[0]
		expect(
			roleType,
			'the instance must declare at least one role type',
		).toBeTruthy()
		for (const name of ['Melder', 'Buurman']) {
			const role = await createObject(api, token, 'role', {
				name: `${RUN_PREFIX} ${name}`,
				case: caseId,
				roleType: objectId(roleType),
				participant: 'admin',
			})
			partyIds.push(objectId(role))
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			'caseDocument',
			'role',
			'informatieobject',
			'case',
		])
		await api.dispose()
	})

	// @e2e case-management::a-document-goes-to-one-half-and-not-the-other
	test('the ticked documents and party move to the new case, and the rest stays', async ({
		page,
	}) => {
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await clickHeaderAction(page, 'cn-action-case-split')

		const dialog = page.getByTestId('case-split-dialog')
		await expect(dialog).toBeVisible(PAGE_LOAD)
		await expect(dialog.getByTestId('case-split-documents')).toBeVisible(
			PAGE_LOAD,
		)
		// Nothing is ticked for the handler.
		await expect(dialog.getByTestId('case-split-confirm')).toBeDisabled()

		await dialog
			.getByRole('textbox', { name: 'What the new case is called' })
			.fill(NEW_TITLE)
		const [moving, staying] = [documentIds.slice(0, 2), documentIds.slice(2)]
		for (const id of moving) {
			await tick(dialog.getByTestId(`case-split-document-${id}`))
		}
		await tick(dialog.getByTestId(`case-split-party-${partyIds[0]}`))

		const answered = page.waitForResponse(
			(res) =>
				res.url().includes(`/api/case/${caseId}/split`)
				&& res.request().method() === 'POST',
		)
		await dialog.getByTestId('case-split-confirm').click()
		const response = await answered
		expect(response.ok(), `split -> ${response.status()}`).toBeTruthy()
		await expect(dialog).toBeHidden(PAGE_LOAD)

		const original = await showObject(api, 'case', caseId)
		const newId = String(original.splitInto ?? '')
		expect(newId, 'the original names the case the material went to').not.toBe(
			'',
		)
		trackCreatedObject('case', newId)

		// The new case holds the two ticked documents and the one ticked party.
		expect(await documentsOn(newId)).toEqual([...moving].sort())
		expect(await partiesOn(newId)).toEqual([partyIds[0]])
		// The original holds the other two documents and the other party:
		// moved, not copied.
		expect(await documentsOn(caseId)).toEqual([...staying].sort())
		expect(await partiesOn(caseId)).toEqual([partyIds[1]])
		// And it keeps a reference to what left it and where it went. Not drawn
		// on the case page yet (no widget reads splitNote / splitMovedItems).
		expect(String(original.splitNote)).toMatch(/2 documents/)
		expect(original.splitMovedItems).toHaveLength(3)

		// On screen: the new case is a case of its own under the new title, and
		// the split dialog, which reads what a case holds from the server,
		// lists on each half only the documents that half now holds.
		await page.goto(`${APP_URL}cases/${newId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(
			page.getByRole('heading', { name: NEW_TITLE }).first(),
		).toBeVisible(PAGE_LOAD)
		await expectDocumentsListed(page, [names[0], names[1]], [names[2], names[3]])

		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(
			page.getByRole('heading', { name: ORIGINAL_TITLE }).first(),
		).toBeVisible(PAGE_LOAD)
		await expectDocumentsListed(page, [names[2], names[3]], [names[0], names[1]])
	})

	// @e2e case-management::both-cases-name-each-other
	test("after a split, each half's Related tab names the other, and the original says it was split", async ({
		page,
	}) => {
		// GIVEN a case split in two (through the dialog, one document moving).
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await clickHeaderAction(page, 'cn-action-case-split')
		const dialog = page.getByTestId('case-split-dialog')
		await expect(dialog.getByTestId('case-split-documents')).toBeVisible(
			PAGE_LOAD,
		)
		await dialog
			.getByRole('textbox', { name: 'What the new case is called' })
			.fill(SECOND_TITLE)
		const remaining = await documentsOn(caseId)
		await tick(dialog.getByTestId(`case-split-document-${remaining[0]}`))
		const answered = page.waitForResponse(
			(res) =>
				res.url().includes(`/api/case/${caseId}/split`)
				&& res.request().method() === 'POST',
		)
		await dialog.getByTestId('case-split-confirm').click()
		expect((await answered).ok()).toBeTruthy()
		await expect(dialog).toBeHidden(PAGE_LOAD)
		const newId = String((await showObject(api, 'case', caseId)).splitInto ?? '')
		expect(newId).not.toBe('')
		trackCreatedObject('case', newId)

		// WHEN the original is opened, THEN its Related tab says part of it
		// moved by a split, and names the new case.
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await openCaseTab(page, /^Related/)
		await expect(page.getByText('Part of this case moved.')).toBeVisible(
			PAGE_LOAD,
		)
		await expect(page.getByText(/Split off to .*1 documents/)).toBeVisible()
		await expect(
			page.getByText('This case was split off another case.'),
		).toHaveCount(0)
		await expectRelated(page, SECOND_TITLE)

		// WHEN the new case is opened, THEN its Related tab says it was split
		// off, and names the original.
		await page.goto(`${APP_URL}cases/${newId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await openCaseTab(page, /^Related/)
		await expect(
			page.getByText('This case was split off another case.'),
		).toBeVisible(PAGE_LOAD)
		await expect(page.getByText('Part of this case moved.')).toHaveCount(0)
		await expectRelated(page, ORIGINAL_TITLE)

		// The banner leads back to the original.
		await page
			.getByRole('button', { name: 'Open the original case' })
			.or(page.getByRole('link', { name: 'Open the original case' }))
			.first()
			.click()
		await expect(page).toHaveURL(new RegExp(`/cases/${caseId}`), PAGE_LOAD)
	})
})
