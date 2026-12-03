/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DEEP, data-dependent UI coverage — Cases (zaken) full CRUD-with-persistence.
 *
 * Beyond the shell/render tests in pages.spec.ts, this proves the Cases
 * feature works end-to-end against REAL data:
 *
 *   - a seeded case appears as a row in the Cases index list (title +
 *     identifier render in the table),
 *   - opening the row shows the case detail with its values,
 *   - editing the case via the detail edit form PERSISTS (re-read from the
 *     OpenRegister object API confirms the new value),
 *   - deleting the case is REFLECTED in the list (the row disappears).
 *
 * Cases are OpenRegister objects (manifest `Cases`/`CaseDetail` pages declare
 * `register:"dossiq", schema:"case"`). Fixtures seed/clean those objects via
 * the OR object API (helpers/fixtures.ts) — allowed setup. Every assertion
 * runs against the rendered DOM (Playwright = UI only).
 *
 * Navigation: a deep-link `goto('/apps/dossiq/cases')` resets the
 * history-mode router to the Dashboard and the index never fetches its data,
 * so every test lands via `navTo(page, /^(All cases|Alle zaken)$/)` (sidebar click). The
 * "Support Dossiq" dialog is dismissed before each interaction.
 *
 * The CREATE-via-UI leg is split out into its own test guarded by the known
 * generic-dialog issue (#427) — see the inline note on that test.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { STORAGE_STATE } from '../helpers/auth.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedCase,
	showObject,
	tryDeleteObject,
} from '../helpers/fixtures.ts'
import { dismissSupportDialog, navTo } from '../helpers/nav.ts'

let api: APIRequestContext
let token: string
let caseTypeId: string

test.describe('Cases — full CRUD with persistence', () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async ({ baseURL }) => {
		api = await request.newContext({ baseURL, storageState: STORAGE_STATE })
		token = await getRequestToken(api)
		const ct = await ensureCaseType(api, token)
		caseTypeId = ct.id
	})

	test.afterAll(async () => {
		// Remove every object this run created, child-first, so no e2e data is
		// left in the register. A seeded caseType carries RUN_PREFIX in its
		// title and is swept with the rest; an ADOPTED one does not and is left
		// alone, which is the point of the prefix.
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	/**
	 * Open the Cases index via the sidebar and wait for the data fetch to
	 * resolve into a populated table.
	 *
	 * @param page The page.
	 */
	async function openCasesList(page: Page): Promise<void> {
		await navTo(page, /^(All cases|Alle zaken)$/)
		await expect(
			page.getByRole('button', { name: /^(Add (Item|Case|Task)|New case)$/ }),
		).toBeVisible({ timeout: 15000 })
		// The CnIndexPage fires GET …/objects/dossiq/case on mount; give the
		// table a moment to render the fetched rows before asserting.
		await expect(page.locator('tbody tr').first()).toBeVisible({
			timeout: 15000,
		})
	}

	/**
	 * Open the Cases index narrowed to ONE seeded case, and return its row.
	 *
	 * ⚠️ Every assertion about "the row this test created" has to go through
	 * here. CnIndexPage pages at 20 rows, so on a demo-sized instance the
	 * unfiltered index shows "Showing 20 of 51, Page 1 of 3" and a case seeded
	 * moments ago sits on page 3 — the test then fails on volume rather than on
	 * behaviour. `?title=` is the same URL-filter mechanism the queue spec
	 * drives with `?caseType=`; it reaches the server query, so the row is on
	 * page 1 whatever else the instance holds.
	 *
	 * @param page  The page.
	 * @param title Exact title of the seeded case.
	 */
	async function openCaseRow(page: Page, title: string): Promise<Locator> {
		await page.goto(
			`/index.php/apps/dossiq/cases?title=${encodeURIComponent(title)}`,
		)
		await expect(page.locator('table tbody tr')).toHaveCount(1, {
			timeout: 15000,
		})
		return page.locator('table tbody tr').first()
	}

	// Not a citation. It used to claim cases-index-page-renders-list-shell,
	// whose THEN is the view toggle, the Add button and the Actions control;
	// this test asserts a seeded row's title and number and none of those.
	// pages.spec.ts "renders list view with correct controls" proves the shell.
	test('a seeded case appears as a row with its title and identifier', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Vergunning aanvraag`
		const identifier = `${RUN_PREFIX}-READ`
		const kase = await seedCase(api, token, {
			title,
			caseType: caseTypeId,
			identifier,
			description: 'Seeded for the read leg.',
		})
		const caseId = objectId(kase)
		expect(caseId, 'case was created via the object API').not.toBe('')

		// The nav contract first: the sidebar leaf reaches a populated list.
		await openCasesList(page)

		// Then narrow to the seeded row — see openCaseRow for why.
		const row = await openCaseRow(page, title)

		// The seeded row's human fields render in the list. dossiq assigns the
		// zaaknummer itself (schema `case` x-openregister-processing) and IGNORES
		// any supplied identifier, so assert the ASSIGNED identifier the create
		// returned — the seed input never reaches the row.
		await expect(row).toContainText(title)
		const assignedIdentifier = String(
			(kase as Record<string, unknown>).identifier ?? identifier,
		)
		await expect(row).toContainText(assignedIdentifier)
	})

	// UNPARKED. The old FIXME(#719) said the case detail page never displays
	// the zaaknummer, and at the time it was right. It does now, in two places,
	// and they are covered by two different specs:
	//
	//   1. In the identity row at the top of the page, as the configured
	//      `case-tile-number` KPI tile that replaced CaseHeaderRow.
	//      case-header.spec.ts owns that one.
	//   2. In the case INFO PANEL: `identifier` in the `case-core` widget's
	//      `content.include`, with an override re-admitting it as
	//      `readOnly: false` (the widget's `_note` records that
	//      `fieldsFromSchema` drops a readOnly property outright). This test
	//      owns that one, because the scenario it cites is the info panel.
	//
	// 🔴 `config.subtitleField` IS NOT A THIRD PLACE. CaseDetail declares it
	// and its `_subtitleNote` says the number "reads under the title", but in
	// @conduction/nextcloud-vue 2.46.0, 2.48.1 and 2.49.0 alike only
	// CnIndexPage, CnObjectRow and CnObjectList read `subtitleField`.
	// CnDetailPage never maps it onto its `subtitle` prop. Mutating it on CI
	// run 34583207838 changed nothing. The `case-tile-number` tile is what
	// actually does that job.
	//
	// 🔴 SCOPED, BECAUSE UNSCOPED IT COULD NOT FAIL. This used to be
	// `page.getByText(identifier).first()`, which the header copy satisfies on
	// its own. On CI run 34592678724 the number was removed from the info panel
	// and this test stayed green. It now looks in the info panel only, with the
	// locator case-identity.spec.ts uses for the same fact.
	// @e2e openspec/specs/case-management/spec.md#scenario-cm-06a-case-info-panel
	test('opening the row shows the case detail with its values', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Detail case`
		const identifier = `${RUN_PREFIX}-DETAIL`
		const kase = await seedCase(api, token, {
			title,
			caseType: caseTypeId,
			identifier,
			description: 'Detail-leg description.',
		})
		// The number the create RETURNED, whatever it is. The `case` schema's
		// own description says a number supplied on create is kept and one left
		// out is calculated as YEAR-NNNN, so reading it back from the response
		// holds under either rule rather than guessing which one applied.
		const assignedIdentifier = String(
			(kase as Record<string, unknown>).identifier ?? identifier,
		)

		const row = await openCaseRow(page, title)
		await dismissSupportDialog(page)

		// Click the seeded case's row to open its detail view.
		// The row is one link (`cn-row-link`, laid over the cells), so the
		// click goes to it; a click on the title text is intercepted by it.
		await row.getByTestId('cn-row-link').click()

		// The case info panel: the active panel of the detail page's tab strip,
		// which opens on `case-core`.
		const infoPanel = page
			.locator('.cn-tabs-widget')
			.locator('.cn-tabs__content > [role="tabpanel"]:not([hidden])')
		await expect(
			infoPanel,
			'the case info panel carries the title',
		).toContainText(title, { timeout: 30_000 })
		await expect(
			infoPanel,
			'the case info panel carries the zaaknummer',
		).toContainText(assignedIdentifier, { timeout: 15_000 })
	})

	// @e2e exclude REQ-CM-02 carries scenarios for the description, the
	// priority and the handler; none of them covers editing the TITLE,
	// which is what this test edits. FIXME(#1454) tracks the defect it
	// pins.
	test('editing a case persists the change', async ({ page }) => {
		test.fixme(
			true,
			'FIXME(#1454): the edit is accepted and silently not applied. The trace '
				+ 'shows the PUT carrying the correct object id and the correct new '
				+ 'title, answered 200, while every response payload — and a GET 15s '
				+ 'later — still returns the old title. Intermittent: two commits with '
				+ 'byte-identical trees (2cbfff426, bdfff80e3) gave one pass and one '
				+ 'failure. Ruled out with evidence: wrong object, lost payload, '
				+ 'rejected write, and cache staleness (queryCache is never written '
				+ 'to, objectCache is request-scoped). A local API reproduction '
				+ 'persists correctly for a full body, with and without @self, so the '
				+ 'write path is sound and the remaining suspect is a concurrent '
				+ 'last-write-wins under CI load — the trace holds three old-title '
				+ 'payloads for the same object.',
		)
		const title = `${RUN_PREFIX} Editable case`
		const kase = await seedCase(api, token, {
			title,
			caseType: caseTypeId,
			identifier: `${RUN_PREFIX}-EDIT`,
			description: 'Original description.',
		})
		const caseId = objectId(kase)

		const row = await openCaseRow(page, title)
		await dismissSupportDialog(page)

		// Open the row's Actions menu and pick Edit. CnIndexPage renders a
		// per-row "Actions" button; the edit entry opens the schema edit form.
		await row.getByRole('button', { name: 'Actions' }).first().click()
		const editItem = page.getByRole('menuitem', { name: /Edit/i }).first()
		await expect(editItem).toBeVisible({ timeout: 10000 })
		await editItem.click()

		// Edit on an index row NAVIGATES to the case's detail page now; it no
		// longer opens a modal over the list. A record with its own detail page
		// is edited there, where its nested collections are reachable, rather
		// than through a dialog showing only the schema's flat scalars
		// (@conduction/nextcloud-vue 2.21.0). The form is one click further on.
		await page.getByTestId('cn-detail-page-edit').click()

		// In the edit dialog, change the title field, then save.
		const dialog = page.locator('[role="dialog"], .modal-container').first()
		await expect(dialog).toBeVisible({ timeout: 10000 })
		const newTitle = `${RUN_PREFIX} Edited case`
		const titleField = dialog
			.getByRole('textbox', { name: /title|titel/i })
			.first()
		await expect(titleField).toBeVisible({ timeout: 10000 })
		await titleField.fill(newTitle)
		await dialog
			.getByRole('button', { name: /Save|Update|Opslaan|Bijwerken/i })
			.first()
			.click()

		// PERSISTENCE assertion: re-read the object from the API and confirm
		// the new title was written through (not just optimistic UI state).
		await expect
			.poll(
				async () => {
					const fresh = await showObject(api, 'case', caseId)
					return String(fresh.title ?? '')
				},
				{
					timeout: 15000,
					message: 'edited title persisted to the object store',
				},
			)
			.toBe(newTitle)
	})

	// @e2e exclude This anchor used to read #delete-a-case, which prefix-resolves to
	// Scenario CM-03a "Delete a case in initial status", a scenario that says the
	// delete SUCCEEDS, while this test asserts a 403 because the case schema declares
	// x-openregister-archival. It resolved, so no count caught it. No scenario states
	// that a user delete of an archival case is refused and the record survives;
	// REQ-CM-03 still describes the pre-archival behaviour and needs amending.
	// The `case` schema declares x-openregister-archival, so a case is a record:
	// user-driven deletion is rejected (Archiefwet immutability) and removal is
	// reserved for the retention-sweep cron. This asserts that guarantee rather
	// than a (now-impossible) successful user delete.
	test('a case is archival-immutable — user deletion is rejected and the record persists', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Immutable case`
		const kase = await seedCase(api, token, {
			title,
			caseType: caseTypeId,
			identifier: `${RUN_PREFIX}-DEL`,
		})
		const caseId = objectId(kase)

		// A user-driven delete on an archival schema is a structured 403
		// (ArchivalImmutableException) — only the retention cron may remove a case.
		const del = await tryDeleteObject(api, token, 'case', caseId)
		expect(del.status, 'user delete of an archival case is rejected').toBe(403)
		expect(JSON.stringify(del.body)).toMatch(/ARCHIVAL_IMMUTABLE|archival/i)

		// PERSISTENCE: the record is still in the object store …
		await expect
			.poll(
				async () => {
					const rows = await listObjects(api, 'case')
					return rows.some((r) => objectId(r) === caseId)
				},
				{
					timeout: 15000,
					message: 'archival case persists after a rejected delete',
				},
			)
			.toBe(true)

		// … and still renders in the Cases list. Filtered, for the same reason
		// the read leg is: past 20 cases the index pages, and "not on page 1" is
		// not "not in the list".
		const row = await openCaseRow(page, title)
		await expect(row).toContainText(title)
	})

	// CREATE-via-UI. Known issue #427: in some environments the Cases "Add"
	// control opens the generic CnFormDialog ("Create Item") with an empty body
	// instead of dossiq's custom CaseCreateDialog (the `case` schema fields do
	// not resolve there), so the title field cannot be filled. This test drives
	// the real create flow and asserts the new case persists + lists; it is
	// guarded so the suite stays green where the generic-dialog regression is
	// present. Re-enable verification once #427 is resolved.
	// @e2e exclude #create-a-case has never existed in case-management/spec.md.
	// The governing scenario is CM-01a, and it requires the auto-generated
	// identifier, the defaulted startDate, the deadline computed from the case
	// type's processingDeadline, the inherited confidentiality and the first
	// status by order. This test reads none of the five: it proves that a case
	// with the typed title exists afterwards and shows up in the list. Citing
	// CM-01a would report those five as verified. CM-01a is also spelled
	// "Scenario CM-01a:", which gate-19 does not slug, so nothing there can be
	// credited until the heading is rewritten as "Scenario:". Note too that the
	// body below is fixme'd whenever #427 leaves the generic dialog in place.
	test('creating a case via the UI form persists and lists it', async ({
		page,
	}) => {
		await openCasesList(page)
		await dismissSupportDialog(page)
		await page.getByRole('button', { name: /^(Add (Item|Case|Task)|New case)$/ }).click()

		// UNPARKED, AND THE CONDITION IT STOOD DOWN ON COULD NEVER BECOME TRUE.
		// `test.fixme(!isCustom, …)` waited for `.case-create-dialog` to
		// appear. `CaseCreateDialog` does not exist — neither that class nor
		// the component name occurs anywhere under src/ — so the guard read as
		// an environment condition while being permanently satisfied, which is
		// the shape the skip-discipline gate exists to catch. The generic
		// CnFormDialog the FIXME called a bug IS the shipped create form; the
		// `friendly-case-create-form` spec is the one that says so.
		const dialog = page.getByRole('dialog').filter({
			has: page.locator('[data-testid-modal="cn-form-dialog"]'),
		})
		await expect(dialog).toBeVisible({ timeout: 30_000 })

		const newTitle = `${RUN_PREFIX} UI created case`
		// `data-cn-field` is the form's per-field hook; the input inside it is
		// what takes the text. Addressing the wrapper alone fills nothing.
		await dialog.locator('[data-cn-field="title"] input').first().fill(newTitle)
		// Case type is required by the create form; pick the first offered.
		await dialog
			.locator('[data-cn-field="caseType"]')
			.getByRole('combobox')
			.first()
			.click()
		await page.getByRole('option').first().click()
		await dialog.getByRole('button', { name: 'Create' }).click()

		// Persistence: the new case shows up in the API listing and the list.
		await expect
			.poll(
				async () => {
					const rows = await listObjects(api, 'case')
					return rows.some((r) => String(r.title ?? '') === newTitle)
				},
				{ timeout: 15000 },
			)
			.toBe(true)
		const row = await openCaseRow(page, newTitle)
		await expect(row).toContainText(newTitle)
	})
})
