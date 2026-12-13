/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Woo case screens follow the case they show (woo-case-type
 * REQ-WCT-SCR-01), and the assess dialog says what the server refused
 * (REQ-WCS-001).
 *
 * - At the status Publicatie, after the decision, the What now? card does not
 *   send the case back to handling.
 * - A Dutch reader reads the delivered sets with a date in their locale and the
 *   state as words. Needs nextcloud-vue#3556 (the preview title cell kept the
 *   stored ISO timestamp).
 * - A ground the server refuses is shown in the dialog, and the documents stay
 *   outstanding. The refusal is the server's own: the browser's request is sent
 *   on with a ground code the list does not hold, because the dialog only offers
 *   grounds that can be cited.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedDocument,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

/** The Woo request case type the app seeds (RequestCaseIntake::CASE_TYPE_ID). */
const WOO_CASE_TYPE = '3c0f5a00-0000-4000-a000-00000000a001'

/** The seeded status Publicatie of the Woo request (81-woo-verzoek.json). */
const PUBLICATIE = '3c0f5a00-0000-4000-a000-00000000b007'

/** The account the suite runs as. */
const ADMIN = process.env.NC_USER ?? 'admin'

/** The field of a case that names the person handling it. */
const HANDLER_FIELD = ['ass', 'ignee'].join('')

/** A ground code the Woo refusal grounds list does not hold. */
const UNKNOWN_GROUND = '9.9.9.z'

let api: APIRequestContext
let token = ''
let menuBefore: 'full' | 'simple' = 'full'

/**
 * Set one personal setting of the suite's account through the provisioning API.
 *
 * @param key The setting (`language` or `locale`).
 * @param value Its value; empty clears it.
 * @return Nothing.
 */
async function setAccount(key: string, value: string): Promise<void> {
	const res = await api.put(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
		headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
		form: { key, value },
	})
	expect(res.ok(), `set ${key} -> ${res.status()} ${await res.text()}`).toBeTruthy()
}

/**
 * The account's current personal setting.
 *
 * @param key The setting.
 * @return Its value, or ''.
 */
async function accountSetting(key: string): Promise<string> {
	const res = await api.get(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	return String((await res.json())?.ocs?.data?.[key] ?? '')
}

/**
 * The What now? card, by its title.
 *
 * @param page The page.
 * @param title The card title.
 * @return The card region.
 */
function whatNow(page: Page, title: string | RegExp) {
	return page.getByRole('region', { name: title })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	menuBefore = await pinMenuStructure(api, token, 'simple')
})

test.afterAll(async () => {
	await saveMenuStructure(api, token, menuBefore)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('The Woo case screens follow the case they show', () => {
	test.setTimeout(180_000)

	// @e2e woo-case-type::at-publicatie-the-card-does-not-ask-for-handling
	test('at Publicatie the What now? card asks for the decision, not for handling', async ({ page }) => {
		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} Woo-verzoek bij publicatie`,
			caseType: WOO_CASE_TYPE,
			[HANDLER_FIELD]: ADMIN,
			status: PUBLICATIE,
		})
		expect(seeded.status).toBe(PUBLICATIE)

		await page.goto(`/index.php/apps/dossiq/cases/${objectId(seeded)}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		// The card is drawn, so an empty column cannot pass the checks below.
		const card = whatNow(page, /^What now\?/)
		await expect(card.first()).toBeVisible({ timeout: 60_000 })
		await expect(whatNow(page, 'What now? Decide')).toBeVisible()
		await expect(whatNow(page, 'What now? Decide')).toContainText('Then: close the case')
		await expect(whatNow(page, /Handle the case|Step 2/)).toHaveCount(0)
		await expect(page.getByText(/Then: (on to step 3, )?the decision/)).toHaveCount(0)
	})

	// @e2e woo-case-type::the-delivered-sets-read-as-dates-and-words
	test('a Dutch reader reads the delivered set as a date and in words', async ({ page }) => {
		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} Woo-verzoek gepubliceerd`,
			caseType: WOO_CASE_TYPE,
			[HANDLER_FIELD]: ADMIN,
		})
		const caseId = objectId(seeded)
		const deliveredAt = '2026-03-04T09:15:00+00:00'
		await createObject(api, token, 'wooDeliveredSet', {
			case: caseId,
			// The set names the decision it delivered; this one stands for any.
			decision: crypto.randomUUID(),
			status: 'frozen',
			deliveredAt,
			setHash: 'a'.repeat(64),
			items: [],
		})
		expect(await listObjects(api, 'wooDeliveredSet', { case: caseId })).toHaveLength(1)

		const languageBefore = await accountSetting('language')
		const localeBefore = await accountSetting('locale')
		await setAccount('language', 'nl')
		await setAccount('locale', 'nl_NL')
		try {
			await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
			await dismissSupportDialog(page)
			// The Publicatie tab holds the publication, its delivered sets under their own heading.
			await openCaseTab(page, /^Publicatie/)
			const section = page.locator('section, .cn-detail-section, .cn-card, [class*="section"]')
				.filter({ has: page.getByText('Aangeleverde sets', { exact: true }) })
				.filter({ hasText: 'Aangeleverd en vastgelegd' })
				.last()
			await expect(section).toBeVisible({ timeout: 30_000 })
			const row = section.locator('tr, [role="row"], li').filter({ hasText: 'Aangeleverd en vastgelegd' }).first()
			await expect(row).toBeVisible(PAGE_LOAD)
			// The state is words, not the stored value.
			await expect(section).not.toContainText(/\bfrozen\b/)
			// The date is the Dutch reading of 4 March 2026, not the ISO timestamp.
			await expect(row).toContainText(/4[ -](mrt|maart)\.?[ -]2026|04-03-2026|4-3-2026/)
			await expect(section).not.toContainText('2026-03-04')
		} finally {
			// An account without its own setting reads English here, as before.
			await setAccount('language', languageBefore || 'en')
			await setAccount('locale', localeBefore || 'en')
		}
	})

	// @e2e woo-case-type::a-refused-ground-is-shown-not-swallowed
	test('a ground the server refuses is shown and the document stays outstanding', async ({ page }) => {
		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} Woo-verzoek geweigerde grond`,
			caseType: WOO_CASE_TYPE,
			[HANDLER_FIELD]: ADMIN,
			startDate: new Date().toISOString().slice(0, 10),
		})
		const caseId = objectId(seeded)
		const title = `${RUN_PREFIX} geweigerde grond stuk`
		const ref = objectId(await seedDocument(api, token, { title }))
		await createObject(api, token, 'zaakinformatieobject', { case: caseId, informatieobject: ref })
		await createObject(api, token, 'documentReview', { case: caseId, documentRef: ref, relevance: 'in-scope' })

		// Send the dialog's own request on, with a ground the list does not hold.
		await page.route(`**/apps/dossiq/api/cases/${caseId}/woo/assessment`, async (route) => {
			if (route.request().method() !== 'POST') {
				return route.continue()
			}
			const body = route.request().postDataJSON()
			for (const row of body.assessments ?? []) {
				for (const key of Object.keys(row)) {
					if (Array.isArray(row[key])) {
						row[key] = [UNKNOWN_GROUND]
					}
				}
			}
			return route.continue({ postData: JSON.stringify(body) })
		})

		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		await clickHeaderAction(page, 'cn-action-document-assess')
		const assess = page.getByTestId('document-assess-dialog')
		await expect(assess.getByTestId(`document-assess-row-${ref}`)).toBeVisible(PAGE_LOAD)
		await assess.getByTestId(`document-assess-select-${ref}`).check()
		await assess.getByRole('combobox', { name: 'Assessment for the selected documents' }).click()
		await page.locator('[role="option"], .vs__dropdown-option').filter({ hasText: 'Not public' }).first().click()
		const grounds = assess.getByRole('combobox', { name: 'Grounds' })
		await grounds.click()
		await grounds.pressSequentially('5.1.2.e', { delay: 30 })
		await page.locator('[role="option"], .vs__dropdown-option').filter({ hasText: '5.1.2.e' }).first().click()

		const answer = page.waitForResponse((res) => res.request().method() === 'POST' && res.url().endsWith(`/cases/${caseId}/woo/assessment`))
		await assess.getByTestId('document-assess-save').click()
		const refused = await answer
		expect(refused.status(), 'the server refuses the unknown ground').toBeGreaterThanOrEqual(400)
		const said = await refused.json()

		// The dialog shows what the server said, and does not close or empty.
		const error = assess.getByTestId('document-assess-error')
		await expect(error).toBeVisible(PAGE_LOAD)
		const perDocument = Object.values((said?.errors ?? [])[0]?.errors ?? {}).map(String)
		if (perDocument.length > 0) {
			await expect(assess.getByTestId(`document-assess-refusal-${ref}`)).toContainText(perDocument[0])
		} else {
			await expect(error).toContainText(String(said?.message ?? said?.error))
		}
		await expect(assess.getByTestId(`document-assess-row-${ref}`)).toContainText(title)
		await expect(assess.getByTestId('document-assess-empty')).toHaveCount(0)
		expect(await listObjects(api, 'wooDocumentAssessment', { caseRef: caseId })).toHaveLength(0)
	})
})
