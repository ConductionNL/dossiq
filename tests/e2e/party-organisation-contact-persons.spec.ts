/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An organisation's contact persons, as board DqOrganisation draws them: the
 * side card "Main contact" names the primary party with their role and their
 * OWN mailbox, and its link
 * counts the contact persons and opens their tab, which lists each by role.
 *
 * Seeded per run (every name carries the run prefix): Buurtvereniging Oost
 * with its own mailbox, Marja Verbeek as chair (the main contact, with her
 * own mailbox) and Kees de Wit as secretary. The run prefix sits between the
 * given name and the surname, so the initials chip still reads MV.
 *
 * Locale: nothing forces the language of the E2E instance, so every label is
 * matched in both languages.
 *
 * @spec openspec/specs/party-pages/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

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

function PARTIES(id: string): string {
	return `/index.php/apps/openregister/api/objects/${REGISTER}/kvkCompany/${id}/parties`
}

const ORG = `Buurtvereniging Oost ${RUN_PREFIX}`
const ORG_MAIL = 'info@buurtvereniging-oost.example'
const MARJA = {
	givenNames: `Marja ${RUN_PREFIX}`,
	surname: 'Verbeek',
	bsn: '999991231',
	mail: 'marja.verbeek@zuiddrecht.example',
}
const KEES = {
	givenNames: `Kees ${RUN_PREFIX}`,
	surname: 'de Wit',
	bsn: '999991243',
	mail: 'kees.dewit@zuiddrecht.example',
}

let api: APIRequestContext
let token = ''
const ids = { org: '', marja: '', kees: '' }

/**
 * Seed one brpPerson with a correspondence mailbox. The BSNs are fictitious,
 * 11-proef valid and used by no seed file and no other spec.
 *
 * @param person Given names, surname, BSN and mailbox.
 * @return The new row's id.
 */
async function seedPerson(person: {
	givenNames: string
	surname: string
	bsn: string
	mail: string
}): Promise<string> {
	const created = await createObject(api, token, 'brpPerson', {
		citizenServiceNumber: person.bsn,
		name: { givenNames: person.givenNames, surname: person.surname },
		displayName: `${person.givenNames} ${person.surname}`,
		contactAddresses: [
			{ kind: 'correspondence', type: 'email', value: person.mail },
		],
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
		address: {
			streetName: 'Oosthavenweg',
			houseNumber: 14,
			postcode: '2999AJ',
			place: 'Zuiddrecht',
		},
		contactDetails: { email: ORG_MAIL },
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
async function link(
	org: string,
	person: string,
	role: string,
	primary: boolean,
): Promise<void> {
	const res = await api.post(PARTIES(org), {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { partyUuid: person, role, primary },
	})
	expect(
		res.ok(),
		`link ${role} -> ${res.status()} ${await res.text()}`,
	).toBeTruthy()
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
	await expect(
		page.getByTestId('cn-detail-page-side-side-main-contact'),
	).toBeVisible({ timeout: 30_000 })
}

test.describe("an organisation's contact persons", () => {
	test.setTimeout(120_000)
	// The board is drawn at 1440 wide.
	test.use({ viewport: { width: 1440, height: 1000 } })

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		test.setTimeout(180_000)
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		ids.org = await seedCompany(ORG, '90004921')
		ids.marja = await seedPerson(MARJA)
		ids.kees = await seedPerson(KEES)
		await link(ids.org, ids.marja, 'chair', true)
		await link(ids.org, ids.kees, 'secretary', false)
	})

	test.afterAll(async () => {
		for (const person of [ids.marja, ids.kees]) {
			const listed = await api.get(PARTIES(ids.org))
			const links = listed.ok() ? ((await listed.json()).results ?? []) : []
			for (const row of links.filter((l: any) =>
				[l.partyUuid, l.party?.uuid, l.uuid].includes(person),
			)) {
				await api.delete(`${PARTIES(ids.org)}/${row.partyUuid ?? person}`, {
					headers: { requesttoken: token },
				})
			}
		}
		await cleanupRunObjects(api, token, ['brpPerson', 'kvkCompany'])
		await api.dispose()
	})

	// @e2e party-pages::dqorganisation-main-contact
	// party-pages::dqorganisation-six-tabs is not covered: at 1440 the strip
	// shows Overview, Cases and Contact moments and folds the other three
	// under More (NOTE cov-unit-7, 11 Dec).
	test('the Main contact card names the chair with her own mailbox, and the tab lists both by role', async ({
		page,
	}) => {
		await openOrganisation(page, ids.org)
		const side = page.getByTestId('cn-detail-page-side-side-main-contact')
		await expect(side).toContainText('MV')
		await expect(side).toContainText(`${MARJA.givenNames} ${MARJA.surname}`)
		await expect(side).toContainText(/(Chair|Voorzitter)/)
		// Her own mailbox, never the organisation's.
		await expect(side).toContainText(MARJA.mail)
		await expect(side).not.toContainText(ORG_MAIL)
		await expect(side).not.toContainText(KEES.givenNames)

		// The link opens the Contact persons tab, counting the two of them, in
		// place of Overview.
		const tab = (name: RegExp) =>
			page.locator('.cn-detail-page').getByRole('tab', { name })
		await expect(tab(/^(Overview|Overzicht)\b/)).toHaveAttribute(
			'aria-selected',
			'true',
		)
		await side
			.getByText(/^\s*(All 2 contact persons|Alle 2 contactpersonen)\s*$/)
			.click()
		const persons = tab(/^(Contact persons|Contactpersonen)\b/)
		await expect(persons).toHaveAttribute('aria-selected', 'true', {
			timeout: 15_000,
		})
		await expect(persons).toContainText('2')
		await expect(tab(/^(Overview|Overzicht)\b/)).toHaveAttribute(
			'aria-selected',
			'false',
		)
		const panel = page
			.locator('.cn-detail-page')
			.getByRole('tabpanel')
			.filter({ visible: true })
			.first()
		await expect(
			panel.getByRole('heading', { name: /^(Organisation|Organisatie)$/ }),
		).toHaveCount(0)
		// Each person with their role and own mailbox, the main contact first.
		const rows = panel.getByTestId('cn-object-parties-party')
		await expect(rows).toHaveCount(2)
		await expect(rows.nth(0)).toContainText(
			`${MARJA.givenNames} ${MARJA.surname}`,
		)
		await expect(rows.nth(0)).toContainText(/(Chair|Voorzitter)/)
		await expect(rows.nth(0)).toContainText(MARJA.mail)
		await expect(
			rows.nth(0).getByTestId('cn-object-parties-primary'),
		).toHaveText(/^(Main contact|Hoofdcontact)$/)
		await expect(rows.nth(1)).toContainText(`${KEES.givenNames} ${KEES.surname}`)
		await expect(rows.nth(1)).toContainText(/(Secretary|Secretaris)/)
		await expect(rows.nth(1)).toContainText(KEES.mail)
		await expect(
			rows.nth(1).getByTestId('cn-object-parties-primary'),
		).toHaveCount(0)
	})
})
