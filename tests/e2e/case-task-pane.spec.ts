/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Finishing a task without leaving the case (task-on-the-case).
 *
 * The Tasks tab on the case page used to be a five-column list that routed
 * every row to TaskDetail. It now shows the first OPEN task with the
 * lifecycle buttons OpenRegister answers for it, confirms a completion with
 * a toast, and puts the next open task in its place.
 *
 * WHAT THIS SPEC IS FOR
 * ---------------------
 * Every promise here is a sequence rather than a render, and each half fails
 * in a way that looks fine on its own. A pane bound to the CASE id renders no
 * buttons at all and looks exactly like a task with no transitions left
 * (`available-actions` answers an empty list for a case, which is the defect
 * this change deliberately does not try to solve). A pane that filters open
 * tasks client-side over a paged window shows an empty pane on a case with
 * work left. A completion that navigates away confirms nothing. So the
 * assertions are: the buttons, the toast text, the URL after the press, and
 * the identity of the task that took the completed one's place.
 *
 * ADDRESSING THE WIDGET
 * ---------------------
 * `case-tasks` is a CHILD of the `case-panels` tabs widget, and CnDetailPage
 * sets `aria-label` to the manifest widget id only on the TOP-LEVEL widgets
 * it lays out. `[aria-label="case-tasks"]` therefore matches nothing, which
 * is what cost the sibling Communication spec four of its five tests (#1905)
 * against a tab that rendered correctly. The open panel inside the strip is
 * the handle, scoped to the strip because the sidebar's own panels also carry
 * `role="tabpanel"` and hide with `aria-hidden` rather than `hidden`.
 *
 * The panels are also LAZY: a child does not mount, and therefore does not
 * query, until its tab is opened.
 *
 * LOCALE
 * ------
 * Nothing forces the language of the E2E instance, so tab labels and the
 * pane's own copy are matched in either language the app ships. The lifecycle
 * BUTTON labels are the schema's transition descriptions, which OpenRegister
 * returns verbatim from `lib/Settings/dossiq_register.json` and which are
 * English on every instance. Everything else is matched on a `data-testid`
 * or on data this spec seeded.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	adoptableCaseTypes,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

/**
 * The transition descriptions `caseTask`'s lifecycle declares, which is what
 * `available-actions` hands CnLifecycleActions as button labels. The trailing
 * full stop is part of the schema text, so the patterns stop short of it.
 */
/**
 * The pane's verb buttons, addressed by `data-testid` and NOT by label.
 *
 * The case's Tasks section is the library CnTasksWidget in its focus variant:
 * the first open task as a card with Claim (only where the engine can claim),
 * Complete and Cancel task, rendered as `cn-tasks-widget-work-{verb}`. It
 * does not use `CnLifecycleActions`, which asks for an OBJECT's transitions
 * and answers 500 for an engine task. Complete and Cancel are offered on
 * every open task and the engine rules on each press. The labels are
 * translated and the instance locale is not forced, so the testids are what
 * this spec addresses.
 */
/** The task page's root: the TaskDetail manifest detail page. */
const TASK_PAGE = '[data-testid="cn-detail-page"]'

/**
 * The task page's Case card: the side column's facts widget that reads the
 * case (`side-case` in the TaskDetail manifest page), told apart from the
 * Task card beside it by the case title it carries.
 *
 * @param page The page, on a task.
 * @return The card.
 */
function caseCard(page: Page): Locator {
	return page
		.getByTestId('cn-facts-widget')
		.filter({ has: page.getByTestId('cn-fact-case-title') })
}

const COMPLETE_BUTTON = '[data-testid="cn-tasks-widget-work-complete"]'
const CANCEL_BUTTON = '[data-testid="cn-tasks-widget-work-cancel"]'

/** The pane's own empty state, in either language the app ships. */
const EMPTY_PANE = /No open tasks on this case|Geen open taken op deze zaak/

/**
 * The success toast, in either markup @nextcloud/dialogs may render.
 *
 * NOT `.toast-success`. That class belongs to the Toastify markup dialogs
 * used before v7; the instance ships 7.5.0, which renders the toast from a
 * CSS-modules stylesheet as a `role="status"` div classed
 * `_toast_<hash> _toast_success_<hash>`. The old selector matched nothing, so
 * a toast that WAS on screen read as a completion the app never made. The hash
 * moves with every dialogs build, so match the module-local name as a
 * substring and keep the pre-7 class beside it: whichever version is
 * installed, one of the two hits, and neither can match an ERROR toast.
 */
const SUCCESS_TOAST = '.toast-success, [role="status"][class*="_toast_success_"]'

const EARLIER_DUE = '2026-09-10T09:00:00+00:00'
const LATER_DUE = '2026-09-24T09:00:00+00:00'

let api: APIRequestContext
let token: string
/** The structure profile the instance had before this spec pinned `full`. */
let menuBefore: 'full' | 'simple' = 'full'
let caseTypeId = ''
let currentUser = ''

/** The case the pane is READ on: an active task and a later open one. */
let readCaseId = ''
let readFirstTitle = ''
let readSecondTitle = ''

/** A second case of the same shape, whose first task this spec completes. */
let completeCaseId = ''
let completeFirstTitle = ''
/** The engine uuid of the task the completion test finishes. */
let completeFirstUuid = ''
let completeSecondTitle = ''

/** A case with exactly one open task, which is completed to empty the pane. */
let lastCaseId = ''
let lastTaskTitle = ''

/** A case whose task is opened on its own page, to follow the link back. */
let linkCaseId = ''
let linkCaseTitle = ''
let linkTaskId = ''
let linkCaseTypeTitle = ''
/** The handler and deadline the link case is seeded with, asserted on the card. */
const LINK_CASE_HANDLER = 'admin'
const LINK_CASE_DEADLINE = '2026-11-02'

/** The engine's own table. A flow task is not an OpenRegister object. */
const FLOW_TASKS_BASE = '/index.php/apps/openregister/api/flow-tasks'

/** Every task this file seeds, so teardown can cancel each one. */
const seededTaskUuids: string[] = []

/**
 * Seed one task on a case, in the engine.
 *
 * IT USED TO POST A `caseTask` OBJECT and the pane stopped reading those.
 * dossiq#2357 moved every task read onto the engine, so the fixture wrote
 * `/api/objects/dossiq/caseTask` while the pane read `/api/flow-tasks` — two
 * different tables. The pane then showed nothing, and three tests timed out
 * waiting for a title that was never going to arrive.
 *
 * The engine anchors a task to its subject with a bare `objectUuid`, because
 * OpenRegister has no case entity: the case IS the object. Three field names
 * change with the table — `case` becomes `objectUuid`, `status` becomes
 * `state`, `dueDate` becomes `dueAt` — and the id comes back as `uuid`, not
 * as a numeric `id`, which no route accepts.
 *
 * @param onCase The case the task belongs to.
 * @param title  The task title (carries RUN_PREFIX so teardown finds it).
 * @param dueDate The due date, which is what orders the pane.
 * @param state  The state to create in. Defaults to available.
 */
async function seedTask(
	onCase: string,
	title: string,
	dueDate: string,
	state: string = 'available',
): Promise<string> {
	const res = await api.post(FLOW_TASKS_BASE, {
		headers: {
			requesttoken: token,
			'OCS-APIRequest': 'true',
			'Content-Type': 'application/json',
		},
		data: {
			title,
			objectUuid: onCase,
			assignee: currentUser,
			state,
			dueAt: dueDate,
			appId: 'dossiq',
		},
	})
	expect(
		res.status(),
		`seed task "${title}" -> ${res.status()} ${await res.text()}`,
	).toBe(201)

	const created = await res.json()
	expect(created.uuid, `seeded task "${title}" has no uuid`).toBeTruthy()
	expect(
		String(created.state),
		`seeded task "${title}" did not take the state asked for`,
	).toBe(state)
	seededTaskUuids.push(String(created.uuid))
	return String(created.uuid)
}

/**
 * Open a case and switch to its Tasks tab, returning the open panel.
 *
 * @param page The Playwright page.
 * @param id   The case id to open.
 */
async function openTasksTab(page: Page, id: string) {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 30_000 })

	const strip = page.locator('.cn-tabs-widget')
	await expect(strip).toBeVisible({ timeout: 30_000 })
	// Tasks is the first section of the Tasks tab; Appointments is the second.
	await openCaseTab(page, /^(Tasks|Taken)\b/)

	// See the header: the widget id is NOT on a tab child, so the open panel
	// inside the strip is the handle.
	const panel = strip.locator('[role="tabpanel"]:not([hidden])')
	await expect(panel).toBeVisible({ timeout: 20_000 })
	await expect(panel.locator('.cn-tasks-widget')).toBeVisible({
		timeout: 20_000,
	})
	return panel
}

test.describe('Case detail — the task pane', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		// The case type's title is translated ({nl, en}) and OpenRegister
		// answers in the language asked for; ask in the browser's, so the
		// title read here is the one the page shows.
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
			extraHTTPHeaders: { 'Accept-Language': 'en-US,en' },
		})
		await context.close()
		token = await getRequestToken(api)
		// The pane this spec proves is the full profile's (`case-tasks`,
		// variant focus), the suite's baseline; the simple profile draws the
		// task table of board DqCaseTasks in its place.
		menuBefore = await pinMenuStructure(api, token, 'full')

		// `OCS-APIRequest` is not optional: without it Nextcloud's CSRF guard
		// answers a plain OCS GET with 412, which reads as "no session" rather
		// than as a missing header. case-parties.spec.ts sends the same header
		// against the same endpoint.
		const whoami = await api.get('/ocs/v2.php/cloud/user?format=json', {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(whoami.ok(), `whoami -> ${whoami.status()}`).toBeTruthy()
		currentUser = String((await whoami.json())?.ocs?.data?.id ?? '')
		expect(currentUser, 'the session must resolve to a user id').not.toBe('')

		// REUSE a seeded case type. The `case` schema is archival, so a case
		// cannot be deleted by a user; creating a case type here and removing
		// it in teardown would leave every case pointing at a type that is
		// gone, which reddens unrelated specs.
		const caseTypes = await adoptableCaseTypes(api)
		expect(
			caseTypes.length,
			'the instance must ship at least one PUBLISHED case type — adoptableCaseTypes() excludes drafts (isDraft !== false) and fixture-owned rows',
		).toBeGreaterThan(0)
		caseTypeId = objectId(caseTypes[0])
		// The card resolves `case.caseType` to this TITLE. Read it off the same
		// row the case is seeded against, so the assertion cannot drift from
		// whichever published type the instance happens to ship.
		linkCaseTypeTitle = String(
			(caseTypes[0] as any)?.title
				?? (caseTypes[0] as any)?.['@self']?.title
				?? '',
		).trim()

		// FOUR cases rather than one. Two of these tests COMPLETE a task, so
		// sharing a case would make every test after them depend on the order
		// they ran in — and an order dependency is the failure that reproduces
		// only on the second run.
		linkCaseTitle = `${RUN_PREFIX} Task pane link`
		const [readCase, completeCase, lastCase, linkCase] = await Promise.all([
			seedCase(api, token, {
				title: `${RUN_PREFIX} Task pane read`,
				caseType: caseTypeId,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Task pane complete`,
				caseType: caseTypeId,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Task pane last`,
				caseType: caseTypeId,
			}),
			// Seeded WITH a handler and a deadline: the card carries both, and a
			// case without them renders neither row, so a bare case could not tell
			// a working card from a broken one.
			seedCase(api, token, {
				title: linkCaseTitle,
				caseType: caseTypeId,
				assignee: LINK_CASE_HANDLER,
				deadline: LINK_CASE_DEADLINE,
			}),
		])
		readCaseId = objectId(readCase)
		completeCaseId = objectId(completeCase)
		lastCaseId = objectId(lastCase)
		linkCaseId = objectId(linkCase)

		readFirstTitle = `${RUN_PREFIX} read first task`
		readSecondTitle = `${RUN_PREFIX} read second task`
		completeFirstTitle = `${RUN_PREFIX} complete first task`
		completeSecondTitle = `${RUN_PREFIX} complete second task`
		lastTaskTitle = `${RUN_PREFIX} last open task`

		await seedTask(readCaseId, readFirstTitle, EARLIER_DUE, 'active')
		await seedTask(readCaseId, readSecondTitle, LATER_DUE)
		completeFirstUuid = await seedTask(
			completeCaseId,
			completeFirstTitle,
			EARLIER_DUE,
			'active',
		)
		await seedTask(completeCaseId, completeSecondTitle, LATER_DUE)
		await seedTask(lastCaseId, lastTaskTitle, EARLIER_DUE, 'active')
		linkTaskId = await seedTask(
			linkCaseId,
			`${RUN_PREFIX} link task`,
			EARLIER_DUE,
		)

		// The first task of each pair is picked up, so `available-actions`
		// answers `complete` for it. The second stays available on purpose:
		// what the pane offers has to follow the task's own state.
	})

	test.afterAll(async () => {
		if (!api) return
		await saveMenuStructure(api, token, menuBefore)
		// The tasks, one verb at a time. An engine task is NOT an OpenRegister
		// object, so `cleanupRunObjects` cannot see it however the prefix is
		// spelled, and the engine publishes no delete: `cancel` is the only
		// removal verb it has, and it terminates rather than erases.
		//
		// Failures are swallowed on purpose. A task the test already completed
		// or cancelled answers 409 to a second cancel, and a teardown that
		// throws on that would redden a run whose assertions all passed.
		for (const uuid of seededTaskUuids) {
			try {
				await api.post(`${FLOW_TASKS_BASE}/${uuid}/cancel`, {
					headers: {
						requesttoken: token,
						'OCS-APIRequest': 'true',
						'Content-Type': 'application/json',
					},
					data: {},
				})
			} catch {
				// Teardown is best effort; the next run's residue sweep is the
				// backstop.
			}
		}

		// The cases are archival and cannot be removed by a user; they carry
		// the family prefix, so global-setup's residue sweep takes them before
		// the next run rather than this teardown failing on a 403 it was never
		// going to win.
		await api.dispose()
	})

	// @e2e openspec/specs/task-management/spec.md#the-open-task-shows-its-buttons-on-the-case
	// @e2e task-management::the-open-task-shows-its-buttons-on-the-case
	test('the open task shows its lifecycle buttons on the case, with the next one listed under it', async ({
		page,
	}) => {
		const panel = await openTasksTab(page, readCaseId)

		// The EARLIEST due open task is the one in the pane.
		await expect(
			panel.locator('[data-testid="cn-tasks-widget-work-title"]'),
		).toHaveText(readFirstTitle, { timeout: 20_000 })

		// The buttons OpenRegister answers for an ACTIVE task. Their presence
		// is the whole change: they render on the case page, not two
		// navigations away, and they are bound to the task rather than to the
		// case (a pane wired to the case id renders none of them, because
		// `available-actions` answers an empty list for a case).
		await expect(panel.locator(COMPLETE_BUTTON)).toBeVisible({ timeout: 20_000 })
		await expect(panel.locator(CANCEL_BUTTON)).toBeVisible()

		// The second open task is listed under the pane, and it is NOT the one
		// carrying the buttons.
		const remaining = panel.locator('[data-testid="cn-tasks-widget-others"]')
		await expect(remaining).toContainText(readSecondTitle, { timeout: 20_000 })
		await expect(remaining).not.toContainText(readFirstTitle)
	})

	// @e2e openspec/specs/task-management/spec.md#completing-the-task-confirms-and-shows-the-next-one
	// @e2e task-management::completing-the-task-confirms-and-shows-the-next-one
	// @e2e case-dashboard-view::cdv-02c-task-completion-updates-progress
	// @e2e case-management::task-completed
	test('completing the task confirms it by name, stays on the case and shows the next task', async ({
		page,
	}) => {
		const panel = await openTasksTab(page, completeCaseId)
		await expect(
			panel.locator('[data-testid="cn-tasks-widget-work-title"]'),
		).toHaveText(completeFirstTitle, { timeout: 20_000 })

		const before = new URL(page.url()).pathname
		const answer = page.waitForResponse(
			(res) =>
				/\/api\/case-tasks\/[^/]+\/complete/.test(res.url())
				&& res.request().method() === 'POST',
		)
		await panel.locator(COMPLETE_BUTTON).click()

		// The completion route answers with the card notice (REQ: an action on
		// the case page answers with a card notice): a success, read as a
		// status, titled with the task it finished in the reader's language.
		const completion = await answer
		expect(completion.ok(), `complete -> ${completion.status()}`).toBeTruthy()
		const notice = (await completion.json())?.notice
		expect(notice?.variant).toBe('success')
		expect(notice?.role).toBe('status')
		expect(notice?.title).toMatch(
			new RegExp(
				`^(Task|Taak) ${completeFirstTitle.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')} (completed|afgerond)\\.$`,
			),
		)

		// The confirmation names the task that was finished. Without it the
		// press is indistinguishable from a press that did nothing.
		await expect(page.locator(SUCCESS_TOAST)).toContainText(completeFirstTitle, {
			timeout: 30_000,
		})

		// Still on the case. A completion that navigated to the task page
		// would satisfy every other assertion here and defeat the point.
		expect(new URL(page.url()).pathname).toBe(before)

		// The next open task takes its place.
		//
		// 🔴 THE BUTTONS NO LONGER FOLLOW THE TASK'S STATE, and this used to
		// assert that they did: a Pick up button on a task never claimed, and
		// no Complete beside it. The pane reads the engine now (dossiq#2408)
		// and offers Complete and Cancel task unconditionally, on purpose — the
		// engine decides whether a verb is legal and whether the caller may
		// invoke it, and refuses visibly with a message naming both, so
		// pre-judging availability client-side would be exactly the
		// duplicated authorization this migration removes. There is no
		// claim button on this surface unless the engine can claim (Claim,
		// gated on dossiq's capability probe), which is why the old assertion
		// could not pass and could not be repaired in place.
		//
		// The succession is the claim that survives: a DIFFERENT task, named,
		// with the pane's verbs on it.
		await expect(
			panel.locator('[data-testid="cn-tasks-widget-work-title"]'),
		).toHaveText(completeSecondTitle, { timeout: 30_000 })
		await expect(panel.locator(COMPLETE_BUTTON)).toBeVisible({
			timeout: 20_000,
		})
		await expect(panel.locator(CANCEL_BUTTON)).toBeVisible()

		// The write reached the server, not just the screen — READ FROM THE
		// TABLE THE PANE WRITES. This asked
		// `/api/objects/dossiq/caseTask` for a row seeded in the engine, so
		// `find()` answered undefined and `String(undefined)` compared
		// "undefined" to "completed": a real failure, but pointing at the
		// completion rather than at the read. The engine's states are CMMN's
		// and its own terminal flag is the claim.
		const stored = await api.get(`${FLOW_TASKS_BASE}/${completeFirstUuid}`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(
			stored.ok(),
			`read back task ${completeFirstUuid} -> ${stored.status()}`,
		).toBeTruthy()
		const completed = await stored.json()
		expect(String(completed?.state)).toBe('completed')
		expect(completed?.isTerminal).toBe(true)
	})

	// @e2e openspec/specs/task-management/spec.md#the-last-task-leaves-an-empty-pane
	// @e2e task-management::the-last-task-leaves-an-empty-pane
	test('the last task leaves the empty text, and View all shows it completed', async ({
		page,
	}) => {
		const panel = await openTasksTab(page, lastCaseId)
		await expect(
			panel.locator('[data-testid="cn-tasks-widget-work-title"]'),
		).toHaveText(lastTaskTitle, { timeout: 20_000 })

		await panel.locator(COMPLETE_BUTTON).click()
		await expect(page.locator(SUCCESS_TOAST)).toContainText(lastTaskTitle, {
			timeout: 30_000,
		})

		// A case with nothing open says so, rather than showing the task it
		// just finished or an empty box with no explanation.
		await expect(
			panel.locator('[data-testid="cn-tasks-widget-empty"]'),
		).toHaveText(EMPTY_PANE, { timeout: 30_000 })

		// View all still leads to the Tasks list scoped to THIS case, which is
		// where a finished task remains readable.
		await panel.locator('[data-testid="cn-tasks-widget-view-all"]').click()
		await expect
			.poll(() => new URL(page.url()).pathname, { timeout: 30_000 })
			.toMatch(/\/tasks$/)

		const row = page
			.locator('[data-testid="cn-object-row"]')
			.filter({ hasText: lastTaskTitle })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText(/completed|afgerond|voltooid/i)
	})

	// @e2e openspec/specs/task-management/spec.md#the-task-names-its-case-and-leads-back-to-it
	// @e2e task-management::the-task-names-its-case-and-leads-back-to-it
	test('TaskDetailView names its case and following the link opens the case', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/tasks/${linkTaskId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		// NOT `.cn-detail-page`. remove-casetask 2.1 retyped this page to
		// `type: "custom"` over TaskDetailView, because CnDetailPage binds a
		// register and a schema and the schema is going away. CnPageRenderer
		// mounts a custom page's component and nothing else, so the library
		// wrapper class is not in the DOM at all and a wait on it hangs for
		// the full timeout on a page that rendered correctly.
		await expect(page.locator(TASK_PAGE)).toBeVisible({
			timeout: 30_000,
		})

		// The case's TITLE, not its uuid. The TaskDetail page names its case in
		// the side column's Case card (manifest `sideColumn` `side-case`, a
		// facts widget reading the case by the task's objectUuid), with its
		// title on top and the "To the case" link below.
		const card = caseCard(page)
		await expect(card.getByTestId('cn-fact-case-title')).toHaveText(
			linkCaseTitle,
			{ timeout: 20_000 },
		)

		await card.getByTestId('cn-facts-link').click()
		await expect
			.poll(() => new URL(page.url()).pathname, { timeout: 30_000 })
			.toContain(`/cases/${linkCaseId}`)
		await expect(page.locator('.cn-detail-page')).toContainText(linkCaseTitle, {
			timeout: 30_000,
		})
	})

	// No citation, on purpose. This test used to carry
	// `task-management::the-task-names-its-case-and-leads-back-to-it` twice,
	// and every assertion in it survives a case link that is missing or points
	// at the wrong case, which is the whole of that scenario
	// (e2e-citation-integrity, audit group 3). The test above shows the title
	// as a link, follows it and lands on the case, and that is where the
	// scenario is proven. What this one guards is REQ-TASK-015's prose about
	// the card resolving the case, its type and its deadline, which no
	// scenario states.
	test('TaskDetailView carries the case identity, and does not repeat it as a raw row', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/tasks/${linkTaskId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		// NOT `.cn-detail-page`. remove-casetask 2.1 retyped this page to
		// `type: "custom"` over TaskDetailView, because CnDetailPage binds a
		// register and a schema and the schema is going away. CnPageRenderer
		// mounts a custom page's component and nothing else, so the library
		// wrapper class is not in the DOM at all and a wait on it hangs for
		// the full timeout on a page that rendered correctly.
		await expect(page.locator(TASK_PAGE)).toBeVisible({
			timeout: 30_000,
		})

		const card = caseCard(page)
		await expect(card).toBeVisible({ timeout: 20_000 })

		// The case's own reference, and its handler, both read off the CASE
		// rather than the task: the two have separate owners and separate
		// clocks, which is the whole reason for carrying them here.
		// The card's meta line reads the case number and its type; the owner
		// line reads the handler and the case's term.
		await expect(card.getByTestId('cn-fact-case-meta')).toContainText(
			RUN_PREFIX,
			{ timeout: 20_000 },
		)
		await expect(card.getByTestId('cn-fact-case-owner')).toContainText(
			`Case handler ${LINK_CASE_HANDLER}`,
		)

		// `case.caseType` is a $ref. A uuid here is the defect the card
		// exists to prevent, so assert the resolved TITLE.
		if (linkCaseTypeTitle !== '') {
			await expect(card.getByTestId('cn-fact-case-meta')).toContainText(
				linkCaseTypeTitle,
			)
		}

		// The deadline is the CASE's, formatted by the browser's locale, and
		// it is read back from the case rather than compared to the seed.
		// The seeded value does NOT survive: a case type with a statutory
		// term recalculates `deadline` on create, so asserting the seed
		// asserted this test's assumption instead of the app's behaviour.
		// Measured in CI: seeded 2026-11-02, rendered 11/5/2026.
		const seenCase = await showObject(api, 'case', linkCaseId)
		const actualDeadline = String(seenCase?.deadline ?? '').trim()
		if (actualDeadline !== '') {
			// The facts widget's `date` format: the medium date style.
			await expect(card.getByTestId('cn-fact-case-owner')).toContainText(
				new Date(actualDeadline).toLocaleDateString('en-US', {
					dateStyle: 'medium',
				}),
			)
		}

		// And the fact list below must NOT restate it. One relationship shown
		// twice, once as a resolved title and once as a uuid, reads as broken
		// data. This used to be asserted as "the Data widget has no Case
		// row", hidden by a manifest override; the Data widget is gone with
		// the retype, so asserting its absence is an assertion that cannot
		// fail. What CAN still go wrong is the fact list growing a case row,
		// so that is what is asserted: the case uuid appears nowhere in the
		// body, and the card is the only place the case is named.
		const facts = page.locator(TASK_PAGE)
		await expect(facts).toBeVisible({ timeout: 20_000 })
		await expect(facts).not.toContainText(linkCaseId)
		await expect(caseCard(page)).toHaveCount(1)
	})

	// No citation, on purpose. This test used to carry
	// `task-management::the-task-names-its-case-and-leads-back-to-it` twice
	// while asserting two section headings, so removing the case link
	// entirely left it green (e2e-citation-integrity, audit group 3). The
	// link is proven by the first TaskDetailView test above. The notes and
	// appointments sections have no scenario of their own to cite.
	test('TaskDetailView carries the task own notes and appointments', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/tasks/${linkTaskId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		// NOT `.cn-detail-page`. remove-casetask 2.1 retyped this page to
		// `type: "custom"` over TaskDetailView, because CnDetailPage binds a
		// register and a schema and the schema is going away. CnPageRenderer
		// mounts a custom page's component and nothing else, so the library
		// wrapper class is not in the DOM at all and a wait on it hangs for
		// the full timeout on a page that rendered correctly.
		await expect(page.locator(TASK_PAGE)).toBeVisible({
			timeout: 30_000,
		})

		// Both are leaves on the TASK, not on the parent case, and neither is
		// a `type: "integration"` widget any more. remove-casetask 2.1
		// replaced them with TaskNotesLeaf and TaskEventsLeaf, which read
		// openregister's task-anchored endpoints (`/api/flow-tasks/{uuid}/
		// notes` and `/events`, openregister#3594). The library's integration
		// widgets could not follow: both build an object URL from a register,
		// a schema and an object id, and an engine task has none of the three.
		// The assertion stays on the section heading rather than on a row
		// inside it, because an empty task legitimately has neither.
		await expect(
			page.getByRole('heading', { name: 'Notes', exact: true }),
		).toBeVisible({ timeout: 20_000 })
		await expect(
			page.getByRole('heading', { name: 'Appointments', exact: true }),
		).toBeVisible({ timeout: 20_000 })
	})
})
