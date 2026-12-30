/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The contacts and organisations lists as the DqContacts and DqOrganisations
 * boards draw them: what a cell says, how it is drawn, and how many rows a
 * page holds.
 *
 * Every row asserted here is a row this spec SEEDED, found through the list's
 * own search box by the run prefix, so the shipped test register set and other
 * specs' rows cannot make a cell read right by accident. The one count that
 * spans the whole list (eight rows per page) is asserted on the prefix search
 * too, with nine seeded organisations behind it.
 *
 * Locale: nothing forces the language of the E2E instance, so a label the
 * board writes in Dutch ("Geen", "Geheimhouding") is matched in both
 * languages.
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

/** An organisation with one open case: its count is a pill. */
const WITH_CASE = `Buurtvereniging Oost ${RUN_PREFIX}`
/** An organisation without cases: its count is the muted zero label. */
const WITHOUT_CASE = `Sportclub Zuiddrecht ${RUN_PREFIX}`
/** A trade name longer than the name column, which must wrap, not clip. */
const LONG_NAME = `Aannemersbedrijf Van Wijk en Zonen Bouw- en Renovatiewerken B.V. ${RUN_PREFIX}`
/**
 * Fillers, so the prefix search alone holds more than one page. They sort
 * after the three rows above (the list sorts on the name), so those three are
 * on page one and the last filler alone is on page two.
 */
const FILLERS = [
	'Tandarts Noord',
	'Uitvaart West',
	'Vishandel Zuid',
	'Wasserette Centrum',
	'Zadelmakerij Plein',
	'Zonwering Markt',
].map((name) => `${name} ${RUN_PREFIX}`)

/** A resident whose data is protected (indicatieGeheim). */
const PROTECTED = { name: `Bram Smit ${RUN_PREFIX}`, bsn: '999982011' }
/** A resident without protection, at the address the board names. */
const PLAIN = { name: `Henk Bakker ${RUN_PREFIX}`, bsn: '999982023' }

/** The board's zero label, in either language. */
const ZERO_LABEL = /^\s*(None|Geen)\s*$/
/** The board's protection pill, in either language. */
const PROTECTED_LABEL = /^\s*(Data protection|Geheimhouding)\s*$/

let api: APIRequestContext
let token = ''

/**
 * Seed one kvkCompany row.
 *
 * @param tradeName  The name the list is searched by.
 * @param kvkNumber  An eight-digit fictitious KvK number.
 * @param legalForm  The legal form as the KvK writes it.
 * @return The new row's id.
 */
async function seedCompany(
	tradeName: string,
	kvkNumber: string,
	legalForm: string,
): Promise<string> {
	const created = await createObject(api, token, 'kvkCompany', {
		kvkNumber,
		tradeName,
		legalForm,
		address: {
			streetName: 'Oosthavenweg',
			houseNumber: 12,
			postcode: '2999AJ',
			place: 'Zuiddrecht',
		},
		description: `Seeded by party-lists-as-the-board.spec.ts (${RUN_PREFIX}).`,
	})
	return objectId(created)
}

/**
 * Seed one brpPerson row. The BSN is fictitious, 11-proef valid and absent
 * from every seed file and every other spec.
 *
 * @param person     Name and BSN.
 * @param protectedData Whether the person asked for data protection.
 * @return The new row's id.
 */
async function seedPerson(
	person: { name: string; bsn: string },
	protectedData: boolean,
): Promise<string> {
	const [givenNames, ...rest] = person.name.split(' ')
	const created = await createObject(api, token, 'brpPerson', {
		citizenServiceNumber: person.bsn,
		name: { givenNames, surname: rest.join(' ') },
		displayName: person.name,
		indicatieGeheim: protectedData,
		residence: {
			street: 'Kerkplein',
			houseNumber: 3,
			postcode: '2999AB',
			city: 'Zuiddrecht',
		},
		description: `Seeded by party-lists-as-the-board.spec.ts (${RUN_PREFIX}).`,
	})
	return objectId(created)
}

/**
 * Open a list page and narrow it to this run's rows through its search box.
 *
 * @param page The Playwright page.
 * @param path `contacts` or `organisations`.
 * @param expectRows How many rows the search must settle on; only the
 *                   page-size test pins it, so the others fail on their own
 *                   assertion and not on the page size.
 */
async function openList(
	page: Page,
	path: string,
	expectRows?: number,
): Promise<void> {
	await page.goto(`/apps/${REGISTER}/${path}`)
	await dismissSupportDialog(page)
	const rows = page.getByTestId('cn-object-row')
	await expect(rows.first()).toBeVisible({ timeout: 30_000 })
	// The list's own search box (the header's contacts menu has a hidden one).
	await page
		.locator('#app-content-vue, #app-content, main')
		.first()
		.getByPlaceholder(/^(Search by|Zoek op)/)
		.first()
		.fill(RUN_PREFIX)
	await expect(rows.filter({ hasNotText: RUN_PREFIX })).toHaveCount(0, {
		timeout: 20_000,
	})
	if (expectRows !== undefined) {
		await expect(rows).toHaveCount(expectRows, { timeout: 20_000 })
	} else {
		await expect(rows.filter({ hasText: RUN_PREFIX }).first()).toBeVisible({
			timeout: 20_000,
		})
	}
}

/**
 * The list row that names this text.
 *
 * @param page The list page.
 * @param name Text in the row's name cell.
 */
function row(page: Page, name: string): Locator {
	return page.getByTestId('cn-object-row').filter({ hasText: name })
}

/**
 * The cell of a row under the column headed by this label.
 *
 * @param page  The list page.
 * @param r     The row.
 * @param label The column header's label.
 */
async function cell(page: Page, r: Locator, label: RegExp): Promise<Locator> {
	const heads = page.locator('thead th')
	const count = await heads.count()
	for (let i = 0; i < count; i++) {
		if (label.test((await heads.nth(i).innerText()).trim())) {
			return r.locator('td').nth(i)
		}
	}
	throw new Error(`no column headed ${label}`)
}

test.describe('party lists as the board draws them', () => {
	test.setTimeout(120_000)
	// The boards are drawn at 1440 wide.
	test.use({ viewport: { width: 1440, height: 1000 } })

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		const caseTypes = await listObjects(api, 'caseType')
		const published = caseTypes.filter((t) => t.isDraft === false)
		expect(
			published.length,
			'the instance must ship a published case type',
		).toBeGreaterThan(0)

		const withCaseId = await seedCompany(WITH_CASE, '90004871', 'Vereniging')
		await seedCompany(WITHOUT_CASE, '90004872', 'Vennootschap onder firma')
		await seedCompany(LONG_NAME, '90004873', 'Besloten Vennootschap')
		for (const [i, name] of FILLERS.entries()) {
			await seedCompany(name, `9000488${i}`, 'Eenmanszaak')
		}

		await seedCase(api, token, {
			title: `${RUN_PREFIX} Aanvraag collectevergunning buurtfeest`,
			caseType: objectId(published[0]),
			requester: withCaseId,
			initiatorType: 'company',
			initiatorDisplayName: WITH_CASE,
			initiatorSourceId: '90004871',
		})

		await seedPerson(PROTECTED, true)
		await seedPerson(PLAIN, false)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['brpPerson', 'kvkCompany'])
		await api.dispose()
	})

	// @e2e party-pages::dqcontacts-bsn-head
	test('the contacts list neither sorts nor filters on the BSN', async ({
		page,
	}) => {
		await openList(page, 'contacts')
		const heads = page.locator('thead th')
		const bsn = heads.filter({ hasText: /^BSN$/ })
		await expect(bsn).toHaveCount(1)
		await expect(bsn.locator('button')).toHaveCount(0)
		await expect(bsn).not.toHaveAttribute('aria-sort', /.+/)
		// The name column next to it does sort and filter: the plain BSN head
		// is that column's choice, not a list without the controls.
		const name = heads.filter({ hasText: /^Name|Naam/ })
		await expect(name.getByTestId('cn-table-header-sort')).toHaveCount(1)
		await expect(name.getByTestId('cn-table-header-filter')).toHaveCount(1)
	})

	// @e2e party-pages::dqorganisations-eight-rows-per-page
	test('the organisations list shows eight rows per page', async ({ page }) => {
		await openList(page, 'organisations')
		// Nine seeded rows match the search: the ninth is on page two.
		await expect(page.getByText(/^8 (of|van) 9$/)).toBeVisible()
		// Page two is the search's ninth row, not the unfiltered list's page two.
		// A press that lands while the search box's debounce is still settling
		// is undone by the search's own reload to page one, so it is pressed
		// again until the page stays.
		const rows = page.getByTestId('cn-object-row')
		await expect(async () => {
			await page.getByRole('button', { name: /^(Next|Volgende)$/ }).click()
			await expect(rows).toHaveCount(1, { timeout: 5_000 })
		}).toPass({ timeout: 30_000 })
		await expect(rows).toContainText(FILLERS[FILLERS.length - 1])
	})

	// @e2e party-pages::dqorganisations-long-name-and-no-cases
	test('a long trade name wraps over lines and no open case reads as the zero label', async ({
		page,
	}) => {
		await openList(page, 'organisations')
		const longRow = row(page, LONG_NAME)
		const nameCell = await cell(page, longRow, /^(Name|Naam)$/)
		await expect(nameCell).toContainText(LONG_NAME)
		const text = nameCell.locator('.cn-cell-renderer')
		const lineHeight = await text.evaluate(
			(el) => parseFloat(getComputedStyle(el).lineHeight) || 20,
		)
		const box = await text.boundingBox()
		expect(
			box?.height ?? 0,
			'the long name takes more than one line',
		).toBeGreaterThan(lineHeight * 1.5)
		// In full: wrapped, not clipped behind an ellipsis.
		expect(
			await text.evaluate((el) => el.scrollWidth <= el.clientWidth + 1),
		).toBe(true)

		const noCase = await cell(
			page,
			row(page, WITHOUT_CASE),
			/^(Ongoing cases|Lopende zaken)$/,
		)
		await expect(noCase).toHaveText(ZERO_LABEL)
	})

	// @e2e party-pages::dqorganisations-count-pill-and-zero-text
	test('an open case count is a purple pill and none is muted text', async ({
		page,
	}) => {
		await openList(page, 'organisations')
		const counted = await cell(
			page,
			row(page, WITH_CASE),
			/^(Ongoing cases|Lopende zaken)$/,
		)
		await expect(counted).toHaveText('1', { timeout: 20_000 })
		await expect(counted.getByTestId('cn-cell-zero')).toHaveCount(0)
		const pill = counted
			.locator('*')
			.filter({ hasText: /^\s*1\s*$/ })
			.last()
		const pillStyle = await pill.evaluate((el) => {
			// The painted pill is the nearest ancestor with a background.
			let n: HTMLElement | null = el as HTMLElement
			while (n && getComputedStyle(n).backgroundColor === 'rgba(0, 0, 0, 0)')
				n = n.parentElement
			const s = getComputedStyle(n ?? el)
			return {
				bg: s.backgroundColor,
				radius: parseFloat(s.borderTopLeftRadius),
			}
		})
		const [r, g, b] = (pillStyle.bg.match(/\d+(\.\d+)?/g) ?? []).map(Number)
		// Purple: red and blue both above green.
		expect(r, `pill background ${pillStyle.bg}`).toBeGreaterThan(g)
		expect(b, `pill background ${pillStyle.bg}`).toBeGreaterThan(g)
		expect(pillStyle.radius, 'a pill is rounded').toBeGreaterThan(4)

		const zero = (
			await cell(
				page,
				row(page, WITHOUT_CASE),
				/^(Ongoing cases|Lopende zaken)$/,
			)
		).getByTestId('cn-cell-zero')
		await expect(zero).toHaveText(ZERO_LABEL)
		const zeroBg = await zero.evaluate(
			(el) => getComputedStyle(el).backgroundColor,
		)
		expect(zeroBg, 'the zero label is text, not a pill').toBe('rgba(0, 0, 0, 0)')
		const [zr, zg, zb] = (
			(await zero.evaluate((el) => getComputedStyle(el).color)).match(/\d+/g)
			?? []
		).map(Number)
		const [br, bg, bb] = (
			(
				await row(page, WITHOUT_CASE)
					.locator('.cn-cell-renderer')
					.first()
					.evaluate((el) => getComputedStyle(el).color)
			).match(/\d+/g) ?? []
		).map(Number)
		expect(
			zr + zg + zb,
			'the zero label is lighter than the body text',
		).toBeGreaterThan(br + bg + bb)
	})

	// @e2e party-pages::dqorganisations-teal-tile
	test('each organisation row draws its building icon on a teal tile', async ({
		page,
	}) => {
		await openList(page, 'organisations')
		const r = row(page, WITH_CASE)
		const tile = r.locator('td.cn-table-col--icon')
		await expect(tile.locator('.office-building-outline-icon')).toHaveCount(1)
		const painted = await tile.evaluate((td) => {
			const nodes = [
				td,
				...Array.from(td.querySelectorAll('*')),
			] as HTMLElement[]
			for (const n of nodes) {
				const bg = getComputedStyle(n).backgroundColor
				if (bg !== 'rgba(0, 0, 0, 0)') return bg
				const before = getComputedStyle(n, '::before').backgroundColor
				if (before && before !== 'rgba(0, 0, 0, 0)') return before
			}
			return ''
		})
		const [tr, tg, tb] = (painted.match(/\d+(\.\d+)?/g) ?? []).map(Number)
		// Teal: green and blue both well above red.
		expect(painted, 'the tile is painted').not.toBe('')
		expect(tg, `tile ${painted}`).toBeGreaterThan(tr)
		expect(tb, `tile ${painted}`).toBeGreaterThan(tr)

		const icon = await tile
			.locator('.office-building-outline-icon svg')
			.boundingBox()
		const name = await r
			.locator('td.cn-table-col--title .cn-cell-renderer')
			.boundingBox()
		expect(icon && name, 'icon and name are drawn').toBeTruthy()
		expect(name!.x, 'the name follows the tile').toBeGreaterThan(
			icon!.x + icon!.width,
		)
	})

	// @e2e party-pages::dqorganisations-legal-form-abbreviation
	test('the legal form reads BV and VOF, and other forms as stored', async ({
		page,
	}) => {
		await openList(page, 'organisations')
		const legal = /^(Legal form|Rechtsvorm)$/
		await expect(await cell(page, row(page, LONG_NAME), legal)).toHaveText('BV')
		await expect(await cell(page, row(page, WITHOUT_CASE), legal)).toHaveText(
			'VOF',
		)
		await expect(await cell(page, row(page, WITH_CASE), legal)).toHaveText(
			'Vereniging',
		)
	})

	// @e2e party-pages::dqcontacts-initials-chip
	test('each person is a 36px grey initials chip', async ({ page }) => {
		await openList(page, 'contacts')
		const nameCell = await cell(page, row(page, PLAIN.name), /^(Name|Naam)$/)
		const chip = nameCell.getByText(/^[A-Z0-9]{1,2}$/).first()
		await expect(chip).toHaveText(/^H/)
		const style = await chip.evaluate((el) => {
			let n: HTMLElement | null = el as HTMLElement
			while (n && getComputedStyle(n).backgroundColor === 'rgba(0, 0, 0, 0)')
				n = n.parentElement
			const r = (n ?? el).getBoundingClientRect()
			return {
				bg: getComputedStyle(n ?? el).backgroundColor,
				w: r.width,
				h: r.height,
			}
		})
		expect(Math.round(style.w)).toBe(36)
		expect(Math.round(style.h)).toBe(36)
		const [r, g, b] = (style.bg.match(/\d+(\.\d+)?/g) ?? []).map(Number)
		// Grey: no channel more than a few steps from the others.
		expect(
			Math.max(r, g, b) - Math.min(r, g, b),
			`chip ${style.bg}`,
		).toBeLessThan(16)
	})

	// @e2e party-pages::dqcontacts-protected-resident
	test('a protected resident carries the protection pill beside the BSN, others none', async ({
		page,
	}) => {
		await openList(page, 'contacts')
		const bsnHead = /^BSN$/
		const prot = await cell(page, row(page, PROTECTED.name), bsnHead)
		await expect(prot).toContainText(`*****${PROTECTED.bsn.slice(-4)}`)
		await expect(prot.getByTestId('cn-cell-pill')).toHaveText(PROTECTED_LABEL)
		const pillBox = await prot.getByTestId('cn-cell-pill').boundingBox()
		const bsnBox = await prot
			.getByText(`*****${PROTECTED.bsn.slice(-4)}`)
			.boundingBox()
		expect(pillBox!.x, 'the pill follows the BSN').toBeGreaterThan(bsnBox!.x)
		// In full: the cell wraps rather than cutting the pill off.
		expect(
			await prot.evaluate((el) => el.scrollWidth <= el.clientWidth + 1),
		).toBe(true)

		const plain = await cell(page, row(page, PLAIN.name), bsnHead)
		await expect(plain).toContainText(`*****${PLAIN.bsn.slice(-4)}`)
		await expect(plain.getByTestId('cn-cell-pill')).toHaveCount(0)
	})

	// @e2e party-pages::dqcontacts-address-under-the-name
	test("a resident's address reads in full under the name", async ({ page }) => {
		await openList(page, 'contacts')
		const nameCell = await cell(page, row(page, PLAIN.name), /^(Name|Naam)$/)
		const address = nameCell.getByText('Kerkplein 3, Zuiddrecht', {
			exact: true,
		})
		await expect(address).toBeVisible()
		expect(
			await address.evaluate((el) => el.scrollWidth <= el.clientWidth + 1),
			'not cut off',
		).toBe(true)
		const nameBox = await nameCell.getByText(PLAIN.name).first().boundingBox()
		const addressBox = await address.boundingBox()
		expect(addressBox!.y, 'the address is under the name').toBeGreaterThan(
			nameBox!.y,
		)
	})
})
