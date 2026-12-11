/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An organisation's contact persons, as board DqOrganisation draws them: the
 * tab strip holds the board's six tabs, the side card "Main contact" names
 * the primary party with their role and their OWN mailbox, and its link
 * counts the contact persons and opens their tab, which lists each by role.
 *
 * Seeded per run (every name carries the run prefix): Buurtvereniging Oost
 * with its own mailbox, Marja Verbeek as chair (the main contact, with her
 * own mailbox) and Kees de Wit as secretary; and a second organisation
 * without anybody, so the six tabs are drawn at a count of 0 too.
 *
 * Locale: nothing forces the language of the E2E instance, so every label is
 * matched in both languages.
 *
 * @spec openspec/specs/party-pages/spec.md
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
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const PARTIES = (id: string): string => `/index.php/apps/openregister/api/objects/${REGISTER}/kvkCompany/${id}/parties`

const ORG = `Buurtvereniging Oost ${RUN_PREFIX}`
const EMPTY_ORG = `Speeltuinvereniging Zuid ${RUN_PREFIX}`
const ORG_MAIL = 'info@buurtvereniging-oost.example'
const MARJA = { givenNames: 'Marja', surname: `Verbeek ${RUN_PREFIX}`, bsn: '999991231', mail: 'marja.verbeek@zuiddrecht.example' }
const KEES = { givenNames: 'Kees', surname: `de Wit ${RUN_PREFIX}`, bsn: '999991243', mail: 'kees.dewit@zuiddrecht.example' }

/** The board's six tabs, in order, in either language; a count may follow the label. */
const SIX_TABS: RegExp[] = [
	/^(Overview|Overzicht)\b/,
	/^(Cases|Zaken)\b/,
	/^(Contact moments|Contactmomenten)\b/,
	/^(Contact persons|Contactpersonen)\b/,
	/^(Files|Bestanden)\b/,
	/^(Record history|Historie)\b/,
]

let api: APIRequestContext
let token = ''
const ids = { org: '', emptyOrg: '', marja: '', kees: '' }

/**
 * Seed one brpPerson with a correspondence mailbox. The BSNs are fictitious,
 * 11-proef valid and used by no seed file and no other spec.
 *
 * @param person Given names, surname, BSN and mailbox.
 * @return The new row's id.
 */
async function seedPerson(person: { givenNames: string, surname: string, bsn: string, mail: string }): Promise<string> {
	const created = await createObject(api, token, 'brpPerson', {
		citizenServiceNumber: person.bsn,
		name: { givenNames: person.givenNames, surname: person.surname },
		displayName: `${person.givenNames} ${person.surname}`,
		addresses: [{ kind: 'correspondence', type: 'email', value: person.mail }],
		description: `Seeded by party-organisation-contact-persons.spec.ts (${RUN_PREFIX}).`,
	})
	return objectId(created)
}

/**
 * Seed one kvkCompany.
 *
 * @param tradeName The organisation's name.
 * @param kvkNumber An eight-digit fictitious KvK number.
 * @return The new row's id.
 */
async function seedCompany(tradeName: string, kvkNumber: string): Promise<string> {
	const created = await createObject(api, token, 'kvkCompany', {
		kvkNumber,
		tradeName,
		legalForm: 'Vereniging',
		address: { streetName: 'Oosthavenweg', houseNumber: 14, postcode: '2999AJ', place: 'Zuiddrecht' },
		addresses: [{ kind: 'correspondence', type: 'email', value: ORG_MAIL }],
		description: `Seeded by party-organisation-contact-persons.spec.ts (${RUN_PREFIX}).`,
	})
	return objectId(created)
}

/**
 * Give a person a role on the organisation, through OpenRegister's party route.
 *
 * @param org     The organisation's id.
 * @param person  The person's id.
 * @param role    The role key the organisation schema declares.
 * @param primary Whether this person is the main contact.
 */
async function link(org: string, person: string, role: string, primary: boolean): Promise<void> {
	const res = await api.post(PARTIES(org), {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { partyUuid: person, role, primary },
	})
	expect(res.ok(), `link ${role} -> ${res.status()} ${await res.text()}`).toBeTruthy()
}

/**
 * Open an organisation page and wait until its side column has loaded.
 *
 * @param page The Playwright page.
 * @param id   The organisation's id.
 */
async function openOrganisation(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/${REGISTER}/organisations/${id}`)
	await dismissSupportDialog(page)
	await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await expect(page.getByTestId('cn-detail-page-side-side-main-contact')).toBeVisible({ timeout: 30_000 })
}

/**
 * The tab strip's visible tab labels, in order.
 *
 * @param page The organisation page.
 * @return The trimmed labels.
 */
async function stripLabels(page: Page): Promise<string[]> {
	const tabs: Locator = page.locator('.cn-detail-page').getByRole('tab')
	await expect(tabs.first()).toBeVisible({ timeout: 30_000 })
	return (await tabs.allInnerTexts()).map((label) => label.replace(/\s+/g, ' ').trim())
}

test.describe('an organisation\'s contact persons', () => {
	test.setTimeout(120_000)
	// The board is drawn at 1440 wide, where the six tabs fit beside Actions.
	test.use({ viewport: { width: 1440, height: 1000 } })

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		test.setTimeout(180_000)
		const context = await browser.newContext()
		api = await playwright.request.newContext({ baseURL, storageState: await context.storageState() })
		await context.close()
		token = await getRequestToken(api)

		ids.org = await seedCompany(ORG, '90004921')
		ids.emptyOrg = await seedCompany(EMPTY_ORG, '90004922')
		ids.marja = await seedPerson(MARJA)
		ids.kees = await seedPerson(KEES)
		await link(ids.org, ids.marja, 'chair', true)
		await link(ids.org, ids.kees, 'secretary', false)
	})

	test.afterAll(async () => {
		for (const person of [ids.marja, ids.kees]) {
			const listed = await api.get(PARTIES(ids.org))
			const links = listed.ok() ? ((await listed.json()).results ?? []) : []
			for (const row of links.filter((l: any) => [l.partyUuid, l.party?.uuid, l.uuid].includes(person))) {
				await api.delete(`${PARTIES(ids.org)}/${row.partyUuid ?? person}`, { headers: { requesttoken: token } })
			}
		}
		await cleanupRunObjects(api, token, ['brpPerson', 'kvkCompany'])
		await api.dispose()
	})

	// @e2e party-pages::dqorganisation-six-tabs
	test('the strip holds the board\'s six tabs, with or without contact persons, and the link opens Contact persons', async ({ page }) => {
		for (const id of [ids.emptyOrg, ids.org]) {
			await openOrganisation(page, id)
			const labels = await stripLabels(page)
			expect(labels.length, `six tabs: ${labels.join(' | ')}`).toBe(6)
			SIX_TABS.forEach((pattern, n) => expect(labels[n], `tab ${n + 1}`).toMatch(pattern))
		}

		// The organisation with two contact persons counts them on the tab.
		const personsTab = page.locator('.cn-detail-page').getByRole('tab', { name: SIX_TABS[3] })
		await expect(personsTab).toContainText('2')
		await expect(personsTab).toHaveAttribute('aria-selected', 'false')

		const side = page.getByTestId('cn-detail-page-side-side-main-contact')
		await side.getByText(/^\s*(All 2 contact persons|Alle 2 contactpersonen)\s*$/).click()
		await expect(personsTab).toHaveAttribute('aria-selected', 'true')
		const panel = page.locator('.cn-detail-page').getByRole('tabpanel').filter({ visible: true }).first()
		await expect(panel).toContainText(`${MARJA.givenNames} ${MARJA.surname}`)
		await expect(panel).toContainText(`${KEES.givenNames} ${KEES.surname}`)
	})

	// @e2e party-pages::dqorganisation-main-contact
	test('the Main contact card names the chair with her own mailbox, and the tab lists both by role', async ({ page }) => {
		await openOrganisation(page, ids.org)
		const side = page.getByTestId('cn-detail-page-side-side-main-contact')
		await expect(side).toContainText('MV')
		await expect(side).toContainText(`${MARJA.givenNames} ${MARJA.surname}`)
		await expect(side).toContainText(/(Chair|Voorzitter)/)
		// Her own mailbox, never the organisation's.
		await expect(side).toContainText(MARJA.mail)
		await expect(side).not.toContainText(ORG_MAIL)
		await expect(side).not.toContainText(KEES.surname)

		await side.getByText(/^\s*(All 2 contact persons|Alle 2 contactpersonen)\s*$/).click()
		const panel = page.locator('.cn-detail-page').getByRole('tabpanel').filter({ visible: true }).first()
		// Each person under their role, the main contact first.
		const marja = panel.getByText(`${MARJA.givenNames} ${MARJA.surname}`).first()
		const kees = panel.getByText(`${KEES.givenNames} ${KEES.surname}`).first()
		await expect(marja).toBeVisible()
		await expect(kees).toBeVisible()
		await expect(panel).toContainText(/(Chair|Voorzitter)/)
		await expect(panel).toContainText(/(Secretary|Secretaris)/)
		await expect(panel).toContainText(/(Main contact|Hoofdcontact)/)
		expect((await marja.boundingBox())!.y).toBeLessThan((await kees.boundingBox())!.y)
	})
})
