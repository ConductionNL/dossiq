/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The contact and organisation pages as the DqContact and DqOrganisation
 * boards draw them: what the overview cards, the header line and the side
 * cards say, read off pages this spec seeded.
 *
 * Seeded per run (every name carries the run prefix):
 * - Sanne, born 14 March 1988, with two cases (one with a handler, one
 *   without) and two contact moments (the newest by e-mail about the first
 *   case after a DigiD login, an older phone call that names no case);
 * - Pieter, a resident without any contact moment;
 * - three organisations: one open case, two open cases, none.
 *
 * Dates are written in the current year, so the side cards drop the year as
 * the board does; a date outside the current year is not asserted here.
 *
 * Locale: nothing forces the language of the E2E instance, so every text the
 * board writes in Dutch is matched in both languages.
 *
 * @spec openspec/specs/party-pages/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

const YEAR = new Date().getUTCFullYear()

/** The resident with cases and contact moments. */
const SANNE = {
	givenNames: 'Sanne',
	surname: `de Vries ${RUN_PREFIX}`,
	bsn: '999991206',
}
/** The resident without contact moments. */
const PIETER = {
	givenNames: 'Pieter',
	surname: `Bakker ${RUN_PREFIX}`,
	bsn: '999991218',
}

const ONE_CASE_ORG = `Buurtvereniging Oost ${RUN_PREFIX}`
const TWO_CASE_ORG = `Sportclub Noord ${RUN_PREFIX}`
const NO_CASE_ORG = `Tennisclub West ${RUN_PREFIX}`

/** The handler's display name: the instance's admin, who runs the suite. */
const HANDLER = 'admin'

let api: APIRequestContext
let token = ''

const ids = {
	sanne: '',
	pieter: '',
	oneCaseOrg: '',
	twoCaseOrg: '',
	noCaseOrg: '',
}
/** Case identifiers, as the rows print them. */
const cases = {
	handled: { title: `${RUN_PREFIX} Woo-verzoek bomenkap`, identifier: '' },
	unhandled: { title: `${RUN_PREFIX} Melding losse stoeptegel`, identifier: '' },
	org: { title: `${RUN_PREFIX} Aanvraag collectevergunning`, identifier: '' },
}

/**
 * Seed one brpPerson row. The BSNs are fictitious, 11-proef valid and used by
 * no seed file and no other spec.
 *
 * @param person Given names, surname and BSN.
 * @param birthDate An ISO date of birth, or none.
 * @return The new row's id.
 */
async function seedPerson(
	person: { givenNames: string; surname: string; bsn: string },
	birthDate?: string,
): Promise<string> {
	const created = await createObject(api, token, 'brpPerson', {
		citizenServiceNumber: person.bsn,
		name: { givenNames: person.givenNames, surname: person.surname },
		displayName: `${person.givenNames} ${person.surname}`,
		...(birthDate ? { birth: { date: birthDate } } : {}),
		residence: {
			street: 'Kerkplein',
			houseNumber: 3,
			postcode: '2999AB',
			city: 'Zuiddrecht',
		},
		description: `Seeded by party-detail-as-the-board.spec.ts (${RUN_PREFIX}).`,
	})
	return objectId(created)
}

/**
 * Seed one kvkCompany row at the board's address.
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
			houseNumber: 12,
			postcode: '2999AJ',
			place: 'Zuiddrecht',
		},
		description: `Seeded by party-detail-as-the-board.spec.ts (${RUN_PREFIX}).`,
	})
	return objectId(created)
}

/**
 * Seed one contact moment about a party.
 *
 * @param contact The party's id.
 * @param fields  The moment's own fields.
 */
async function seedMoment(
	contact: string,
	fields: Record<string, unknown>,
): Promise<void> {
	await createObject(api, token, 'contactmoment', {
		contact,
		kccEmployeeId: HANDLER,
		nature: 'informatieverzoek',
		identificationMethod: 'non_geidentificeerd',
		...fields,
	})
}

/**
 * Open a contact or organisation page and wait until its cards have loaded.
 *
 * @param page The Playwright page.
 * @param path `contacts` or `organisations`.
 * @param id   The party's id.
 */
async function openParty(page: Page, path: string, id: string): Promise<void> {
	await page.goto(`/apps/${REGISTER}/${path}/${id}`)
	await dismissSupportDialog(page)
	await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await expect(page.getByTestId('cn-detail-page-side-side-history')).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * A card on the Overview tab, by the stack item the manifest names.
 *
 * @param page   The party page.
 * @param widget The widget id in the manifest.
 */
function overviewCard(page: Page, widget: string): Locator {
	return page.getByTestId(`cn-tabs-widget-stack-${widget}`)
}

/**
 * The meta line of the record-list row that carries this title or text.
 *
 * @param card The card.
 * @param text The row's title or text.
 */
function rowMeta(card: Locator, text: string): Locator {
	return card
		.getByTestId('cn-record-list-item')
		.filter({ hasText: text })
		.locator('.cn-record-list__meta')
}

/**
 * Today written as the side cards write a date of the current year.
 *
 * @return Day and full month, in both languages.
 */
function todayWrittenOut(): RegExp {
	const now = new Date()
	const en = now.toLocaleDateString('en-US', { month: 'long', day: 'numeric' })
	const nl = now.toLocaleDateString('nl-NL', { month: 'long', day: 'numeric' })
	return new RegExp(`^\\s*(Last changed on ${en}|Laatst gewijzigd op ${nl})\\s*$`)
}

test.describe('party pages as the board draws them', () => {
	test.setTimeout(120_000)
	// The boards are drawn at 1440 wide.
	test.use({ viewport: { width: 1440, height: 1000 } })

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		test.setTimeout(240_000)
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		const published = (await listObjects(api, 'caseType')).filter(
			(t) => t.isDraft === false,
		)
		expect(
			published.length,
			'the instance must ship a published case type',
		).toBeGreaterThan(0)
		const caseType = objectId(published[0])

		ids.sanne = await seedPerson(SANNE, '1988-03-14')
		ids.pieter = await seedPerson(PIETER)
		ids.oneCaseOrg = await seedCompany(ONE_CASE_ORG, '90004911')
		ids.twoCaseOrg = await seedCompany(TWO_CASE_ORG, '90004912')
		ids.noCaseOrg = await seedCompany(NO_CASE_ORG, '90004913')

		const person = { initiatorType: 'person', caseType }
		const handled = await seedCase(api, token, {
			...person,
			title: cases.handled.title,
			requester: ids.sanne,
			assignee: HANDLER,
		})
		cases.handled.identifier = String(handled.identifier)
		const unhandled = await seedCase(api, token, {
			...person,
			title: cases.unhandled.title,
			requester: ids.sanne,
		})
		cases.unhandled.identifier = String(unhandled.identifier)

		const company = { initiatorType: 'company', caseType }
		const org = await seedCase(api, token, {
			...company,
			title: cases.org.title,
			requester: ids.oneCaseOrg,
			assignee: HANDLER,
		})
		cases.org.identifier = String(org.identifier)
		for (const n of [1, 2]) {
			await seedCase(api, token, {
				...company,
				title: `${RUN_PREFIX} Evenement ${n}`,
				requester: ids.twoCaseOrg,
			})
		}

		// The newest moment: by e-mail, about the handled case, after a DigiD login.
		await seedMoment(ids.sanne, {
			notificationChannel: 'email',
			direction: 'inbound',
			startTime: `${YEAR}-10-04T10:52:00Z`,
			case: objectId(handled),
			identificationMethod: 'digid',
			summary: `${RUN_PREFIX} Vraag over de bomenkap`,
		})
		// An older phone call that names no case.
		await seedMoment(ids.sanne, {
			notificationChannel: 'phone',
			direction: 'outbound',
			startTime: `${YEAR}-10-02T09:15:00Z`,
			summary: `${RUN_PREFIX} Teruggebeld over de stoeptegel`,
		})
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			'contactmoment',
			'case',
			'brpPerson',
			'kvkCompany',
		])
		await api.dispose()
	})

	// @e2e party-pages::dqcontact-zaken-card
	test("a contact's case row ends with its handler, and drops the part without one", async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.sanne)
		const card = overviewCard(page, 'contact-open-cases')
		await expect(rowMeta(card, cases.handled.title)).toHaveText(
			new RegExp(
				`^${cases.handled.identifier} · [^·]+ · (handler|behandelaar) ${HANDLER}$`,
			),
		)
		await expect(rowMeta(card, cases.unhandled.title)).toHaveText(
			new RegExp(`^${cases.unhandled.identifier} · [^·]+[^\\s·]$`),
		)
	})

	// @e2e party-pages::dqorganisation-open-case-side-card
	test("the organisation's open case side card names the handler", async ({
		page,
	}) => {
		await openParty(page, 'organisations', ids.oneCaseOrg)
		const side = page.getByTestId('cn-detail-page-side-side-open-case')
		await expect(rowMeta(side, cases.org.title)).toHaveText(
			new RegExp(
				`^${cases.org.identifier} · (handler|behandelaar) ${HANDLER}$`,
			),
		)
	})

	// @e2e party-pages::dqcontact-latest-contact-moments
	test('a contact moment row reads moment, channel, direction and case, with the count in the title row', async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.sanne)
		const card = overviewCard(page, 'contact-latest-moments')
		await expect(card.getByRole('heading', { level: 2 })).toHaveText(
			/^(Latest contact moments|Laatste contactmomenten)$/,
		)
		await expect(card.getByTestId('cn-detail-widget-header-note')).toHaveText(
			/^\s*(2 in total|2 in totaal)\s*$/,
		)
		await expect(rowMeta(card, 'Vraag over de bomenkap')).toHaveText(
			new RegExp(
				`^(Oct 4, 10:52 AM|4 okt\\.?,? 10:52) · (email|e-mail) · (inbound|inkomend) · (case|zaak) ${cases.handled.identifier}$`,
			),
		)
	})

	// @e2e party-pages::a-moment-without-a-case
	test('a contact moment that names no case ends its meta line at the direction', async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.sanne)
		const card = overviewCard(page, 'contact-latest-moments')
		await expect(rowMeta(card, 'Teruggebeld over de stoeptegel')).toHaveText(
			/^(Oct 2, 09:15 AM|2 okt\.?,? 09:15) · (phone|telefoon) · (outbound|uitgaand)$/,
		)
	})

	// @e2e party-pages::sanne
	test('reachable via is one paragraph of the last contact and the registration note', async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.sanne)
		const reach = page.getByTestId('cn-detail-page-side-side-reach')
		const lines = reach.locator('.cn-facts-widget__line, .cn-facts-widget__text')
		await expect(lines).toHaveCount(1)
		await expect(lines).toHaveText(
			new RegExp(
				'^(Last contact on October 4, via email\\. Phone and email are not in the base registration\\.'
					+ '|Laatst contact op 4 oktober, via e-mail\\. Telefoon en e-mail staan niet in de basisregistratie\\.)$',
			),
		)
	})

	// @e2e party-pages::dqcontact-identity-from-the-newest-moment
	test('identity opens with the login of the newest contact moment above the BSN, protection and source rows', async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.sanne)
		const identity = page.getByTestId('cn-detail-page-side-side-identity')
		const lead = identity.getByTestId('cn-fact-lead-0')
		await expect(lead.locator('.cn-facts-widget__lead-title')).toHaveText(
			/^(Logged in with DigiD|Ingelogd met DigiD)$/,
		)
		await expect(lead.locator('.cn-facts-widget__lead-subtitle')).toHaveText(
			/^(at the contact moment of October 4|bij het contactmoment van 4 oktober)$/,
		)
		const labels = identity.locator(
			'.cn-facts-widget__row .cn-facts-widget__label',
		)
		await expect(labels).toHaveText([
			/^BSN$/,
			/^(Data protection|Geheimhouding)$/,
			/^(Source|Bron)$/,
		])
		await expect(identity.getByText(/Basisregistratie personen/)).toBeVisible()
		await expect(
			page
				.getByTestId('cn-detail-page-side-side-reach')
				.locator('.cn-facts-widget__line'),
		).toHaveText(
			/^(Last contact on October 4, via email\.|Laatst contact op 4 oktober, via e-mail\.)/,
		)
	})

	// @e2e party-pages::a-person-without-contact-moments
	test('a person without contact moments has no identification lead and only the registration note', async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.pieter)
		const identity = page.getByTestId('cn-detail-page-side-side-identity')
		await expect(
			identity.locator('.cn-facts-widget__row .cn-facts-widget__label'),
		).toHaveText([
			/^BSN$/,
			/^(Data protection|Geheimhouding)$/,
			/^(Source|Bron)$/,
		])
		await expect(identity.locator('.cn-facts-widget__lead')).toHaveCount(0)
		const reach = page.getByTestId('cn-detail-page-side-side-reach')
		await expect(
			reach.locator('.cn-facts-widget__line, .cn-facts-widget__text'),
		).toHaveText([
			/^(Phone and email are not in the base registration\.|Telefoon en e-mail staan niet in de basisregistratie\.)$/,
		])
	})

	// @e2e party-pages::dqcontact-bsn-and-tonen-on-one-line
	test('the BSN label, the masked number and Show sit on one line', async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.sanne)
		const row = page
			.getByTestId('cn-detail-page-side-side-identity')
			.getByTestId('cn-fact-citizenServiceNumber')
		const label = row.locator('.cn-facts-widget__label')
		const value = row.locator('.cn-facts-widget__value > span').first()
		const reveal = row.getByTestId('cn-fact-reveal-citizenServiceNumber')
		await expect(value).toHaveText('*****1206')
		await expect(reveal).toHaveText(/^\s*(Show|Tonen)\s*$/)
		const boxes = await Promise.all(
			[label, value, reveal].map(async (l) => (await l.boundingBox())!),
		)
		const centres = boxes.map((b) => b.y + b.height / 2)
		for (const c of centres) {
			expect(
				Math.abs(c - centres[0]),
				'label, number and Show share one line',
			).toBeLessThan(4)
		}
		expect(boxes[0].x).toBeLessThan(boxes[1].x)
		expect(boxes[1].x).toBeLessThan(boxes[2].x)
	})

	// @e2e party-pages::dqcontact-date-of-birth-written-out
	test('the contact card writes the date of birth with the month in full', async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.sanne)
		await expect(
			page
				.getByTestId('cn-fact-birth-date')
				.locator('.cn-facts-widget__value'),
		).toHaveText(/^\s*(March 14, 1988|14 maart 1988)\s*$/)
	})

	// @e2e party-pages::dqcontact-historie-last-changed
	test('the side history card writes the last change as day and full month', async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.sanne)
		await expect(
			page
				.getByTestId('cn-detail-page-side-side-history')
				.getByTestId('cn-fact-text-0'),
		).toHaveText(todayWrittenOut())
	})

	// @e2e party-pages::dqcontact-historie-bekijken
	test('View history in the side history card opens the sidebar on its History tab', async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.sanne)
		const sidebar = page.locator('.app-sidebar')
		await expect(sidebar).toBeHidden()
		await page
			.getByTestId('cn-detail-page-side-side-history')
			.getByRole('button', { name: /^(View history|Historie bekijken)$/ })
			.click()
		await expect(sidebar).toBeVisible({ timeout: 15_000 })
		// The contact sidebar has History as its only tab, so NcAppSidebar draws
		// no tab bar: the open tab is the active section.
		const history = sidebar.getByTestId('cn-object-sidebar-tab-audit')
		await expect(history).toBeVisible()
		await expect(history).toHaveClass(/app-sidebar__tab--active/)
		await expect(history).toHaveAttribute('aria-label', /^(History|Historie)$/)
	})

	// @e2e party-pages::dqorganisation-header-open-case-count
	test('the organisation header line counts its open cases, and says nothing without one', async ({
		page,
	}) => {
		const meta = page.getByTestId('cn-detail-page-header-meta')
		await openParty(page, 'organisations', ids.oneCaseOrg)
		await expect(meta).toHaveText(/^\s*(1 open case|1 lopende zaak)\s*$/)
		await expect(page.getByTestId('cn-breadcrumbs-crumb-1')).toHaveText(
			ONE_CASE_ORG,
		)

		await openParty(page, 'organisations', ids.twoCaseOrg)
		await expect(meta).toHaveText(/^\s*(2 open cases|2 lopende zaken)\s*$/)

		await openParty(page, 'organisations', ids.noCaseOrg)
		await expect(page.getByTestId('cn-breadcrumbs-crumb-1')).toHaveText(
			NO_CASE_ORG,
		)
		await expect(meta).toHaveCount(0)
	})

	// @e2e party-pages::dqorganisation-kvk-en-adres
	test('the KvK and address card draws the address as two 22px lines and the map link after a pin', async ({
		page,
	}) => {
		await openParty(page, 'organisations', ids.oneCaseOrg)
		const card = page.getByTestId('cn-detail-page-side-side-kvk')
		const address = card
			.locator('.cn-facts-widget__text')
			.filter({ hasText: 'Oosthavenweg 12' })
		await expect(address).toHaveCount(1)
		expect(await address.innerText()).toBe('Oosthavenweg 12\n2999 AJ Zuiddrecht')
		// 22px apart on the board; the browser rounds the token to 22.5px.
		const lineHeight = parseFloat(
			await address.evaluate((el) => getComputedStyle(el).lineHeight),
		)
		expect(
			Math.abs(lineHeight - 22),
			`line height ${lineHeight}px`,
		).toBeLessThanOrEqual(0.5)
		const box = (await address.boundingBox())!
		expect(
			Math.abs(box.height - 2 * lineHeight),
			'exactly two lines',
		).toBeLessThan(1)
		const link = card.getByTestId('cn-facts-link')
		await expect(link).toHaveText(/^\s*(Cases on the map|Zaken op de kaart)\s*$/)
		await expect(link.locator('> .material-design-icon').first()).toHaveClass(
			/map-marker/,
		)
	})

	// @e2e party-pages::dqcontact-cards-rule-above-their-first-row
	test('the Cases and latest contact moments cards draw a hairline above their first row', async ({
		page,
	}) => {
		await openParty(page, 'contacts', ids.sanne)
		for (const widget of ['contact-open-cases', 'contact-latest-moments']) {
			const first = overviewCard(page, widget)
				.getByTestId('cn-record-list-item')
				.first()
			await expect(first).toBeVisible()
			const rule = await first.evaluate((el) => {
				const s = getComputedStyle(el)
				return { width: s.borderTopWidth, style: s.borderTopStyle }
			})
			expect(rule, `${widget}: a hairline above the first row`).toEqual({
				width: '1px',
				style: 'solid',
			})
		}
	})

	// @e2e party-pages::dqorganisation-lopende-zaken
	test("the organisation's open case side card starts its case 10px under the title, with no rule", async ({
		page,
	}) => {
		await openParty(page, 'organisations', ids.oneCaseOrg)
		const side = page.getByTestId('cn-detail-page-side-side-open-case')
		await expect(side.locator('.cn-widget-wrapper__title')).toHaveText(
			/^(Ongoing cases|Lopende zaken)$/,
		)
		const item = side
			.getByTestId('cn-record-list-item')
			.filter({ hasText: cases.org.title })
		await expect(item).toHaveCount(1)
		await expect(side.locator('.cn-record-list')).toHaveClass(
			/cn-record-list--stacked/,
		)
		const title = (await side
			.locator('.cn-widget-wrapper__title')
			.boundingBox())!
		const row = (await item.boundingBox())!
		expect(
			Math.abs(row.y - (title.y + title.height) - 10),
			'the case starts 10px under the title',
		).toBeLessThan(1)
		expect(
			await item.evaluate((el) => getComputedStyle(el).borderTopWidth),
			'no hairline above the row',
		).toBe('0px')
	})
})
