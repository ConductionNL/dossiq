/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type's Document types card on its Statuses tab (case-types CT-10e).
 *
 * The card is the default (simple) profile's `case-type-document-types`
 * object list (src/menu-layout.simple.json); the suite's baseline is the full
 * profile (ci-seed.sh sets `menu_structure=full`), so the spec pins `simple`
 * and puts the instance back afterwards.
 *
 * - CT-10e: a document type deleted from its row is gone from the card and
 *   the store, the case type's other document types stay, and a document
 *   already filed under the deleted type is not deleted with it: only the
 *   requirement goes.
 *
 * Hermetic: every object carries the run prefix and is removed afterwards.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	purgeObject,
	RUN_PREFIX,
	seedStateMachine,
	showObject,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let menuBefore: 'full' | 'simple' = 'simple'
const documents: string[] = []

/**
 * Open a case type's Statuses tab and its Document types card.
 *
 * @param page       The page.
 * @param caseTypeId The case type.
 * @return The card.
 */
async function openDocumentTypes(page: Page, caseTypeId: string): Promise<Locator> {
	await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByRole('tab').first()).toBeVisible({ timeout: 30_000 })
	// At a narrow width Statuses sits in the tab row's More menu.
	const tab = page.getByRole('tab', { name: /^(Statuses|Statussen)/ })
	if ((await tab.count()) > 0) {
		await tab.first().click()
	} else {
		await page
			.getByRole('tab', { name: /^\s*(More|Meer)\s*$/ })
			.first()
			.click()
		await page
			.getByRole('menuitem', { name: /^(Statuses|Statussen)/ })
			.first()
			.click()
	}
	const card = page
		.locator('.cn-widget-wrapper')
		.filter({
			has: page.locator('.cn-widget-wrapper__title', {
				hasText: /^(Document types|Documenttypen)$/,
			}),
		})
		.first()
	await expect(card).toBeVisible({ timeout: 30_000 })

	return card
}

/**
 * One row of the card, by the run-prefixed name.
 *
 * @param card The card.
 * @param name The name without the run prefix.
 * @return The row.
 */
function row(card: Locator, name: string): Locator {
	return card
		.getByTestId('cn-object-row')
		.filter({ hasText: `${RUN_PREFIX} ${name}` })
}

/**
 * The names of the case type's stored document types, without the run prefix.
 *
 * @param caseTypeId The case type.
 * @return The names, sorted.
 */
async function storedNames(caseTypeId: string): Promise<string[]> {
	return (
		await listObjects(api, 'documentType', { caseType: caseTypeId, _limit: 50 })
	)
		.map((d: any) => String(d.name).replace(`${RUN_PREFIX} `, ''))
		.sort()
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(180_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	menuBefore = await pinMenuStructure(api, token, 'simple')
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	for (const id of documents) {
		await purgeObject(api, token, 'document', id).catch(() => undefined)
	}
	await saveMenuStructure(api, token, menuBefore)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('Document types on the case type page', () => {
	test.setTimeout(240_000)

	// @e2e case-types::ct-10e-delete-a-document-type
	test('a document type deleted from its row is gone, and the document filed under it stays', async ({
		page,
	}) => {
		const { caseTypeId } = await seedStateMachine(api, token)
		const ids = new Map<string, string>()
		for (const [name, category] of [
			['Bouwtekening', 'Tekening'],
			['Constructieberekening', 'Tekening'],
			['Situatietekening', 'Tekening'],
		]) {
			const made = await createObject(api, token, 'documentType', {
				name: `${RUN_PREFIX} ${name}`,
				caseType: caseTypeId,
				category,
				isRequired: true,
			})
			ids.set(name, trackCreatedObject('documentType', objectId(made)))
		}
		// A drawing already filed under Situatietekening.
		const filed = await createObject(api, token, 'document', {
			title: `${RUN_PREFIX} Situatietekening Dorpsstraat 12`,
			fileName: 'situatietekening-dorpsstraat-12.pdf',
			documentType: ids.get('Situatietekening'),
		})
		const filedId = objectId(filed)
		documents.push(filedId)

		const card = await openDocumentTypes(page, caseTypeId)
		for (const name of [
			'Bouwtekening',
			'Constructieberekening',
			'Situatietekening',
		]) {
			await expect(row(card, name)).toHaveCount(1, { timeout: 30_000 })
		}

		await row(card, 'Situatietekening')
			.getByRole('button', { name: /^(Actions|Acties)$/ })
			.click()
		await page.getByRole('menuitem', { name: /^(Delete|Verwijderen)$/ }).click()
		const confirm = page.getByRole('dialog').getByRole('button', {
			name: /^(Delete|Verwijderen|Confirm|Bevestigen|Yes|Ja)$/,
		})
		if (
			await confirm
				.first()
				.isVisible({ timeout: 3_000 })
				.catch(() => false)
		) {
			await confirm.first().click()
		}

		// Gone from the card and the store; the other two stay.
		await expect(row(card, 'Situatietekening')).toHaveCount(0, {
			timeout: 30_000,
		})
		await expect(row(card, 'Bouwtekening')).toHaveCount(1)
		await expect(row(card, 'Constructieberekening')).toHaveCount(1)
		await expect
			.poll(() => storedNames(caseTypeId), { timeout: 30_000 })
			.toEqual(['Bouwtekening', 'Constructieberekening'])

		// The document filed under it is still there, file name and all.
		const kept = await showObject(api, 'document', filedId)
		expect(kept.title).toBe(`${RUN_PREFIX} Situatietekening Dorpsstraat 12`)
		expect(kept.fileName).toBe('situatietekening-dorpsstraat-12.pdf')

		// And after a reload the card still lists only the two.
		const again = await openDocumentTypes(page, caseTypeId)
		await expect(row(again, 'Constructieberekening')).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(row(again, 'Situatietekening')).toHaveCount(0)
	})
})
