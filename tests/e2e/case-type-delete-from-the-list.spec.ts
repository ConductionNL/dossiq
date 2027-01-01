/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Deleting a case type from the Case types list (case-types CT-01c, CT-01d, CT-16d,
 * REQ-CT-DEL-1). The row's Actions menu offers Delete; a confirmation is asked
 * first; an unused draft goes with its status types, and a published type or
 * one that cases use stays, with the server's reason on screen.
 *
 * 🔴 EVERY REFUSAL ALSO READS THE REGISTER: a page that showed the sentence
 * while the delete went through would otherwise pass.
 *
 * Wording: CT-01d's own line counts the cases; dossiq's guard says "Cases use
 * this case type, so it cannot be deleted." (CaseTypeDeleteGuard caps the
 * count at one, on purpose: deciding needs no more). The test pins the
 * shipped sentence.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const CASE_TYPES_URL = '/apps/dossiq/settings/case-types'
const OBJECTS = '/index.php/apps/openregister/api/objects/dossiq'

let api: APIRequestContext
let token = ''
let seq = 0

/**
 * A case type with two statuses, the first one the initial status.
 *
 * @param label   What the title ends in.
 * @param isDraft Whether it is stored as a draft.
 * @return Its id, title and status ids.
 */
async function seedType(
	label: string,
	isDraft: boolean,
): Promise<{ id: string; title: string; statuses: string[] }> {
	seq += 1
	const title = `${RUN_PREFIX} ${label}`
	const row = await createObject(api, token, 'caseType', {
		title,
		identifier: `${RUN_PREFIX.toLowerCase()}-del-${seq}`,
		processingDeadline: 'P56D',
		isDraft,
	})
	const id = trackCreatedObject('caseType', objectId(row))
	const statuses: string[] = []
	for (const [index, name] of ['Ontvangen', 'Afgehandeld'].entries()) {
		const made = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} ${name}`,
			caseType: id,
			order: index + 1,
			isFinal: index === 1,
		})
		statuses.push(trackCreatedObject('statusType', objectId(made)))
	}
	await updateObject(api, token, 'caseType', id, { initialStatus: statuses[0] })

	return { id, title, statuses }
}

/**
 * Whether an object is still stored.
 *
 * @param schema The schema.
 * @param id     The object id.
 * @return True while it is.
 */
async function exists(schema: string, id: string): Promise<boolean> {
	const res = await api.get(`${OBJECTS}/${schema}/${id}`, {
		headers: { requesttoken: token },
	})

	return res.ok()
}

/**
 * Find a case type's row in the list and choose Delete in its Actions menu.
 *
 * @param page  The Playwright page.
 * @param title The case type's title.
 * @return The row.
 */
async function deleteFromList(page: Page, title: string) {
	await page.goto(CASE_TYPES_URL, { timeout: 60_000 })
	await dismissSupportDialog(page)
	// Draft and published types sit under different chips; the search box
	// reaches both under All.
	const all = page.getByRole('button', { name: /^(All|Alle)\s*\d*/ }).first()
	if (await all.isVisible().catch(() => false)) {
		await all.click()
	}
	await page
		.getByPlaceholder(
			/^(Search in this list|Zoeken in deze lijst|Search a case type|Zoek een zaaktype)/,
		)
		.first()
		.fill(title)
	const row = page.getByTestId('cn-object-row').filter({ hasText: title })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await row.getByRole('button', { name: /^(Actions for|Acties voor)/ }).click()
	await page
		.getByRole('menuitem', { name: /^\s*(Delete|Verwijderen)\s*$/ })
		.click()

	return row
}

/**
 * The confirmation the delete asks for, confirmed.
 *
 * @param page The Playwright page.
 */
async function confirmDelete(page: Page): Promise<void> {
	const confirm = page
		.getByRole('dialog')
		.filter({ hasText: /(delete|verwijder)/i })
		.last()
	await expect(confirm, 'a confirmation is asked before deleting').toBeVisible({
		timeout: 15_000,
	})
	await confirm
		.getByRole('button', {
			name: /^\s*(Delete|Verwijderen|Yes, delete|Ja, verwijderen)\s*$/,
		})
		.last()
		.click()
}

test.describe('Deleting a case type from the Case types list', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-01c-delete-a-case-type-with-no-active-cases
	// @e2e case-types::delete-an-unused-draft
	test('an unused draft is deleted after a confirmation, and its two status types go with it', async ({
		page,
	}) => {
		const type = await seedType('Testtype', true)
		const row = await deleteFromList(page, type.title)
		await confirmDelete(page)

		await expect(row).toHaveCount(0, { timeout: 30_000 })
		await expect
			.poll(async () => exists('caseType', type.id), { timeout: 30_000 })
			.toBe(false)
		for (const status of type.statuses) {
			expect(
				await exists('statusType', status),
				`status type ${status} is removed with its case type`,
			).toBe(false)
		}
		expect(
			await listObjects(api, 'statusType', { caseType: type.id }),
		).toHaveLength(0)
	})

	// @e2e case-types::delete-a-published-case-type
	test('a published case type is not deleted: the page says why, and the type and its statuses stay', async ({
		page,
	}) => {
		const type = await seedType('Gepubliceerd', false)
		const row = await deleteFromList(page, type.title)
		await confirmDelete(page)

		await expect(
			page
				.getByText(
					/A published case type cannot be deleted\. Withdraw it, or make a new version\.|Een gepubliceerd zaaktype kan niet worden verwijderd/,
				)
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(row).toHaveCount(1)
		expect(await exists('caseType', type.id)).toBe(true)
		for (const status of type.statuses) {
			expect(await exists('statusType', status)).toBe(true)
		}
	})

	// @e2e case-types::ct-01d-delete-a-case-type-with-active-cases-blocked
	test('a draft that a case uses is not deleted: the page says cases use it, and the type stays', async ({
		page,
	}) => {
		// Published to take a case, then back to draft: the in-use refusal is
		// the one left to give.
		const type = await seedType('In gebruik', false)
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Zaak in gebruik`,
			caseType: type.id,
		})
		await updateObject(api, token, 'caseType', type.id, { isDraft: true })

		const row = await deleteFromList(page, type.title)
		await confirmDelete(page)

		await expect(
			page
				.getByText(
					/Cases use this case type, so it cannot be deleted\.|Zaken gebruiken dit zaaktype/,
				)
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(row).toHaveCount(1)
		expect(await exists('caseType', type.id)).toBe(true)
	})

	// @e2e case-types::ct-16d-delete-case-type-with-closed-cases
	test('a draft whose only case is closed is not deleted: closed cases count as use, and the type and its statuses stay', async ({
		page,
	}) => {
		// A machine with a lifecycle, so the case can be closed the way an
		// administrator closes it.
		const sm = await seedStateMachine(api, token)
		const type = {
			id: sm.caseTypeId,
			title: sm.caseTypeTitle,
			statuses: [sm.statusReceived, sm.statusInProgress, sm.statusDone],
		}
		const result = await createObject(api, token, 'resultType', {
			name: `${RUN_PREFIX} Toegekend`,
			caseType: type.id,
			archivalAction: 'vernietigen',
			archivalPeriod: 'P10Y',
		})
		const resultTypeId = trackCreatedObject('resultType', objectId(result))
		const closed = await seedCase(api, token, {
			title: `${RUN_PREFIX} Zaak afgesloten`,
			caseType: type.id,
			status: sm.statusDone,
			resultTypeId,
		})
		expect(
			(await showObject(api, 'case', objectId(closed))).isFinalStatus,
			'the only case is closed',
		).toBe(true)
		await updateObject(api, token, 'caseType', type.id, { isDraft: true })

		const row = await deleteFromList(page, type.title)
		await confirmDelete(page)

		await expect(
			page
				.getByText(
					/Cases use this case type, so it cannot be deleted\.|Zaken gebruiken dit zaaktype/,
				)
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(row).toHaveCount(1)
		expect(await exists('caseType', type.id)).toBe(true)
		for (const status of type.statuses) {
			expect(await exists('statusType', status)).toBe(true)
		}
	})
})
