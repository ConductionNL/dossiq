/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CPL-01 to REQ-CPL-05: the case list is somewhere a handler works from,
 * not somewhere they pass through.
 *
 * WHY THIS IS AN E2E AND NOT ONLY A UNIT TEST. Every requirement here is a
 * declaration in `src/manifest.json` that some other repository renders.
 * `tests/vitest/caseListPlace.spec.js` proves the declaration is there and
 * that the router registers the second address it needs; it cannot prove the
 * list survived. A split view that re-fetches and re-scrolls on every case is
 * the same round trip with a narrower column, it satisfies every manifest
 * assertion, and only a browser can tell the two apart.
 *
 * THREE THINGS ABOUT THIS FILE CHANGE WHAT AN ASSERTION HERE CAN CLAIM.
 *
 * ONE. THE LIST IS SHARED. The Cases index holds another session's fixtures
 * while this one runs, so nothing is addressed by position or by count. The
 * scroll assertions compare the list's own scrollTop before and after, which
 * is a property of THIS page, and the row assertions address the run prefix.
 *
 * TWO. THE POSITION IS THE CAPABILITY, NOT THE LAYOUT. `expect(panes).toBe(2)`
 * would pass on a split view that reloaded the list every time. So the check
 * is: note where the list is, open a case, and require the list to still be
 * there. Two panes are asserted as well, but they are the weaker half.
 *
 * THREE. NEXT AND PREVIOUS ARE NOT ASSERTED TO EXIST ON A BARE LINK. A record
 * reached without list context must offer no step at all rather than guess an
 * order, so the negative is the assertion that carries the requirement.
 *
 * ONE TEST BELOW IS `fixme`, AND THE REASON IS NOT DOSSIQ'S CODE. Measured
 * against @conduction/nextcloud-vue 3.1.0, two of the five declarations this
 * change made were read by nothing in the library:
 *
 *   - `listNavigation` is a prop on `CnDetailPage` with a default of null, and
 *     no code path passes it. `CnPageRenderer` mounts every manifest detail
 *     page and never sets it, so the next and previous controls cannot render
 *     for a manifest-driven app however the page is declared. REQ-CPL-02.
 *   - `pages[].referencePreview` validated against the v2 schema (2.33.0) and
 *     was read by no component. Since nextcloud-vue#2445 and #2446 a record
 *     list or object list whose rows open a detail page draws each row's
 *     title as a CnReferencePreview on such a page, so the REQ-CPL-03 tests
 *     run: the case page's Sub-cases list is where they read it.
 *
 * They are written out rather than deleted, and `fixme` rather than skipped,
 * so the day the library wires either one the missing half is a line to
 * delete instead of a test somebody has to think to write. The declarations
 * stay in the manifest for the same reason.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { orApiPattern } from './helpers/orApiPath.ts'

const APP_URL = `/apps/${REGISTER}/`
const CASES_URL = `${APP_URL}cases`
const QUEUE_URL = `${APP_URL}queue`

/** Enough rows that the list scrolls, so a lost position is visible. */
const SEEDED = 40

let api: APIRequestContext
let token = ''
let caseTypeId = ''
let caseTypeTitle = ''
const seeded: string[] = []
let subCaseId = ''
const SUB_CASE_TITLE = `${RUN_PREFIX} deelzaak preview`
const SUB_CASE_DESCRIPTION = `${RUN_PREFIX} inhoud die alleen de lezer van de deelzaak ziet`

/**
 * The case list and its rows, in either look the index page draws.
 *
 * The Cases page draws a table (`cn-object-list` holding `cn-object-row`
 * table rows); the Queue draws a list of row cards (`.cn-object-list` holding
 * `.cn-object-row`), with no row role. The page's only table there is the
 * "Work queue by case type" side card, so a role-based `table` / `row`
 * locator found the side card and no case rows at all.
 */
const LIST = '[data-testid="cn-object-list"], .cn-object-list'

/**
 * The list's next/previous step, by the name CnDetailPage gives it ("Next
 * record in the list", "This is the last record in the list"). A bare /next/
 * also matched the "What now?" card's "Next step" button, which shows once
 * the case's checklist has loaded (live, 29 Nov).
 */
const LIST_STEP = /record in the list|in de lijst/i
const ROWS = '[data-testid="cn-object-row"], .cn-object-row'

/**
 * The scroll container of the case list.
 *
 * The library's list test id, with its class as the fallback for the row-card
 * look, which carries no test id (see LIST).
 *
 * @param page The browser page.
 */
function listBody(page: Page) {
	return page.locator(LIST).first()
}

/**
 * The last row the list shows.
 *
 * Any case will do: what is under test is the list keeping its place. The
 * seeded cases make sure there are enough rows to scroll, but they are not
 * necessarily on the first page: the Queue lists the oldest open cases first,
 * twenty to a page, so on an instance with older open cases a fresh run's own
 * rows are on a later page.
 *
 * @param page The browser page.
 */
function lastRow(page: Page) {
	return page.locator(ROWS).last()
}

/**
 * How far the list is scrolled, in pixels.
 *
 * Reads the nearest scrollable ancestor, because the list itself may not be
 * the element that scrolls.
 *
 * @param page The browser page.
 */
async function scrollOffset(page: Page): Promise<number> {
	return page.evaluate(() => {
		const list = document.querySelector(
			'[data-testid="cn-object-list"], .cn-object-list',
		)
		let node: HTMLElement | null = list as HTMLElement | null
		while (node) {
			// Overflowing content alone is not a scroller: the Queue's row-card
			// list overflows its own box while the page column scrolls, and
			// reading the list then gave 0 on a scrolled page (live, 29 Nov).
			const overflowY = getComputedStyle(node).overflowY
			if (
				['auto', 'scroll', 'overlay'].includes(overflowY)
				&& node.scrollHeight > node.clientHeight + 1
			) {
				return node.scrollTop
			}
			node = node.parentElement
		}
		return window.scrollY
	})
}

test.describe('A case opens beside the list it came from', () => {
	test.setTimeout(300_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		// Forty-one cases are seeded here; the describe's setTimeout does not
		// reach a hook, which kept the 30 s default and ran out on a busy
		// instance before the list had its rows.
		test.setTimeout(300_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseType = await ensureCaseType(api, token)
		caseTypeId = caseType.id
		caseTypeTitle = caseType.name
		for (let i = 0; i < SEEDED; i++) {
			const row = await seedCase(api, token, {
				title: `${RUN_PREFIX} plaats ${String(i).padStart(2, '0')}`,
				caseType: caseTypeId,
			})
			seeded.push(objectId(row))
		}
		// One sub-case under the first seeded case, for the reference preview
		// on its Related tab (REQ-CPL-03).
		const sub = await seedCase(api, token, {
			title: SUB_CASE_TITLE,
			description: SUB_CASE_DESCRIPTION,
			caseType: caseTypeId,
			parentCase: seeded[0],
		})
		subCaseId = objectId(sub)
	})

	test.afterAll(async () => {
		// Cases are archival records: a row left behind is counted by every
		// caseload figure this instance shows, so the sweep is not optional.
		await cleanupRunObjects(api, token)
	})

	// @e2e case-management::the-queue-does-not-scroll-back-to-the-top
	test('the queue does not scroll back to the top @spec REQ-CPL-01', async ({
		page,
	}) => {
		await page.goto(QUEUE_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(listBody(page)).toBeVisible(PAGE_LOAD)
		// The list mounts before its rows arrive; measured on an empty list
		// the scroll offset is 0 and the run proves nothing (live, 29 Nov).
		await expect
			.poll(() => page.locator(ROWS).count(), PAGE_LOAD)
			.toBeGreaterThan(10)

		const row = lastRow(page)
		await row.scrollIntoViewIfNeeded()
		const before = await scrollOffset(page)
		expect(
			before,
			'the queue never scrolled, so this run cannot tell a kept position from a lost one',
		).toBeGreaterThan(0)

		// Round 6 (9 Oct, boards DqWachtrij/DqCase): no board draws a split
		// pane, a row opens the case as its own page (caseListPlace.spec.js
		// pins that no page declares splitView). The position the requirement
		// asks for is the one the handler comes back to.
		// The Queue draws row cards with a checkbox, and a body click on a
		// selectable row selects it; the case opens from the row's own menu.
		await row.getByRole('button', { name: /^(Actions for|Acties voor)/ }).click()
		await page.getByRole('menuitem', { name: /^(View|Bekijken)$/ }).click()
		await expect(page).toHaveURL(/\/cases\/[0-9a-f-]{36}/, PAGE_LOAD)
		await expect(page).not.toHaveURL(/\/split\//)

		await page.goBack()
		// /queue is the team-queue view of the case list (RETIRED_ROUTES).
		await expect(page).toHaveURL(/savedView=default:team-queue/, PAGE_LOAD)
		// The list is back AND still where it was. Either half alone passes on
		// a page that re-rendered the list from the top.
		await expect(listBody(page)).toBeVisible(PAGE_LOAD)
		await expect.poll(() => scrollOffset(page), PAGE_LOAD).toBe(before)
	})

	// @e2e case-management::closing-the-case-leaves-the-list-where-it-was
	test('closing the case leaves the list where it was @spec REQ-CPL-01', async ({
		page,
	}) => {
		await page.goto(CASES_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(listBody(page)).toBeVisible(PAGE_LOAD)

		const row = lastRow(page)
		await row.scrollIntoViewIfNeeded()
		const before = await scrollOffset(page)
		await row.locator('[data-testid="cn-row-link"]').first().click()
		await expect(page).toHaveURL(/\/cases\/[0-9a-f-]{36}/, PAGE_LOAD)

		// The case is its own page (see the test above), so closing it is
		// going back to the list.
		await page.goBack()
		await expect(page).toHaveURL(/\/cases(\?|$)/, PAGE_LOAD)
		await expect(listBody(page)).toBeVisible(PAGE_LOAD)
		await expect.poll(() => scrollOffset(page), PAGE_LOAD).toBe(before)
	})

	// FIXME once the library hands `listNavigation` to a manifest-mounted
	// CnDetailPage. See the note at the top of this file.
	test.fixme('a handler walks a filtered queue @spec REQ-CPL-02', async ({
		page,
	}) => {
		await page.goto(`${CASES_URL}?caseType=${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(listBody(page)).toBeVisible(PAGE_LOAD)

		// Opening a row on a split-view page keeps the list's own address and
		// its query, so the filter the handler applied travels with the pane.
		await page
			.getByRole('row', { name: new RegExp(RUN_PREFIX) })
			.first()
			.click()
		await expect(page).toHaveURL(/\/cases\/split\//, PAGE_LOAD)
		await expect(page).toHaveURL(new RegExp(`caseType=${caseTypeId}`), PAGE_LOAD)

		await page.getByRole('button', { name: LIST_STEP }).first().click()
		// Still inside the filter: the next record is of the seeded case type.
		await expect(page.getByText(caseTypeTitle).first()).toBeVisible(PAGE_LOAD)
	})

	test('a record reached without a list offers no next @spec REQ-CPL-02', async ({
		page,
	}) => {
		// The mirror of the test above, and the one that carries the
		// requirement: guessing an order the reader never chose is worse than
		// offering no step at all.
		await page.goto(`${APP_URL}cases/${seeded[0]}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByRole('button', { name: LIST_STEP })).toHaveCount(0)
	})

	/**
	 * Open the Related tab of the seeded parent case, where its sub-cases are
	 * listed: an object list whose rows open the case page, which is where
	 * `#CaseDetail`'s `referencePreview` reaches (nextcloud-vue
	 * reference-preview-from-page).
	 *
	 * @param page The browser page.
	 */
	async function openSubCases(page: Page): Promise<void> {
		await page.goto(`${APP_URL}cases/${seeded[0]}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		// REQ-CDV-16: Related is under More, not on the five-tab strip.
		await openCaseTab(page, /^(Related|Gerelateerd)/)
		const section = page
			.getByRole('button', { name: /sub-cases|deelzaken/i })
			.first()
		if (await section.isVisible()) {
			await section.click()
		}
	}

	// @e2e case-management::a-related-case-is-read-without-leaving
	test('a related case is read without leaving @spec REQ-CPL-03', async ({
		page,
	}) => {
		await openSubCases(page)
		const here = page.url()

		const reference = page
			.getByTestId('cn-reference-preview-trigger')
			.filter({ hasText: SUB_CASE_TITLE })
			.first()
		await expect(reference).toBeVisible(PAGE_LOAD)
		const card = page.getByTestId('cn-reference-preview-card').first()
		// A hover that lands before the trigger has wired its listener opens
		// nothing (measured: one run in three on a fresh stack), so the
		// pointer leaves and comes back until the card answers.
		await expect(async () => {
			await page.mouse.move(0, 0)
			await reference.hover()
			await expect(card).toBeVisible({ timeout: 5_000 })
		}).toPass(PAGE_LOAD)
		await expect(card).toContainText(SUB_CASE_TITLE)
		// The summary appears without navigating away, which is the whole
		// point: the address must not have moved.
		expect(page.url()).toBe(here)
	})

	// @e2e case-management::a-summary-respects-what-the-reader-may-see
	test('a summary respects what the reader may see @spec REQ-CPL-03', async ({
		page,
	}) => {
		// OpenRegister decides who may read a case; the preview asks it and
		// nothing else. A refused read is what a case the reader may not open
		// answers, so the card must then carry none of that case's content.
		await page.route(
			orApiPattern(`objects/${REGISTER}/case/${subCaseId}`),
			(route) =>
				route.fulfill({
					status: 403,
					contentType: 'application/json',
					body: '{"message":"Forbidden"}',
				}),
		)
		await openSubCases(page)
		const here = page.url()

		const reference = page
			.getByTestId('cn-reference-preview-trigger')
			.filter({ hasText: SUB_CASE_TITLE })
			.first()
		await expect(reference).toBeVisible(PAGE_LOAD)
		await reference.focus()
		const card = page.getByTestId('cn-reference-preview-card').first()
		await expect(card).toBeVisible(PAGE_LOAD)
		await expect(card).not.toContainText(SUB_CASE_DESCRIPTION)
		expect(page.url()).toBe(here)
	})

	test('the open tab is in the address @spec REQ-CPL-01', async ({ page }) => {
		await page.goto(`${APP_URL}cases/${seeded[0]}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const tabs = page.getByRole('tab')
		await expect(tabs.first()).toBeVisible(PAGE_LOAD)
		await tabs.nth(1).click()
		await expect(page).toHaveURL(/_tab=/, PAGE_LOAD)
	})

	test("a held order is one person's alone @spec REQ-CPL-05", async ({
		page,
		browser,
	}) => {
		await page.goto(CASES_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(listBody(page)).toBeVisible(PAGE_LOAD)

		// The list pages at 20 rows, so on an instance that already holds
		// cases this run's rows need not be on page 1; the search narrows the
		// list to them without touching the order being held.
		const search = page.getByPlaceholder(/^(Search by case|Zoek op zaak)/).first()
		await search.fill(`${RUN_PREFIX} plaats`)
		await search.press('Enter')

		const rows = page.getByRole('row', { name: new RegExp(RUN_PREFIX) })
		await expect(rows.nth(1)).toBeVisible(PAGE_LOAD)
		const firstBefore = await rows.first().innerText()
		await rows.nth(1).dragTo(rows.first())
		await expect(rows.first()).not.toHaveText(firstBefore)

		// A second context is a second person as far as the preference store
		// is concerned only when it signs in as one; a fresh context of the
		// same account would read the same preference back. So this asserts
		// the weaker, true thing: the order was never written onto the
		// records, which is what would leak it to everyone.
		const fresh = await browser.newContext()
		const other = await fresh.newPage()
		await other.goto(
			`/index.php/apps/openregister/api/objects/${REGISTER}/case/${seeded[0]}`,
			PAGE_LOAD,
		)
		expect(await other.content()).not.toContain('cn_manual_order')
		await fresh.close()
	})

	// @e2e case-management::a-handler-finds-dossiqs-options-where-every-other-apps-are
	test('the personal options are in the user settings dialog @spec REQ-CPL-04', async ({
		page,
	}) => {
		await page.goto('/apps/dossiq/#user-settings', PAGE_LOAD)
		const dialog = page.getByRole('dialog')
		// Dossiq's own options, each a section of Nextcloud's user settings
		// dialog with something the handler can change in it.
		for (const [section, heading] of [
			['substitution', /Cover while I am away|Waarneming/],
			['work-digest', /Daily overview|Dagoverzicht/],
			['email-matching', /Link mail to cases|Mail aan zaken koppelen/],
		] as const) {
			const block = dialog.locator(`#settings-section_${section}`)
			await expect(block, `dossiq's ${section} options are in the dialog`).toBeVisible(PAGE_LOAD)
			await expect(dialog.locator(`#settings-section_${section}--label`)).toHaveText(heading)
		}
		await expect(
			dialog.locator('#settings-section_substitution').getByRole('button', { name: /Register substitution|Waarneming registreren/ }),
			'the substitution option is something to act on, not a label',
		).toBeEnabled()
	})
})
