/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The 'Advisory bodies' card on the Advanced tab of the admin settings
 * (admin-settings, requirement "An administrator keeps the advisory bodies on
 * the Advanced tab"; board DqAdminAdvanced 'Adviesinstanties').
 *
 * 🔴 THE SEARCH TEST SEEDS ITS OWN SPECIALISATION. An instance may already
 * carry bodies with 'brandveiligheid' (the example sets do), and the card
 * shows five rows, so a search on the bare word would test the seed. The
 * three bodies here carry `<run>-brandveiligheid` and the search is
 * `<run>-brand`: the same prefix search the scenario describes, on rows only
 * this run owns. A fourth body carries the term in its NAME only, so the test
 * also fails when name matches are ranked level with specialisation matches.
 *
 * 🔴 THE ADD TEST READS THE STORED OBJECT, not only the row: the scenario's
 * THEN is that an `advisoryBody` object exists with type `external`, the
 * address and the two specialisations as separate values.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	RUN_PREFIX,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { openAdminTab } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''

/** The run's own search term, lower case so it reads as a specialisation. */
const TAG = RUN_PREFIX.toLowerCase()

/**
 * A text field by its test id: NcTextField puts the id on the input itself.
 *
 * @param scope  Where to look.
 * @param testId The field's test id.
 * @return The input.
 */
function field(scope: Locator, testId: string): Locator {
	return scope
		.locator(`input[data-testid="${testId}"], [data-testid="${testId}"] input`)
		.first()
}

/**
 * Open the Advanced tab and wait until the advisory bodies card has read its list.
 *
 * @param page The page.
 * @return The card.
 */
async function openCard(page: Page) {
	await openAdminTab(page, /^(Advanced|Geavanceerd)/)
	// The card mounts when its section comes near the viewport.
	await page.locator('#section-advisory-bodies').scrollIntoViewIfNeeded()
	const card = page.getByTestId('advisory-bodies')
	await card.scrollIntoViewIfNeeded()
	// Read: the footer under a list, or the empty sentence on an instance without bodies.
	await expect(
		card
			.getByTestId('advisory-bodies-footer')
			.or(card.getByTestId('advisory-bodies-empty')),
	).toBeVisible({ timeout: 30_000 })

	return card
}

test.describe('The advisory bodies card on the Advanced tab', () => {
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
		await cleanupRunObjects(api, token, ['advisoryBody'])
		await api.dispose()
	})

	// @e2e admin-settings::a-search-on-a-specialisation-brings-its-bodies-up
	test('a search on a specialisation puts its three bodies on top, then the name match, and says all stay to choose', async ({
		page,
	}) => {
		// Three bodies with the specialisation, named so they sort AFTER the
		// rest: a card that ignored the search would show the others first.
		for (const n of [1, 2, 3]) {
			await createObject(api, token, 'advisoryBody', {
				name: `${RUN_PREFIX} zz brandweer ${n}`,
				type: 'external',
				specializations: [`${TAG}-brandveiligheid`, 'evenementen'],
				active: true,
			})
		}
		// One whose name carries the term but no specialisation does.
		await createObject(api, token, 'advisoryBody', {
			name: `${RUN_PREFIX} aa ${TAG}-brand in de naam`,
			type: 'internal',
			specializations: ['milieu'],
			active: true,
		})
		// And eleven more, so the instance holds at least fifteen.
		for (let n = 1; n <= 11; n++) {
			await createObject(api, token, 'advisoryBody', {
				name: `${RUN_PREFIX} aa afdeling ${String(n).padStart(2, '0')}`,
				type: 'internal',
				specializations: ['bouw'],
				active: n % 2 === 0,
			})
		}
		const total = (await listObjects(api, 'advisoryBody', { _limit: '500' }))
			.length
		expect(total).toBeGreaterThanOrEqual(15)

		const card = await openCard(page)
		await field(card, 'advisory-bodies-search').fill(`${TAG}-brand`)

		const rows = card.getByTestId('advisory-bodies-row')
		await expect(rows.first()).toContainText(`${RUN_PREFIX} zz brandweer 1`)
		await expect(rows.nth(1)).toContainText(`${RUN_PREFIX} zz brandweer 2`)
		await expect(rows.nth(2)).toContainText(`${RUN_PREFIX} zz brandweer 3`)
		await expect(rows.nth(3)).toContainText(
			`${RUN_PREFIX} aa ${TAG}-brand in de naam`,
		)
		await expect(rows.first()).toContainText(
			`${TAG}-brandveiligheid, evenementen`,
		)

		// The card says the three are on top and every body stays to choose.
		await expect(card.getByTestId('advisory-bodies-match-note')).toHaveText(
			`On "${TAG}-brand" the 3 bodies with that specialisation are on top; all ${total} stay to choose.`,
		)
		await expect(card.getByTestId('advisory-bodies-footer')).toContainText(
			`5 of ${total}.`,
		)

		// Clearing the search drops the note: it described the search, not the card.
		await field(card, 'advisory-bodies-search').fill('')
		await expect(card.getByTestId('advisory-bodies-match-note')).toHaveCount(0)
	})

	// @e2e admin-settings::an-administrator-adds-an-outside-body
	test('Add advisory body with a name, the default kind, an address and two specialisations stores an external body the card lists', async ({
		page,
	}) => {
		const name = `${RUN_PREFIX} Omgevingsdienst toegevoegd`
		const card = await openCard(page)
		await card.getByTestId('advisory-bodies-add').click()

		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByTestId('advisory-body-name') })
		await expect(dialog).toBeVisible()
		// The kind is left as it opens: external organisation.
		await expect(
			dialog.getByRole('radio', { name: 'External organisation' }),
		).toBeChecked()
		await field(dialog, 'advisory-body-name').fill(name)
		await field(dialog, 'advisory-body-email').fill(
			'advies@omgevingsdienst.example',
		)
		await field(dialog, 'advisory-body-specialisations').fill('milieu, bodem')
		await dialog.getByRole('button', { name: /^Save$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const stored = (
			await listObjects(api, 'advisoryBody', { _limit: '500' })
		).filter((row: any) => row.name === name)
		expect(
			stored,
			'exactly one advisoryBody object with that name',
		).toHaveLength(1)
		const body = stored[0]
		trackCreatedObject(
			'advisoryBody',
			String(body.id ?? body['@self']?.id ?? ''),
		)
		expect(body.type).toBe('external')
		expect(body.email).toBe('advies@omgevingsdienst.example')
		expect(body.specializations).toEqual(['milieu', 'bodem'])

		// And the card lists it (searched, as the card shows five at a time).
		await field(card, 'advisory-bodies-search').fill(name)
		const row = card.getByTestId('advisory-bodies-row').first()
		await expect(row).toContainText(name)
		await expect(row).toContainText('External organisation')
		await expect(row).toContainText('advies@omgevingsdienst.example')
		await expect(row).toContainText('milieu, bodem')
	})

	// @e2e admin-settings::a-body-without-a-name-is-not-saved
	test('a body without a name cannot be saved and the form says it needs one; a bad address is refused the same way', async ({
		page,
	}) => {
		const before = (await listObjects(api, 'advisoryBody', { _limit: '500' }))
			.length
		const card = await openCard(page)
		await card.getByTestId('advisory-bodies-add').click()

		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByTestId('advisory-body-name') })
		const save = dialog.getByRole('button', { name: /^Save$/ })
		await field(dialog, 'advisory-body-specialisations').fill('bodem')
		await expect(save).toBeDisabled()
		await expect(dialog.getByTestId('advisory-body-problem')).toHaveText(
			'Give the advisory body a name.',
		)

		// A name alone is enough; an address that is not one is not.
		await field(dialog, 'advisory-body-name').fill(`${RUN_PREFIX} zonder adres`)
		await expect(save).toBeEnabled()
		await expect(dialog.getByTestId('advisory-body-problem')).toHaveCount(0)
		await field(dialog, 'advisory-body-email').fill('geen-adres')
		await expect(save).toBeDisabled()
		await expect(dialog.getByTestId('advisory-body-problem')).toHaveText(
			'The e-mail address is not an e-mail address.',
		)

		// Emptying the name again closes the door again, and nothing was stored.
		await field(dialog, 'advisory-body-email').fill('')
		await field(dialog, 'advisory-body-name').fill('   ')
		await expect(save).toBeDisabled()
		await expect(dialog.getByTestId('advisory-body-problem')).toHaveText(
			'Give the advisory body a name.',
		)
		expect(
			(await listObjects(api, 'advisoryBody', { _limit: '500' })).length,
		).toBe(before)
	})
})
