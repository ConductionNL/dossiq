/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "The case type page lists its messages": the Phases and tasks
 * tab lists the case type's active message templates as a table of moment,
 * channel and message, under a header band, with the opt-out note in an
 * info box.
 *
 * 🔴 The rows are read on the live page from templates seeded on the case
 * type, not from a stub: a card that listed inactive templates, another
 * type's templates, or showed the stored codes (case-received,
 * mailbox-then-email) instead of their labels, fails the row check.
 *
 * The admin reads the page in Dutch for this file only (provisioning API,
 * put back after). Seeded names carry RUN_PREFIX and are removed afterwards.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	deleteObject,
	getRequestToken,
	RUN_PREFIX,
	seedStateMachine,
	trackedObjects,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const ADMIN = process.env.ADMIN_USER ?? 'admin'
const RECEIVED = `${RUN_PREFIX} Ontvangstbevestiging`
const DECISION = `${RUN_PREFIX} Besluit genomen`
const RETIRED = `${RUN_PREFIX} Oude ontvangstbevestiging`
const OTHER_TYPE = `${RUN_PREFIX} Bericht van een ander zaaktype`

let api: APIRequestContext
let token = ''
let languageBefore = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseTypeId = ''

/**
 * Set the admin's language through the provisioning API.
 *
 * @param language The language code, '' for the instance default.
 */
async function setLanguage(language: string): Promise<void> {
	const res = await api.put(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
		headers: { ...OCS, requesttoken: token },
		form: { key: 'language', value: language },
	})
	expect(res.ok(), `set language ${language} -> ${res.status()}`).toBeTruthy()
}

/**
 * Seed one message template on a case type.
 *
 * @param caseType The case type id.
 * @param fields   Name, moment, channel and whether it is active.
 */
async function seedTemplate(
	caseType: string,
	fields: { name: string; moment: string; channel: string; isActive: boolean },
): Promise<void> {
	await createObject(api, token, 'emailTemplate', {
		caseType,
		subject: fields.name,
		body: 'Beste {{applicant.name}}, ...',
		version: 1,
		...fields,
	})
}

/**
 * The Berichten aan de aanvrager card on the Phases and tasks tab.
 *
 * @param page The page.
 * @return The card.
 */
function messagesCard(page: Page): Locator {
	return page
		.locator('.cn-widget-wrapper')
		.filter({
			has: page.getByRole('heading', { name: /^Berichten aan de aanvrager$/ }),
		})
		.filter({ visible: true })
}

/**
 * Open the Phases and tasks tab, which sits under the tab strip's Meer menu
 * on a narrow page and in the strip on a wide one.
 *
 * @param page The page.
 */
async function openPhasesTab(page: Page): Promise<void> {
	const more = page.getByRole('tab', { name: /^Meer$/ })
	await expect(more).toBeVisible({ timeout: 60_000 })
	const direct = page.getByRole('tab', { name: /^Fasen en taken/ })
	if (await direct.isVisible()) {
		await direct.click()
		return
	}
	await more.click()
	await page.getByRole('menuitem', { name: /^Fasen en taken/ }).click()
}

test.describe('The case type page lists its messages', () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: ADMIN,
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		const me = await api.get(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
			headers: OCS,
		})
		languageBefore = (await me.json())?.ocs?.data?.language ?? ''
		await setLanguage('nl')
		structureBefore = await pinMenuStructure(api, token, 'simple')

		caseTypeId = (await seedStateMachine(api, token)).caseTypeId
		const otherTypeId = (await seedStateMachine(api, token)).caseTypeId
		await seedTemplate(caseTypeId, {
			name: RECEIVED,
			moment: 'case-received',
			channel: 'mailbox-then-email',
			isActive: true,
		})
		await seedTemplate(caseTypeId, {
			name: DECISION,
			moment: 'decision-made',
			channel: 'post',
			isActive: true,
		})
		// An earlier version of a template is kept inactive; it is not a message
		// the case type sends.
		await seedTemplate(caseTypeId, {
			name: RETIRED,
			moment: 'case-received',
			channel: 'email',
			isActive: false,
		})
		await seedTemplate(otherTypeId, {
			name: OTHER_TYPE,
			moment: 'case-closed',
			channel: 'email',
			isActive: true,
		})
	})

	test.afterAll(async () => {
		await setLanguage(languageBefore)
		await saveMenuStructure(api, token, structureBefore)
		for (const id of trackedObjects('emailTemplate')) {
			await deleteObject(api, token, 'emailTemplate', id)
		}
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::messages-to-the-applicant-on-phases-and-tasks
	test('Berichten aan de aanvrager reads moment, channel and message of the active templates only', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await openPhasesTab(page)

		const card = messagesCard(page)
		await expect(card).toBeVisible({ timeout: 60_000 })
		const rows = card.locator('tbody tr')
		await expect(rows).toHaveCount(2, { timeout: 60_000 })

		const received = rows.filter({ hasText: RECEIVED })
		await expect(received.locator('td')).toHaveText([
			'Zaak ontvangen',
			'Berichtenbox, anders e-mail',
			RECEIVED,
		])
		const decision = rows.filter({ hasText: DECISION })
		await expect(decision.locator('td')).toHaveText([
			'Besluit genomen',
			'Post',
			DECISION,
		])

		await expect(card).not.toContainText(RETIRED)
		await expect(card).not.toContainText(OTHER_TYPE)
	})

	// @e2e case-types::messages-card-header-band-and-info-box
	test('Moment, Kanaal, Bericht read as a header band over 40px rows, and the note sits in a blue box', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		// The board's width: at 1280 the card is too narrow for one-line rows
		// (the Moment header even breaks inside the word).
		await page.setViewportSize({ width: 1440, height: 900 })
		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await openPhasesTab(page)

		const card = messagesCard(page)
		await expect(card.locator('tbody tr')).toHaveCount(2, { timeout: 60_000 })
		const head = card.locator('thead')
		await expect(head.locator('th')).toHaveText([
			/^Moment/,
			/^Kanaal/,
			/^Bericht/,
		])

		// A band: the header row has a fill of its own, unlike the body rows.
		const fills = await card.evaluate((el) => {
			const bg = (n: Element | null) =>
				n ? getComputedStyle(n).backgroundColor : ''
			const th = el.querySelector('thead th')
			const tr = el.querySelector('thead tr')
			const td = el.querySelector('tbody td')
			const transparent = (c: string) =>
				c === '' || c === 'transparent' || c === 'rgba(0, 0, 0, 0)'
			return {
				head:
					[bg(th), bg(tr), bg(el.querySelector('thead'))].find(
						(c) => !transparent(c),
					) ?? '',
				body: bg(td),
			}
		})
		expect(fills.head, 'the header band has a fill').not.toBe('')
		expect(fills.head, 'the band differs from the body rows').not.toBe(
			fills.body,
		)

		for (const row of await card.locator('tbody tr').all()) {
			const box = await row.boundingBox()
			// 40px with the row rule collapsed into it: 39 to 40.5 measured.
			expect(box?.height ?? 0, 'body row height').toBeGreaterThanOrEqual(39)
			expect(box?.height ?? 0, 'body row height').toBeLessThanOrEqual(41)
		}

		// The opt-out note is the card's info notice (blue), not a plain footnote.
		const note = card.getByTestId('cn-record-list-footnote')
		await expect(note).toBeVisible()
		await expect(note).toContainText(
			'Heeft iemand zich afgemeld voor berichten, dan krijgt die alleen nog wat de wet verplicht.',
		)
		await expect(note).toHaveClass(/cn-record-list__notice--info/)
	})
})
