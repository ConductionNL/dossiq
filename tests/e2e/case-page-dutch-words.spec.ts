/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case page reads in a Dutch handler's own words, on the simple case
 * layout (src/menu-layout.simple.json, board DqCase), switched for the run and
 * restored after:
 *
 * - the Requester card names a company initiator "Bedrijf";
 * - Termijn en betaling reads the term in words with the extension the case
 *   type allows ("Wettelijke termijn: 4 weken, te verdagen met 2"), the
 *   payment state as words ("Geen leges voor dit zaaktype") and the check date
 *   as "Laatst gecontroleerd";
 * - the request card draws the case type's `requestFields` (a Woo request's
 *   scope with its period and document kinds as pills) and, on a case type
 *   without them, the case description.
 *
 * The admin account reads Dutch for the run (its `language` setting through
 * the provisioning API) and gets its previous language back afterwards. Two
 * throwaway case types carry the facts: one Woo-like with a P28D term, a P14D
 * extension and request fields, one without request fields.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const USER_API = '/ocs/v2.php/cloud/users'
const SCOPE = `${RUN_PREFIX} Alle adviezen en mails over het nieuwe zwembad`
const DESCRIPTION = `${RUN_PREFIX} Graag een kopie van het verslag van de hoorzitting`

let api: APIRequestContext
let token = ''
let menuBefore: 'full' | 'simple' = 'simple'
let languageBefore = ''
const ids = { woo: '', plain: '' }

/**
 * Set the signed-in account's language.
 *
 * @param value A Nextcloud language code ('nl', 'en').
 */
async function setLanguage(value: string): Promise<void> {
	const res = await api.put(`${USER_API}/admin?format=json`, {
		headers: { 'OCS-APIRequest': 'true', requesttoken: token },
		form: { key: 'language', value },
	})
	expect(
		res.ok(),
		`PUT ${USER_API}/admin language=${value} -> ${res.status()} ${await res.text()}`,
	).toBeTruthy()
}

/**
 * Open a case and return the page's main column.
 *
 * @param page The page.
 * @param id   The case.
 */
async function openCase(page: Page, id: string): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const main = page.locator('#app-content-vue, #app-content, main').first()
	await expect(main).toBeVisible(PAGE_LOAD)
	return main
}

/**
 * A facts card by its title.
 *
 * @param page  The page.
 * @param title The card's title as drawn.
 */
function card(page: Page, title: string): Locator {
	return page
		.locator('.cn-facts-widget, .cn-widget-wrapper, [class*="cn-data-widget"]')
		.filter({ has: page.getByText(title, { exact: true }) })
		.last()
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	const me = await api.get(`${USER_API}/admin?format=json`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(me.ok(), `GET ${USER_API}/admin`).toBeTruthy()
	languageBefore = String((await me.json())?.ocs?.data?.language ?? '')
	await setLanguage('nl')
	menuBefore = await pinMenuStructure(api, token, 'simple')

	const woo = await createObject(api, token, 'caseType', {
		title: `${RUN_PREFIX} Woo-verzoek`,
		identifier: `${RUN_PREFIX.toLowerCase()}-woo`,
		description: 'Throwaway Woo-like case type for the Dutch case page words.',
		isDraft: false,
		processingDeadline: 'P28D',
		extensionAllowed: true,
		extensionPeriod: 'P14D',
		requestFields: [
			{ as: 'text', path: 'intakeAnswers.onderwerp' },
			{
				as: 'pill',
				template:
					'Periode {intakeAnswers.van:year} tot en met {intakeAnswers.tot:year}',
			},
			{ as: 'pill', path: 'intakeAnswers.soorten' },
		],
	})
	const plain = await createObject(api, token, 'caseType', {
		title: `${RUN_PREFIX} Zonder aanvraagvelden`,
		identifier: `${RUN_PREFIX.toLowerCase()}-plain`,
		description: 'Throwaway case type without request fields.',
		isDraft: false,
	})

	ids.woo = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Woo zwembad`,
			caseType: objectId(woo),
			description: DESCRIPTION,
			initiatorType: 'company',
			initiatorDisplayName: `${RUN_PREFIX} Bouwbedrijf De Vries`,
			paymentState: 'notRequired',
			paymentStateCheckedAt: '2026-11-02T10:00:00+00:00',
			intakeAnswers: {
				onderwerp: SCOPE,
				van: '2025-01-01',
				tot: '2026-12-31',
				soorten: 'Correspondentie, Rapporten',
			},
		}),
	)
	ids.plain = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Gewone zaak`,
			caseType: objectId(plain),
			description: DESCRIPTION,
		}),
	)

	// The premise of the term row: the case carries its type's term and
	// extension from the save, not from the page.
	const stored = await showObject(api, 'case', ids.woo)
	expect(
		String(stored.statutoryTerm ?? ''),
		'statutoryTerm copied from the case type',
	).toBe('P28D')
	expect(
		String(stored.statutoryExtension ?? ''),
		'statutoryExtension copied from the case type',
	).toBe('P14D')
})

test.afterAll(async () => {
	await saveMenuStructure(api, token, menuBefore)
	await setLanguage(languageBefore !== '' ? languageBefore : 'en')
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe("the case page in a Dutch handler's words", () => {
	test.setTimeout(180_000)

	// @e2e case-management::a-company-initiator
	test('a company initiator reads "Bedrijf" on the Requester card', async ({
		page,
	}) => {
		await openCase(page, ids.woo)
		const requester = card(page, 'Aanvrager')
		await expect(requester).toContainText(`${RUN_PREFIX} Bouwbedrijf De Vries`, {
			timeout: 60_000,
		})
		await expect(requester).toContainText('Bedrijf')
		await expect(requester).not.toContainText('company')
	})

	// @e2e case-management::a-woo-case
	// @e2e case-management::a-case-type-without-fees
	test('Termijn en betaling reads the term with its extension and the payment state in words', async ({
		page,
	}) => {
		await openCase(page, ids.woo)
		const terms = card(page, 'Termijn en betaling')
		await expect(terms).toBeVisible({ timeout: 60_000 })
		await expect(terms).toContainText('Wettelijke termijn', { timeout: 30_000 })
		await expect(terms).toContainText('4 weken, te verdagen met 2')
		await expect(terms).toContainText('Betaalstatus')
		await expect(terms).toContainText('Geen leges voor dit zaaktype')
		await expect(terms).not.toContainText('notRequired')
		await expect(terms).toContainText('Laatst gecontroleerd')
	})

	// @e2e case-management::a-woo-request
	test("the request card draws the case type's request fields with the period and kinds as pills", async ({
		page,
	}) => {
		await openCase(page, ids.woo)
		const request = card(page, 'Het verzoek')
		await expect(request).toContainText(SCOPE, { timeout: 60_000 })
		await expect(
			request.getByText('Periode 2025 tot en met 2026', { exact: true }),
		).toBeVisible()
		await expect(
			request.getByText('Correspondentie, Rapporten', { exact: true }),
		).toBeVisible()
		// The request fields replace the description.
		await expect(request).not.toContainText(DESCRIPTION)
	})

	// @e2e case-management::a-case-type-without-request-fields
	test('without request fields the request card shows the case description', async ({
		page,
	}) => {
		await openCase(page, ids.plain)
		const request = card(page, 'Het verzoek')
		await expect(request).toContainText(DESCRIPTION, { timeout: 60_000 })
	})
})
