import type { APIRequestContext } from '@playwright/test'

/**
 * The case list filters on a case type's own fields.
 *
 * A handler working permits does not search for a word. They search for a
 * permit whose declared construction cost is over a hundred thousand euro.
 * That value is not on the case: dossiq stores each declared field as a
 * `caseProperty` row pointing back at it, and until openregister shipped
 * `query-related-schema-rows` there was no query that could ask about it. A
 * handler exported the list and filtered it in a spreadsheet.
 *
 * 🔴 THE CASE THAT FAILS THE FILTER IS ASSERTED ABSENT, NOT JUST THE ONE THAT
 * PASSES. A filter openregister does not understand narrows NOTHING and
 * answers the whole register, which looks exactly like a working page to
 * anyone checking that the case they expected is listed. So every filter test
 * below names a case that must NOT be there, and it is seeded to be there
 * without the filter.
 *
 * 🔴 THE URL IS NOT THE TRANSPORT, WHICH IS WHY THE DEEP-LINK TESTS BELOW ARE
 * REAL TESTS. `CnIndexPage` builds its filters with `resolveQueryFilters()`,
 * which skips the underscore namespace, so a `_related` key in the address
 * bar is dropped before the fetch. The bar hands each block to the list
 * through `sidebarState.onFilterChange` as well, and replays the route's
 * blocks on mount. A run where the address bar carries `_related` and the
 * list is not narrowed is that hop missing, not openregister refusing.
 *
 * 🔴 A REFUSAL IS NOT AN EMPTY RESULT. openregister refuses some blocks with
 * a sentence (400 `{ error }`) rather than running them, but the object store
 * records the refusal and returns `[]`, so `CnIndexPage` could draw its empty
 * state over it. The last test answers the list's `_element` request with
 * that refusal and asserts the notice, not the empty state.
 *
 * THE CASES ARE ADDRESSED BY THEIR RUN PREFIX, NEVER BY POSITION OR COUNT. The
 * Cases index is a shared list on a shared instance and another session's
 * fixtures land in it while this one runs.
 *
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-search-via-or-unified-search/spec.md
 */
import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

// The app routes by path (vue-router history mode); a `#/cases` address lands
// on the start page, where the bar never renders.
const APP_URL = `/apps/${REGISTER}/cases`

let api: APIRequestContext
let token: string
let caseTypeId = ''
let costDefinitionId = ''

/**
 * CnIndexPage's empty-result state. Its fetch-error panel carries the same
 * class (with `data-testid="cn-index-page-fetch-error"`), and that panel is
 * not "no cases match", so it is left out.
 */
const EMPTY_STATE = '.cn-index-page__empty:not([data-testid])'

/** The three cases, by the key the tests know them under. */
const cases: Record<string, string> = {}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	const caseType = await ensureCaseType(api, token)
	caseTypeId = caseType.id

	// A filterable definition, and a second one that declares nothing, so the
	// bar can be asserted to offer exactly one.
	const cost = await createObject(api, token, 'propertyDefinition', {
		name: `${RUN_PREFIX}-bouwkosten`,
		propertyType: 'number',
		caseType: caseTypeId,
		filterable: true,
	})
	costDefinitionId = objectId(cost)

	await createObject(api, token, 'propertyDefinition', {
		name: `${RUN_PREFIX}-intern`,
		propertyType: 'number',
		caseType: caseTypeId,
	})

	for (const [key, value] of [
		['expensive', 150000],
		['cheap', 90000],
	] as const) {
		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} ${key}`,
			caseType: caseTypeId,
		})
		cases[key] = objectId(seeded)

		await createObject(api, token, 'caseProperty', {
			case: cases[key],
			propertyDefinition: costDefinitionId,
			value: String(value),
		})
	}
})

test.afterAll(async () => {
	// `propertyDefinition` is NOT in FIXTURE_SCHEMAS, so it is named here. A
	// definition left behind is not inert: it is offered as a filter on that
	// case type to every handler on the instance, for ever.
	await cleanupRunObjects(api, token, ['propertyDefinition', ...FIXTURE_SCHEMAS])
	await api.dispose()
})

test.describe('a case type says which of its fields are worth filtering on', () => {
	// @e2e openspec/specs/case-search-via-or-unified-search/spec.md#scenario-a-definition-that-declares-nothing-is-not-offered
	test('the schema stores filterable, so the declaration reaches the instance', async () => {
		const res = await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/propertyDefinition/${costDefinitionId}`,
			{ headers: { requesttoken: token } },
		)
		expect(
			res.ok(),
			`reading the definition answered ${res.status()}`,
		).toBeTruthy()
		const stored = await res.json()

		expect(
			stored.filterable,
			'filterable did not survive the write, which is what an undeclared property looks like: the save answers 200 and the bar then offers nothing',
		).toBe(true)
	})

	// @e2e openspec/specs/case-search-via-or-unified-search/spec.md#scenario-a-definition-that-declares-nothing-is-not-offered
	// @e2e case-search-and-lists::the-bar-offers-the-declared-field-and-not-the-silent-one
	test('the bar offers the declared field and not the silent one', async ({
		page,
	}) => {
		await page.goto(`${APP_URL}?caseType=${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const bar = page.getByTestId('related-field-filters')
		await expect(bar).toBeVisible()
		await expect(bar).toContainText(`${RUN_PREFIX}-bouwkosten`)
		await expect(
			bar,
			'a definition that declares nothing was offered as a filter',
		).not.toContainText(`${RUN_PREFIX}-intern`)
	})

	// @e2e openspec/specs/case-search-via-or-unified-search/spec.md#scenario-clearing-the-case-type-clears-its-field-filters
	test('no case type picked renders no bar at all', async ({ page }) => {
		await page.goto(APP_URL, PAGE_LOAD)
		await dismissSupportDialog(page)

		await expect(page.getByTestId('related-field-filters')).toHaveCount(0)
	})
})

test.describe('the case list filters on a case type own fields', () => {
	// @e2e openspec/specs/case-search-via-or-unified-search/spec.md#scenario-two-fields-narrow-to-the-cases-that-satisfy-both
	// @e2e case-search-and-lists::a-field-filter-keeps-the-matching-case-and-drops-the-other
	test('a cost filter lists the expensive case and NOT the cheap one', async ({
		page,
	}) => {
		// Unfiltered first: both cases are here, so a later absence is the
		// filter working rather than a fixture that never landed.
		await page.goto(`${APP_URL}?caseType=${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByText(`${RUN_PREFIX} expensive`)).toBeVisible()
		await expect(page.getByText(`${RUN_PREFIX} cheap`)).toBeVisible()

		await page
			.getByTestId(`field-filter-${costDefinitionId}-from`)
			.fill('100000')

		await expect(page.getByText(`${RUN_PREFIX} expensive`)).toBeVisible()
		await expect(
			page.getByText(`${RUN_PREFIX} cheap`),
			'the case that fails the filter is still listed, so the filter narrowed nothing and the list is the whole register',
		).toHaveCount(0)
	})

	// @e2e openspec/specs/case-search-via-or-unified-search/spec.md#scenario-clearing-the-case-type-clears-its-field-filters
	test('clearing the case type clears the field filters with it', async ({
		page,
	}) => {
		await page.goto(`${APP_URL}?caseType=${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await page
			.getByTestId(`field-filter-${costDefinitionId}-from`)
			.fill('100000')

		await expect
			.poll(() => page.url(), {
				message: 'the filter never reached the address bar',
			})
			.toContain('_element')

		await page.getByRole('button', { name: 'All cases' }).click()

		await expect
			.poll(() => page.url(), {
				message:
					'the field filter survived the case type it belongs to, so the list is narrowed by a field these cases do not have',
			})
			.not.toContain('_element')
		await expect(page.getByTestId('related-field-filters')).toHaveCount(0)
	})

	// Not a citation of a-refused-filter-is-not-an-empty-result: the field is
	// not named (see below), and the spec leaves the scenario to vitest.
	test('a refused block says so instead of showing an empty list', async ({
		page,
	}) => {
		// GIVEN a filter openregister refuses. Which blocks openregister
		// refuses is its own contract (zoeken-filteren: a definition that is
		// not a uuid simply matches nothing, so it is no refusal), and this
		// scenario's spec leaves the refusal shape to openregister. So the
		// case list's `_element` request is answered with the shape
		// openregister's RelatedRowFilterMiddleware gives a refused block
		// (400, `{ error }`), and the test asserts dossiq's half: the page
		// shows the refusal, not the empty state.
		const refusal =
			"'_element[properties]' must name the fields one of its elements carries."
		await page.route(
			(url) =>
				/\/apps\/openregister\/api\/(v1\/)?objects\//.test(url.pathname)
				&& url.search.includes('_element'),
			(route) =>
				route.fulfill({
					status: 400,
					contentType: 'application/json',
					body: JSON.stringify({ error: refusal }),
				}),
		)

		await page.goto(`${APP_URL}?caseType=${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await page
			.getByTestId(`field-filter-${costDefinitionId}-from`)
			.fill('100000')

		const notice = page.getByTestId('related-field-filters-refusal')
		await expect(notice).toBeVisible()
		await expect(notice).toContainText(refusal)
		// NOT ASSERTED: "and name the field". nextcloud-vue's readRelatedRefusal
		// names a field only when the refusal message carries its definition
		// id, and none of openregister's `_element` refusals does (they come
		// from ArrayElementFilter and name the parameter's shape). Measured
		// 2026-11-30 on OR main: the notice reads "One of the field filters
		// was refused, so this list is not an answer." with the field
		// filtered on unnamed. That is a product gap, not a test gap, so this
		// test does not cite the scenario until it closes.
		// AND not the empty-result state. A refused list holding no rows is
		// exactly what an empty answer looks like, which is the whole point.
		// (Measured 2026-11-30: CnIndexPage draws its generic fetch-error panel,
		// "An error occurred / Try again later", under the refusal notice. That
		// is not the empty state, but it does tell the handler to retry a
		// filter that will be refused again.)
		await expect(
			page.locator(EMPTY_STATE),
			'a refused filter must not read as "no cases match"',
		).toHaveCount(0)
	})

	// THE CONTROL, uncited. The same filter answered with an empty result
	// must draw the empty state and no refusal, so the absence asserted above
	// is the refusal at work and not a selector that matches nothing.
	test('the same filter answered with nothing shows the empty state and no refusal', async ({
		page,
	}) => {
		await page.route(
			(url) =>
				/\/apps\/openregister\/api\/(v1\/)?objects\//.test(url.pathname)
				&& url.search.includes('_element'),
			(route) =>
				route.fulfill({
					status: 200,
					contentType: 'application/json',
					body: JSON.stringify({
						results: [],
						total: 0,
						page: 1,
						pages: 1,
						limit: 20,
						offset: 0,
					}),
				}),
		)

		await page.goto(`${APP_URL}?caseType=${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await page
			.getByTestId(`field-filter-${costDefinitionId}-from`)
			.fill('100000')

		await expect(
			page.locator(EMPTY_STATE),
			'an empty answer must draw the empty state',
		).toBeVisible({ timeout: 30_000 })
		await expect(page.getByTestId('related-field-filters-refusal')).toHaveCount(
			0,
		)
	})
})
