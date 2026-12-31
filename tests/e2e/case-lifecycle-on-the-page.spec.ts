/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case's own state, driven from the case page.
 *
 * Everything here is a seam no unit test reaches: the manifest declares a
 * configured `stages` widget and four open-modal actions, the widget talks to
 * OpenRegister's lifecycle, dossiq answers that through CaseActionProvider off
 * its own transition engine, and the engine writes back through OpenRegister.
 * A vitest can check that the declarations agree; only a browser can show that
 * a handler clicking a stage moves the case.
 *
 * 🔴 THE SURFACE CHANGED AND SO DID THIS FIXTURE. There is no transition strip
 * any more: Ruben ruled on 2026-09-12 that clicking a status in the timeline
 * sets that status. A timeline is keyed on the STATUS a move leads to, not on
 * the move, and `actionsByTarget` keeps the FIRST action per target. dossiq's
 * workflow templates name transitions, and two of them may lead to the same
 * status, so a fixture that pointed a guarded move and an open move at one
 * status would show the open one and say nothing about the guard. That is a
 * real property of the new surface, not a test problem, and it is written up
 * in the PR that made this change. The fixture below gives every guarded or
 * role-filtered move its own target status, so the claim each scenario makes
 * is still the claim this file measures. It also makes the blocked case
 * visible at all: a refused move that shared a target with an open one would
 * be hidden behind the open one whatever the widget does with `blocked`.
 *
 * 🔴 FOUR TESTS HERE CANNOT PASS YET, AND THE REASON IS NOT IN THIS APP.
 * OpenRegister's provider lifecycle mode is READ-ONLY: `deriveActions()` asks
 * the provider, so `available-actions` answers a case's real guarded moves and
 * the timeline renders them correctly, but `applyTransition()` has no provider
 * branch and `LifecycleActionProviderInterface` declares no `execute()`. So a
 * POST of an action the provider published is refused with
 * `Transition "<action>" is not declared on this schema.` and the case does not
 * move. Measured on CI run 34708664089 shard 1; the failure screenshot shows
 * that sentence in the timeline with the case still on its original status.
 * Filed as ConductionNL/openregister#3679.
 *
 * These tests are LEFT FAILING on purpose. Every workaround available here is
 * worse than the red: a static `transitions` map defeats the reason provider
 * mode exists, `{ kind: 'field' }` writes the status with nothing validating
 * it, and skipping the tests would turn a broken gesture into a green run.
 * They describe what the page is meant to do and they will pass the day the
 * write path lands.
 *
 * WHY THE FIXTURE BUILDS ITS OWN STATE MACHINE rather than calling
 * `seedStateMachine`: that helper's workflow carries no role guard, its case
 * type has no `suspensionAllowed` / `extensionAllowed` / `extensionPeriod` /
 * `initialStatus`, and it seeds no result types. Five of the ten scenarios
 * below turn on exactly those fields, so the machine is built here and the
 * shared helper is left alone for the specs that want the simpler one.
 *
 * ASSERT IDS, NOT LABELS. Nothing forces the language of the E2E instance, so
 * every locator is a `data-testid` or a role, and the only text asserted is
 * text this fixture itself seeded (which carries RUN_PREFIX and is therefore
 * the same in either locale).
 *
 * WHERE A `data-testid` ON AN NcTextArea LANDS: on the `<textarea>` itself,
 * not on a wrapper. The component sets `inheritAttrs: false` and merges
 * `$attrs` onto the control, so `getByTestId(id)` IS the field and reaching
 * for a `textarea` under it searches inside an element that has no children.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import {
	caseActOption,
	clickHeaderAction,
	PAGE_LOAD,
	trackDossiqErrors,
} from './helpers/nav.ts'

/** A day in milliseconds, for the extension arithmetic. */
const DAY = 24 * 60 * 60 * 1000

/**
 * A planned end date about 30 days out, on a Wednesday that is off the
 * fixed-date public holidays, as is the same date 14 days on.
 *
 * The extension test expects the end date to move by exactly the case type's
 * 14 days, and the Algemene termijnenwet moves a term that ends on a Saturday,
 * Sunday or public holiday to the next working day. Seeded at "today + 30",
 * the test went red on every day that put both dates on a weekend (on
 * 10 Dec 2026 the case ended Saturday 9 Jan, the extension ran to Monday
 * 25 Jan, and the term moved 16 days, which is the law and not a bug).
 *
 * @return The date as `YYYY-MM-DD`.
 */
function weekdayEnd(): string {
	const holidays = ['01-01', '04-27', '05-05', '12-25', '12-26']
	let t = Date.now() + 30 * DAY
	const iso = (ms: number) => new Date(ms).toISOString().slice(0, 10)
	while (
		new Date(t).getUTCDay() !== 3
		|| holidays.includes(iso(t).slice(5))
		|| holidays.includes(iso(t + 14 * DAY).slice(5))
	) {
		t += DAY
	}
	return iso(t)
}

/**
 * Open the one lifecycle menu on the case page.
 *
 * Since lifecycle-acts-on-the-case there is one entry in the header actions
 * bar, `case-lifecycle-menu`, and the acts live inside the dialog it opens.
 * The four header actions that used to be here are folded into it.
 *
 * @param page The page under test.
 * @spec openspec/specs/case-management/spec.md
 */
async function openLifecycleMenu(page: Page) {
	await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
	await expect(page.getByTestId('case-acts-list')).toBeVisible({
		timeout: 25_000,
	})
}

/**
 * Open the menu and choose one act out of it.
 *
 * It asserts the entry is ENABLED before clicking, which presence alone no
 * longer proves: a refused act is listed, disabled, with its reason, so a
 * click on a disabled entry would do nothing and the failure would land on
 * whatever came after it.
 *
 * @param page The page under test.
 * @param act  The act id, as the menu renders it.
 * @spec openspec/specs/case-management/spec.md
 */
async function pickAct(page: Page, act: string) {
	await openLifecycleMenu(page)
	const entry = caseActOption(page, act)
	await expect(entry).toBeVisible({ timeout: 25_000 })
	await expect(entry).toBeEnabled()
	await entry.click()
}

/** Transition ids the seeded workflow template declares. */
const T = {
	start: 'lc-start',
	send_back: 'lc-send-back',
	approve: 'lc-approve',
	close: 'lc-close',
	needsDoc: 'lc-needs-doc',
}

/** The document type the guarded transition asks for and no case has. */
const REQUIRED_DOC = `${RUN_PREFIX}-besluitnota`

let statusReceived = ''
let statusProgress = ''
let statusHeld = ''
let statusDone = ''
let caseTypeId = ''
let resultGranted = ''

/** One case per scenario, so no test depends on another's writes. */
const cases: Record<string, string> = {}

test.describe('Case lifecycle on the case page', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Lifecycle`,
			identifier: `${RUN_PREFIX.toLowerCase()}-lifecycle`,
			description:
				'Throwaway caseType for the case-lifecycle-on-the-page e2e layer.',
			processingDeadline: 'P30D',
			suspensionAllowed: true,
			extensionAllowed: true,
			extensionPeriod: 'P14D',
		})
		caseTypeId = objectId(caseType)

		const mk = async (name: string, order: number, isFinal: boolean) =>
			objectId(
				await createObject(api, token, 'statusType', {
					name: `${RUN_PREFIX} ${name}`,
					caseType: caseTypeId,
					order,
					isFinal,
				}),
			)
		statusReceived = await mk('Ontvangen', 1, false)
		statusProgress = await mk('In behandeling', 2, false)
		// The target the two FILTERED moves lead to, and nothing else does. A
		// stage is disabled exactly when no action reaches it, so a guarded or
		// role-hidden move only shows as a refusal when it owns its target.
		statusHeld = await mk('Aangehouden', 3, false)
		statusDone = await mk('Afgehandeld', 4, true)

		// The initial status can only be named once the statuses exist, and
		// reopen refuses without it (`initial_status_not_configured`).
		await updateObject(api, token, 'caseType', caseTypeId, {
			initialStatus: statusReceived,
		})

		resultGranted = objectId(
			await createObject(api, token, 'resultType', {
				name: `${RUN_PREFIX} Verleend`,
				caseType: caseTypeId,
			}),
		)
		await createObject(api, token, 'resultType', {
			name: `${RUN_PREFIX} Geweigerd`,
			caseType: caseTypeId,
		})

		await createObject(api, token, 'workflowTemplate', {
			title: `${RUN_PREFIX} Lifecycle workflow`,
			caseType: caseTypeId,
			isActive: true,
			isDraft: false,
			version: 1,
			transitions: JSON.stringify([
				{
					id: T.start,
					label: `${RUN_PREFIX} Start behandeling`,
					fromStatus: statusReceived,
					toStatus: statusProgress,
					guards: [],
				},
				{
					id: T.send_back,
					label: `${RUN_PREFIX} Terugsturen`,
					fromStatus: statusProgress,
					toStatus: statusReceived,
					guards: [],
				},
				{
					// A roleGuard mismatch is SILENT: the engine drops the
					// transition from the list rather than offering a button that
					// refuses. Playwright signs in as admin, who is in no group
					// named after this role.
					id: T.approve,
					label: `${RUN_PREFIX} Goedkeuren`,
					fromStatus: statusProgress,
					toStatus: statusHeld,
					guards: [
						{
							type: 'roleGuard',
							allowedRoles: [`${RUN_PREFIX}-afdelingshoofd`],
						},
					],
				},
				{
					id: T.close,
					label: `${RUN_PREFIX} Afhandelen`,
					fromStatus: statusProgress,
					toStatus: statusDone,
					guards: [],
				},
				{
					// A FAILING but visible guard: the stage renders, disabled,
					// with the guard's own sentence beside it. It is published
					// with `blocked: true` by CaseActionProvider, so the widget
					// never has to decide; a stage nothing reaches is disabled
					// by construction.
					id: T.needsDoc,
					label: `${RUN_PREFIX} Besluit nemen`,
					fromStatus: statusReceived,
					toStatus: statusHeld,
					guards: [
						{ type: 'requiredDocument', documentType: REQUIRED_DOC },
					],
				},
			]),
		})

		const seed = async (key: string, status: string, resultTypeId?: string) => {
			// Created in its lifecycle's initial state, THEN moved to this run's
			// status: OpenRegister refuses a create that sets any other state
			// ("A new object starts in <initial>; <status> cannot be set when it
			// is created", 422), and a plain save may only follow an edge, so
			// seedCase moves it the administrator's way.
			const row = await seedCase(api, token, {
				title: `${RUN_PREFIX} ${key}`,
				caseType: caseTypeId,
				startDate: new Date().toISOString().slice(0, 10),
				plannedEndDate: weekdayEnd(),
				status,
				...(resultTypeId ? { resultTypeId } : {}),
			})
			cases[key] = objectId(row)
		}
		await seed('advance', statusReceived)
		await seed('guard', statusReceived)
		await seed('stepper', statusProgress)
		await seed('roles', statusProgress)
		await seed('close', statusProgress)
		await seed('noresult', statusProgress)
		await seed('closed', statusDone, resultGranted)
		await seed('suspend', statusReceived)
		await seed('extend', statusReceived)

		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	/**
	 * Open one case and wait for the strip to have answered.
	 *
	 * @param page The Playwright page.
	 * @param key  Which seeded case to open.
	 */
	const openCase = async (page: any, key: string) => {
		await page.goto(`/apps/${REGISTER}/cases/${cases[key]}`, PAGE_LOAD)
		await expect(page.getByTestId('cn-stages-widget')).toBeVisible({
			timeout: 30_000,
		})
		// NO STATUS PILL TO WAIT FOR. The identity row's Status tile (the
		// library `stat` tile in badge mode) was removed in 353a31777, which
		// left the case number, the case type and the deadline in the KPI row
		// and moved the status onto the stages widget awaited above. Waiting
		// for `cn-stat-widget-badge` timed out on every case this file opens.
	}

	/**
	 * One stage of the timeline, by the status it leads to.
	 *
	 * The timeline is keyed on the STATUS, which is what makes clicking it the
	 * gesture: a transition id would be a name for a move, and a person reads
	 * the place they are moving the case to.
	 *
	 * @param page The Playwright page.
	 * @param statusId The statusType uuid.
	 */
	const stage = (page: any, statusId: string) =>
		page.getByTestId(`cn-stages-widget-stage-${statusId}`)

	/**
	 * What the timeline says under one stage: the move's own note, or the
	 * guard's refusal.
	 *
	 * @param page The Playwright page.
	 * @param statusId The statusType uuid.
	 */
	const stageReason = (page: any, statusId: string) =>
		page.getByTestId(`cn-stages-widget-reason-${statusId}`)

	/**
	 * The library's transition dialog. CnTransitionInputDialog marks its
	 * modal with `data-testid-modal`, the content with `cn-modal`.
	 *
	 * @param page The Playwright page.
	 */
	const transitionDialog = (page: any) =>
		page.locator('[data-testid-modal="cn-transition-input-dialog"]')

	/**
	 * Pick a result type in the transition dialog. The result is picked from
	 * the case type's result types (a select), not typed as an id.
	 *
	 * @param page   The Playwright page.
	 * @param dialog The open dialog.
	 * @param name   The end of the result type's name.
	 */
	const pickResult = async (page: any, dialog: any, name: string) => {
		await dialog
			.getByTestId('cn-transition-input-resultType')
			.locator('input, .vs__dropdown-toggle')
			.first()
			.click()
		await page
			.locator('[role="option"]')
			.filter({ hasText: name })
			.first()
			.click()
	}

	/**
	 * The stage row of the timeline, by the status it leads to.
	 *
	 * The suite's baseline is menu_structure=full (ci-seed.sh sets it), and
	 * there the case page draws `case-stages` from manifest.json: the vertical
	 * timeline (CnStagesWidget without a `variant`, so CnTimelineStages). Each
	 * stage is a `.cn-timeline-stages__stage` row carrying the state class
	 * (`--completed`, `--current`, `--upcoming`), `aria-current="step"` on the
	 * current one and `aria-disabled="true"` on a move that is refused, and it
	 * is the row that takes the click. The stage testid sits on the label
	 * inside it. The `bars` variant (with `cn-stages-widget-bar-<id>`) is only
	 * the simple structure's layout (menu-layout.simple.json), which this
	 * suite does not run on.
	 *
	 * @param page The Playwright page.
	 * @param statusId The statusType uuid.
	 */
	const stageControl = (page: any, statusId: string) =>
		page
			.getByTestId('cn-stages-widget')
			.locator('.cn-timeline-stages__stage')
			.filter({ has: page.getByTestId(`cn-stages-widget-stage-${statusId}`) })

	/**
	 * One stage's row, which carries the state class and `aria-current`.
	 *
	 * @param page The Playwright page.
	 * @param statusId The statusType uuid.
	 */
	const stageStep = stageControl

	// @e2e openspec/specs/status-transition-engine/spec.md#display-available-transitions-on-case-detail
	test('the timeline offers only the moves this user may make', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		await openCase(page, 'roles')

		// EVERY stage renders, because the timeline is the process and not the
		// list of next steps. What changes is which of them can be chosen.
		await expect(stage(page, statusReceived)).toBeVisible({ timeout: 20_000 })
		await expect(stage(page, statusHeld)).toBeVisible()

		// Any role may send the case back, so that stage is live.
		await expect(stageControl(page, statusReceived)).not.toHaveAttribute(
			'aria-disabled',
			'true',
		)
		// Only an Afdelingshoofd may approve, and Playwright signs in as admin,
		// who is in no group named after that role. The engine DROPS a
		// role-hidden transition rather than publishing it blocked, so nothing
		// reaches this stage and it is disabled with the configured reason.
		await expect(stageControl(page, statusHeld)).toHaveAttribute(
			'aria-disabled',
			'true',
		)
		expect(errors, errors.join('\n')).toEqual([])
	})

	// @e2e openspec/specs/status-transition-engine/spec.md#no-transitions-available
	test('a closed case offers no move at all', async ({ page }) => {
		await openCase(page, 'closed')

		// The timeline still draws the whole process, with the final stage
		// current. Nothing on it can be chosen, because the engine offers no
		// transition out of a terminal status and a stage no action reaches is
		// disabled by construction.
		await expect(stage(page, statusDone)).toBeVisible({ timeout: 20_000 })
		for (const target of [statusReceived, statusProgress, statusHeld]) {
			await expect(stageControl(page, target)).toHaveAttribute(
				'aria-disabled',
				'true',
			)
		}

		// 🔴 THE CLOSED MARKER IS GONE, and this assertion is what says so on
		// purpose rather than by omission. The strip printed "This case is
		// closed" beside its buttons; the timeline says it by putting the case
		// on a final stage with nowhere to go. Nothing else on the page prints
		// that sentence, so asserting its absence keeps a second one from
		// quietly reappearing.
		await expect(page.getByTestId('case-closed-marker')).toHaveCount(0)
	})

	// @e2e openspec/specs/status-transition-engine/spec.md#a-handler-advances-a-case
	// @e2e case-management::cm-07d-status-timeline-clickable-for-status-change
	test('a handler advances the case by clicking the next stage', async ({
		page,
		request,
	}) => {
		await openCase(page, 'advance')

		// One click and the move is taken. A transition that declares no
		// `inputs` asks nothing first: the strip used to open a dialog for a
		// comment on every move, and the comment field went with it.
		await stageControl(page, statusProgress).click()

		// The record moved.
		const token = await getRequestToken(request)
		expect(token).not.toBe('')
		// The click posts the move; read the record once it has landed.
		await expect
			.poll(
				async () =>
					(await showObject(request, 'case', cases.advance)).status,
				{
					timeout: 20_000,
					message: 'the record moved',
				},
			)
			.toBe(statusProgress)

		// The transition history holds the move, with the signed-in user as actor.
		// `StatusTransitionController::history()` carries `@NoAdminRequired` and
		// NOT `@NoCSRFRequired`, so the token harvested above is not decoration:
		// without it Nextcloud's CSRF guard answers this GET with 412 before the
		// controller runs, and the body still parses as JSON.
		const history = await request.get(
			`/index.php/apps/${REGISTER}/api/case/${cases.advance}/transition-history`,
			{ headers: { requesttoken: token, 'OCS-APIRequest': 'true' } },
		)
		expect(history.status()).toBe(200)
		const rows =
			(await history.json()).history
			?? (await history.json()).transitions
			?? []
		expect(JSON.stringify(rows)).toContain(statusProgress)

		// And the timeline shows the NEW stage as current without a reload: the
		// widget moves its own marker and fires cn:page:refresh, then re-reads
		// which stages the case can reach from where it now is.
		await expect(stageStep(page, statusProgress)).toHaveAttribute(
			'aria-current',
			'step',
			{ timeout: 20_000 },
		)
		// Send back is offered from the new status, and was not from the old.
		await expect(stageControl(page, statusReceived)).not.toHaveAttribute(
			'aria-disabled',
			'true',
			{ timeout: 20_000 },
		)
	})

	// @e2e openspec/specs/status-transition-engine/spec.md#required-document-guard-evaluation
	// @e2e status-transition-engine::a-failed-guard-keeps-the-case-where-it-is
	test('a failed guard disables the button and names what is missing', async ({
		page,
		request,
	}) => {
		// 🔴 THE REFUSAL MOVED AHEAD OF THE POST, AND THE SPEC ALWAYS ASKED FOR
		// THAT. `Scenario: Required document guard evaluation` reads "the
		// transition button SHALL be disabled" and "SHALL display: Vereist
		// document ontbreekt: Besluit". This test used to click the button,
		// confirm the dialog and read the error out of the failed response,
		// which is the behaviour the spec did NOT describe.
		//
		// It also anchored at `#a-failed-guard-keeps-the-case-where-it-is`,
		// which matches no scenario in that spec, so the anchor pointed at
		// nothing while looking like coverage.
		await openCase(page, 'guard')

		// The guarded move leads to Aangehouden and nothing else does, so the
		// stage carries that move's verdict rather than a neighbour's.
		await expect(stage(page, statusHeld)).toBeVisible({ timeout: 15_000 })

		// The reason stays beside the gesture, which is the point of putting
		// the gesture on the stage. CaseActionProvider publishes the guard's
		// own `failureMessage` as the action's `description`, and the widget
		// prints an action's description under its stage.
		const reason = stageReason(page, statusHeld)
		await expect(reason).toBeVisible({ timeout: 15_000 })
		await expect(reason).toContainText(REQUIRED_DOC)

		// THE STAGE IS DISABLED, BEFORE THE CLICK. CaseActionProvider publishes
		// the refused move with `blocked: true`, and @conduction/nextcloud-vue
		// 2.50's `stageAccess()` reads that flag, so the refusal is drawn
		// rather than met. 2.49 did not, and this assertion is the difference:
		// a refused move used to render enabled and answer with an error after
		// the post was attempted.
		await expect(stageControl(page, statusHeld)).toHaveAttribute(
			'aria-disabled',
			'true',
		)

		// And a click on it SAYS something rather than doing nothing. A
		// disabled control that answers silence reads as broken, which is why
		// CnTimelineStages emits `stageBlocked` for a disabled stage instead of
		// swallowing the click.
		// Forced: Playwright never clicks an `aria-disabled` control by itself,
		// and clicking the disabled stage is the point here.
		await stageControl(page, statusHeld).click({ force: true })
		const blocked = page.getByTestId('cn-stages-widget-blocked')
		await expect(blocked).toBeVisible({ timeout: 20_000 })
		await expect(blocked).toContainText(REQUIRED_DOC)

		// And the case has not moved, which is what the refusal is FOR. A
		// disabled stage that posted anyway would pass every assertion above.
		// `onStageClick` refuses a blocked move as well, so no path through the
		// widget reaches the POST, and OpenRegister re-validates it regardless.
		const unmoved = await showObject(request, 'case', cases.guard)
		expect(unmoved.status).toBe(statusReceived)
	})

	// @e2e openspec/specs/status-transition-engine/spec.md#a-final-transition-records-a-result
	test('closing the case records the result that was picked', async ({
		page,
		request,
	}) => {
		await openCase(page, 'close')
		await stageControl(page, statusDone).click()

		// A closing edge asks for `resultType` as a required input: OpenRegister
		// lists the edge and asks its guard (CaseEdgeGuard, as a
		// LifecycleInputsInterface) what the move asks for, which answers the
		// case type's results as options. So the library's shared transition
		// dialog offers them in a picker before it posts.
		const dialog = transitionDialog(page)
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await pickResult(page, dialog, 'Verleend')
		await page.getByTestId('cn-transition-input-confirm').click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		const closed = await showObject(request, 'case', cases.close)
		expect(closed.status).toBe(statusDone)
		expect(closed.result, 'a closed case carries a result').toBeTruthy()

		const result = await showObject(request, 'result', String(closed.result))
		expect(String(result.resultType ?? result.type ?? '')).toBe(resultGranted)
	})

	// @e2e openspec/specs/status-transition-engine/spec.md#no-result-no-close
	test('the confirm button stays disabled until a result is picked', async ({
		page,
		request,
	}) => {
		await openCase(page, 'noresult')
		await stageControl(page, statusDone).click()

		await expect(transitionDialog(page)).toBeVisible({
			timeout: 15_000,
		})
		await expect(page.getByTestId('cn-transition-input-resultType')).toBeVisible(
			{ timeout: 15_000 },
		)
		// The input is declared `required: true`, so the dialog's own confirm
		// stays disabled. The question is asked before the post rather than the
		// refusal being met after it.
		await expect(page.getByTestId('cn-transition-input-confirm')).toBeDisabled()

		const still = await showObject(request, 'case', cases.noresult)
		expect(still.status).toBe(statusProgress)
	})

	// @e2e openspec/specs/status-transition-engine/spec.md#suspend-then-resume
	test('a case can be suspended and resumed from the Actions menu', async ({
		page,
		request,
	}) => {
		// 🔴 THE SUSPENDED MARKER IS GONE FROM THE PAGE, and this test says so
		// rather than quietly asserting less. The transition strip carried it,
		// and the strip went with Ruben's 2026-09-12 ruling. It cannot be a
		// configured tile: a `stat` tile's `overrides` test the LOADED RECORD,
		// and suspension is derived from the case's `activity` journal by
		// GET /api/case/{id}/lifecycle, so no property of the case says it.
		//
		// The GESTURE still has a home, which is what this scenario is about:
		// `case-lifecycle-menu` is the header action, and
		// CaseLifecycleMenuDialog reads /available-transitions, /lifecycle and
		// /acts before it offers anything, so Resume on a case that is not
		// suspended is shown disabled with the server's own sentence. This
		// comment used to name `case-resume` and CaseLifecycleActionDialog,
		// and neither existed: the action had never been declared and the
		// dialog was opened by nobody. It is retired. What is lost is the marker and the second
		// Resume button that sat in front of the handler; the state is asserted
		// against the endpoint here, because that is now the only place it is
		// visible at all.
		await openCase(page, 'suspend')

		await pickAct(page, 'suspend')
		const dialog = page.getByTestId('case-acts-dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		// The reason is required: the button says so by staying disabled.
		await expect(page.getByTestId('case-acts-confirm')).toBeDisabled()
		await dialog.getByTestId('case-act-reason-input').fill('Awb 4:5 e2e')
		await page.getByTestId('case-acts-confirm').click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		/**
		 * What the case's own lifecycle endpoint says about it.
		 *
		 * @return The `suspended` flag, or null when the read failed.
		 */
		const suspended = async () => {
			const res = await request.get(
				`/index.php/apps/${REGISTER}/api/case/${cases.suspend}/lifecycle`,
				{ headers: { 'OCS-APIRequest': 'true' } },
			)
			if (res.status() !== 200) {
				return null
			}
			return (await res.json()).suspended
		}

		await expect
			.poll(suspended, {
				timeout: 25_000,
				message: 'the case reads as suspended after the gesture',
			})
			.toBe(true)

		// And no marker anywhere on the page. Asserting the absence keeps a
		// second one from reappearing without the reasoning above being read.
		await expect(page.getByTestId('case-suspended-marker')).toHaveCount(0)

		await pickAct(page, 'resume')
		const resumeDialog = page.getByTestId('case-acts-dialog')
		await expect(resumeDialog).toBeVisible({ timeout: 15_000 })
		await resumeDialog.getByTestId('case-act-reason-input').fill('Hervat e2e')
		await page.getByTestId('case-acts-confirm').click()
		await expect(resumeDialog).toHaveCount(0, { timeout: 25_000 })

		await expect
			.poll(suspended, {
				timeout: 25_000,
				message: 'the case reads as running again',
			})
			.toBe(false)
	})

	// @e2e openspec/specs/status-transition-engine/spec.md#extend-the-term
	test('extending the term moves the end date by the case type period', async ({
		page,
		request,
	}) => {
		const before = await showObject(request, 'case', cases.extend)
		const beforeEnd = Date.parse(
			String(before.plannedEndDate ?? before.deadline ?? ''),
		)
		expect(
			Number.isFinite(beforeEnd),
			'the seeded case has an end date to move',
		).toBe(true)

		await openCase(page, 'extend')
		await pickAct(page, 'extend')
		const dialog = page.getByTestId('case-acts-dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await dialog.getByTestId('case-act-reason-input').fill('Awb 4:14 e2e')
		await page.getByTestId('case-acts-confirm').click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		// `plannedEndDate` is the field the extension writes. `deadline` is
		// COMPUTED by OpenRegister from the case type's duration and does not
		// move with a per-case extension, so asserting it would assert the
		// wrong number.
		await expect
			.poll(
				async () => {
					const after = await showObject(request, 'case', cases.extend)
					return Math.round(
						(Date.parse(String(after.plannedEndDate)) - beforeEnd) / DAY,
					)
				},
				{
					timeout: 25_000,
					message: 'the end date moves by the case type extensionPeriod',
				},
			)
			.toBe(14)

		const after = await showObject(request, 'case', cases.extend)
		expect(Number(after.extensionCount ?? 0)).toBe(
			Number(before.extensionCount ?? 0) + 1,
		)
	})

	// @e2e openspec/specs/status-transition-engine/spec.md#reopen-a-closed-case
	test('reopening a closed case returns it to the first status', async ({
		page,
		request,
	}) => {
		// The Reopen action is gated on `case.isFinalStatus`, which OpenRegister
		// MATERIALISES from the linked statusType's isFinal. Asserting it first
		// says which half broke when the button does not appear.
		const closed = await showObject(request, 'case', cases.closed)
		expect(closed.isFinalStatus, 'OpenRegister materialises isFinalStatus').toBe(
			true,
		)

		await openCase(page, 'closed')
		// Stepped rather than done through `pickAct`, because what this test is
		// about is that Reopen is ENABLED on a closed case. Since
		// lifecycle-acts-on-the-case a refused act is still LISTED, disabled
		// with its reason, so presence no longer proves the gate let it
		// through and the enabled state is the assertion that does.
		await openLifecycleMenu(page)
		const reopen = caseActOption(page, 'reopen')
		await expect(reopen).toBeVisible({ timeout: 25_000 })
		await expect(reopen).toBeEnabled()
		await reopen.click()

		const dialog = page.getByTestId('case-acts-dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await dialog.getByTestId('case-act-reason-input').fill('Heropend e2e')
		await page.getByTestId('case-acts-confirm').click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		await expect
			.poll(
				async () => (await showObject(request, 'case', cases.closed)).status,
				{
					timeout: 25_000,
					message: 'the case returns to its type initial status',
				},
			)
			.toBe(statusReceived)
		const reopened = await showObject(request, 'case', cases.closed)
		expect(reopened.isFinalStatus).toBe(false)
	})

	// @e2e openspec/specs/case-dashboard-view/spec.md#the-current-step-is-marked
	test('the timeline marks the step the case is in', async ({ page }) => {
		await openCase(page, 'stepper')
		const widget = page.getByTestId('cn-stages-widget')
		await expect(widget).toBeVisible({ timeout: 25_000 })

		const stages = widget.locator('.cn-timeline-stages__stage')
		// Four, in the case type's `order`: the stage list is the PROCESS, not
		// the moves on offer, which is why a role-hidden target still renders.
		await expect(stages).toHaveCount(4, { timeout: 25_000 })
		await expect(stages.nth(0)).toHaveClass(
			/cn-timeline-stages__stage--completed/,
		)
		await expect(stages.nth(1)).toHaveClass(/cn-timeline-stages__stage--current/)
		await expect(stages.nth(2)).toHaveClass(
			/cn-timeline-stages__stage--upcoming/,
		)
		await expect(stages.nth(3)).toHaveClass(
			/cn-timeline-stages__stage--upcoming/,
		)
		// The active stage is the one a screen reader is told about.
		await expect(widget.locator('[aria-current="step"]')).toHaveCount(1)
	})

	// @e2e openspec/specs/case-dashboard-view/spec.md#the-stepper-follows-a-transition
	test('the timeline follows its own move without a reload', async ({ page }) => {
		await openCase(page, 'stepper')
		const stages = page
			.getByTestId('cn-stages-widget')
			.locator('.cn-timeline-stages__stage')
		await expect(stages.nth(1)).toHaveClass(
			/cn-timeline-stages__stage--current/,
			{
				timeout: 25_000,
			},
		)

		await stageControl(page, statusDone).click()
		const dialog = transitionDialog(page)
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await pickResult(page, dialog, 'Verleend')
		await page.getByTestId('cn-transition-input-confirm').click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		// No page.goto. The widget shows the new stage at once, fires
		// cn:page:refresh so the page re-reads the case, and re-reads which
		// stages the case can reach from where it now is.
		await expect(stages.nth(3)).toHaveClass(
			/cn-timeline-stages__stage--current/,
			{
				timeout: 25_000,
			},
		)
		await expect(stages.nth(1)).toHaveClass(
			/cn-timeline-stages__stage--completed/,
		)
	})
})
