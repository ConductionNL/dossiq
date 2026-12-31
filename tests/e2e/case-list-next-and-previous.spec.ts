/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CPL-02: next and previous on the case page step through the list the
 * case was opened from, filtered and sorted as the handler left it.
 *
 * The case page (`CaseDetail`) declares `listNavigation: true`; since
 * nextcloud-vue wires it (detail-list-navigation-wired), a row opened from
 * the Cases index carries the list in its address (`_from`, the search and
 * the filters) and CnDetailPage draws "Previous record in the list" and
 * "Next record in the list" beside the title (links while they lead
 * somewhere, a disabled button at either end, so they are addressed by the
 * library's test ids and checked by accessible name). The bare-link half of the
 * requirement (no step without a list) stays in
 * case-page-and-list-as-a-place.spec.ts.
 *
 * WHY TWO CASE TYPES OF ITS OWN. "The next case SHALL be of that case type"
 * can only fail when the unfiltered order would put a case of another type
 * next. So this file seeds two throwaway case types and interleaves their
 * cases by title, and the list is opened filtered to one of them: without the
 * filter riding along, the step from the first case would land on a case of
 * the other type, and the assertion on the case type would go red.
 *
 * WHY THE SEARCH. The Cases index is shared with every other fixture on the
 * instance, so the list is narrowed to this run's titles with its own search
 * box; the search is part of the list context too, so it travels with the
 * step like the filter does.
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
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const CASES_URL = `/apps/${REGISTER}/cases`

const NEXT = /^(Next record in the list|Volgende record in de lijst)$/i
const LAST =
	/^(This is the last record in the list|Dit is het laatste record in de lijst)$/i
const PREVIOUS = /^(Previous record in the list|Vorige record in de lijst)$/i

let api: APIRequestContext
let token = ''
const typeA = { id: '', title: '' }
const typeB = { id: '', title: '' }
/** Titles of type A's cases, in title order. */
const aTitles: string[] = []
const SEARCH = `${RUN_PREFIX} stap`

/**
 * A throwaway published case type with a title of its own.
 *
 * @param label Distinguishes the two types in titles and identifiers.
 */
async function seedType(label: string): Promise<{ id: string; title: string }> {
	const title = `${RUN_PREFIX} Stapsoort ${label}`
	const ct = await createObject(api, token, 'caseType', {
		title,
		identifier: `${RUN_PREFIX.toLowerCase()}-stapsoort-${label.toLowerCase()}`,
		description: 'Throwaway caseType for the list-navigation e2e.',
		isDraft: false,
	})
	return { id: objectId(ct), title }
}

/**
 * Open the Cases index filtered to type A and narrowed to this run's cases,
 * sorted by title so "next" has an order the test knows.
 *
 * @param page The browser page.
 */
async function openFilteredList(page: Page): Promise<void> {
	const query = new URLSearchParams({
		caseType: typeA.id,
		_search: SEARCH,
		_order: 'title',
	})
	await page.goto(`${CASES_URL}?${query.toString()}`, PAGE_LOAD)
	await dismissSupportDialog(page)
}

/**
 * The row link of a case in the list, by its title.
 *
 * @param page  The browser page.
 * @param title The case title.
 */
function rowLink(page: Page, title: string) {
	return page
		.locator('[data-testid="cn-object-row"], .cn-object-row')
		.filter({ hasText: title })
		.locator('[data-testid="cn-row-link"]')
		.first()
}

test.describe('Next and previous follow the list the case came from', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		Object.assign(typeA, await seedType('A'))
		Object.assign(typeB, await seedType('B'))
		// Interleaved by title: 1 A, 2 B, 3 A, 4 B, 5 A. Unfiltered, the
		// neighbour of every A case is a B case.
		for (let i = 1; i <= 5; i++) {
			const type = i % 2 === 1 ? typeA : typeB
			const title = `${SEARCH} ${i}`
			await seedCase(api, token, { title, caseType: type.id })
			if (type === typeA) {
				aTitles.push(title)
			}
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
	})

	// @e2e case-management::a-handler-walks-a-filtered-queue
	test('a handler walks a filtered queue @spec REQ-CPL-02', async ({ page }) => {
		await openFilteredList(page)
		await expect(rowLink(page, aTitles[0])).toBeVisible(PAGE_LOAD)
		// The filter holds on the list itself: no B case is listed.
		await expect(page.getByText(`${SEARCH} 2`, { exact: true })).toHaveCount(0)

		await rowLink(page, aTitles[0]).click()
		await expect(page).toHaveURL(/\/cases\/[0-9a-f-]{36}/, PAGE_LOAD)
		// The address names the list, its filter and its search.
		await expect(page).toHaveURL(/_from=/, PAGE_LOAD)
		await expect(page).toHaveURL(new RegExp(`caseType=${typeA.id}`), PAGE_LOAD)
		await expect(
			page.getByRole('heading', { name: aTitles[0] }).first(),
		).toBeVisible(PAGE_LOAD)

		// Step to the next case. Unfiltered it would be "… 2", a type B case.
		await expect(page.getByTestId('cn-detail-page-list-position')).toHaveText(
			/1\s*(of|van)\s*3/,
			PAGE_LOAD,
		)
		const next = page.getByTestId('cn-detail-page-next')
		await expect(next).toHaveAccessibleName(NEXT)
		await next.click()
		await expect(
			page.getByRole('heading', { name: aTitles[1] }).first(),
		).toBeVisible(PAGE_LOAD)
		await expect(page.getByTestId('cn-detail-page-list-position')).toHaveText(
			/2\s*(of|van)\s*3/,
			PAGE_LOAD,
		)
		await expect(page.getByText(typeA.title).first()).toBeVisible(PAGE_LOAD)
		await expect(page.getByText(typeB.title)).toHaveCount(0)
		// And the filter still rides along for the step after this one.
		await expect(page).toHaveURL(new RegExp(`caseType=${typeA.id}`), PAGE_LOAD)
		await expect(
			page.getByTestId('cn-detail-page-previous'),
		).toHaveAccessibleName(PREVIOUS)
		await expect(page.getByTestId('cn-detail-page-previous')).toBeEnabled()
	})

	// @e2e case-management::the-last-case-has-no-next
	test('the last case has no next @spec REQ-CPL-02', async ({ page }) => {
		await openFilteredList(page)
		const last = aTitles[aTitles.length - 1]
		await expect(rowLink(page, last)).toBeVisible(PAGE_LOAD)
		await rowLink(page, last).click()
		await expect(page.getByRole('heading', { name: last }).first()).toBeVisible(
			PAGE_LOAD,
		)

		// The step is there, says it is the end, and goes nowhere.
		await expect(page.getByTestId('cn-detail-page-list-position')).toHaveText(
			/3\s*(of|van)\s*3/,
			PAGE_LOAD,
		)
		const end = page.getByTestId('cn-detail-page-next')
		await expect(end).toHaveAccessibleName(LAST)
		await expect(end).toBeDisabled()
		await expect(page.getByRole('link', { name: NEXT })).toHaveCount(0)
		// The other way still works: the previous case is the A before it.
		await page.getByTestId('cn-detail-page-previous').click()
		await expect(
			page.getByRole('heading', { name: aTitles[aTitles.length - 2] }).first(),
		).toBeVisible(PAGE_LOAD)
	})
})
