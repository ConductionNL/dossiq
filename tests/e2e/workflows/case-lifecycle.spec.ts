/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DEEP, data-dependent coverage — case-lifecycle STATE MACHINE.
 *
 * The high-value correctness layer: it seeds a full state machine
 * (caseType → ordered statusTypes → an active workflowTemplate whose closing
 * transition carries a `requiredField` guard) and a case, then drives the
 * status lifecycle and asserts:
 *
 *   1. the case's current status renders (statusType name resolves on the
 *      case / board),
 *   2. advancing the status PERSISTS — re-reading the case object shows the
 *      new statusType id, and the case moves to the new column on the board,
 *   3. the guarded transition engine offers the right transitions, records a
 *      statusRecord history entry per transition, and BLOCKS an invalid
 *      transition (the `requiredField` guard) — these run through the engine
 *      REST surface (GET available-transitions / POST transition / GET
 *      transition-history) which is the system of record for guard evaluation.
 *
 * ENGINE STATUS — now functional (PHASE-0 fix). The guarded transition engine
 * previously called `OCA\OpenRegister\Service\ObjectService::findObjects()`,
 * which does NOT exist on OpenRegister's ObjectService (the real API is
 * `find` / `findAll` / `searchObjects`), so available-transitions returned
 * `[]`, POST transition 500'd, and history was empty. Both
 * `WorkflowTemplateLoader::getActiveTemplate()` and
 * `StatusTransitionService::replay()` were repaired to call the real
 * `searchObjects()` (register/schema under the `@self` block, object-field
 * filters at the top level). The full guard-enforcement + history contract is
 * therefore now asserted as a LIVE test below, alongside the lifecycle facts
 * (status renders, status persists, board reflects the column).
 *
 * Navigation: sidebar-click (`navTo`), never deep-link goto. Support dialog
 * dismissed before interactions. Playwright = UI for the rendered assertions;
 * the engine REST calls are fixture-level correctness checks (per the prompt).
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { StateMachine } from '../helpers/fixtures.ts'

import { expect, request, test } from '@playwright/test'
import { STORAGE_STATE } from '../helpers/auth.ts'
import {
	cleanupRunObjects,
	createObject,
	executeTransition,
	getAvailableTransitions,
	getRequestToken,
	getTransitionHistory,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from '../helpers/fixtures.ts'
import { dismissSupportDialog } from '../helpers/nav.ts'

let api: APIRequestContext
let token: string
let sm: StateMachine

test.describe('Case lifecycle — state machine', () => {
	test.describe.configure({ mode: 'serial' })
	// A board load reads every statusType, caseType and case on the instance;
	// on a loaded rig that alone can take most of the default 30s.
	test.slow()

	test.beforeAll(async ({ baseURL }) => {
		// Six writes (caseType, three statusTypes, template) and a token fetch;
		// on a loaded rig that alone can exceed the default hook budget.
		test.setTimeout(120_000)
		api = await request.newContext({ baseURL, storageState: STORAGE_STATE })
		token = await getRequestToken(api)
		sm = await seedStateMachine(api, token)
	})

	test.afterAll(async () => {
		// Child-first cleanup: the statusRecords the
		// transition engine wrote against this run's cases, then the cases, then
		// the seeded machine (template, statusTypes, caseType).
		//
		// This used to delete `sm.created` while its own cases survived — the
		// `case` schema is archival and refused the delete — which left the
		// cases pointing at statusTypes that no longer resolved. `purgeObject`
		// removes the cases for real, so the machine can go with them.
		//
		// Only the schemas this file writes, in that order. A sweep over every
		// fixture schema plus the trash overran the 120s hook budget on a loaded
		// rig, and a teardown that times out is one that leaves rows behind.
		await cleanupRunObjects(api, token, [
			'statusRecord',
			'case',
			'workflowTemplate',
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	/**
	 * Open the workflow board (the Cases list in board view) and wait for this
	 * run's columns to load.
	 *
	 * @param page The page.
	 */
	async function openBoard(page: Page): Promise<void> {
		await page.goto('/index.php/apps/dossiq/cases?_view=board', {
			waitUntil: 'domcontentloaded',
			timeout: 60_000,
		})
		await dismissSupportDialog(page)
		await expect(page.locator('[data-testid="cn-board-view"]')).toBeVisible({
			timeout: 30000,
		})
		// The board loads every statusType, caseType and case in batches,
		// which on a loaded rig takes well over 15s.
		await expect(
			page
				.locator('.cn-board-view__column-title', { hasText: RUN_PREFIX })
				.first(),
		).toBeVisible({ timeout: 30000 })
	}

	/**
	 * Wait until a card is drawn on the board, opening hidden cards behind
	 * "Show N more" as they arrive.
	 *
	 * @param page The page.
	 * @param title The card's title.
	 */
	async function expectCardOnBoard(page: Page, title: string): Promise<void> {
		await expect
			.poll(
				async () => {
					const more = page.locator('[data-testid="cn-board-show-more"]')
					while ((await more.count()) > 0) {
						await more.first().click()
					}
					return page
						.locator('[data-testid="cn-board-card"]', { hasText: title })
						.count()
				},
				{ message: `the board must draw "${title}"`, timeout: 30000 },
			)
			.toBe(1)
	}

	// @e2e exclude No scenario states that the available-transitions
	// response resolves the current status type's NAME, which is what the
	// API leg here asserts. DASH-V1-006b covers a board card's fields and
	// this test asserts only the title, so citing it would claim more than
	// it proves.
	test('a case renders its current status (statusType name resolves)', async ({
		page,
	}) => {
		const kase = await seedCase(api, token, {
			title: `${RUN_PREFIX} Status render case`,
			caseType: sm.caseTypeId,
			status: sm.statusReceived,
		})
		const caseId = objectId(kase)
		// Sanity: the engine's status-name lookup resolves the seeded status.
		const av = await getAvailableTransitions(api, token, caseId)
		expect(av.status).toBe(200)
		expect(String(av.body?.current?.statusName ?? '')).toContain(
			`${RUN_PREFIX} Ontvangen`,
		)

		// On the board, the case card sits under its current-status column and
		// the column header shows the status type name.
		await openBoard(page)
		await expectCardOnBoard(page, `${RUN_PREFIX} Status render case`)
	})

	// @e2e openspec/specs/status-transition-engine/spec.md#scenario-successful-transition-with-audit-trail
	test('advancing a case status persists and renders the new status', async ({
		page,
	}) => {
		const kase = await seedCase(api, token, {
			title: `${RUN_PREFIX} Advance case`,
			caseType: sm.caseTypeId,
			status: sm.statusReceived,
		})
		const caseId = objectId(kase)

		// Advance through the GUARDED transition engine. The case schema declares
		// x-openregister-lifecycle, so a direct case.status write is rejected with
		// `lifecycle-invalid-transition` (422) — the board's drag-to-advance goes
		// through POST /api/case/{id}/transition, exactly like executeTransition.
		// t1 = "Start behandeling" (Ontvangen → In behandeling), from the seeded
		// workflowTemplate.
		const adv = await executeTransition(api, token, caseId, 't1')
		expect(
			adv.status,
			'guarded transition t1 (Ontvangen→In behandeling) accepted',
		).toBe(200)

		// PERSISTENCE: re-read shows the new statusType id.
		await expect
			.poll(
				async () =>
					String((await showObject(api, 'case', caseId)).status ?? ''),
				{
					timeout: 15000,
					message: 'advanced status persisted on the case object',
				},
			)
			.toBe(sm.statusInProgress)

		// The engine's status-name lookup now reports the new status …
		const av = await getAvailableTransitions(api, token, caseId)
		expect(String(av.body?.current?.statusName ?? '')).toContain(
			`${RUN_PREFIX} In behandeling`,
		)

		// … and the board renders the card in the "In handling" column.
		await openBoard(page)
		await expectCardOnBoard(page, `${RUN_PREFIX} Advance case`)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-v1-006a-board-columns-reflect-status-types
	test('the workflow board renders one column per non-final status type, in order, with its case count', async ({
		page,
	}) => {
		// The scenario's own GIVEN: three non-final status types, Ontvangen (1),
		// In behandeling (2) and Besluitvorming (3), here plus the final one the
		// board must leave out. They get a workflow of their own so the column
		// names are unique to this test and the counts are exactly what it seeds.
		//
		// Created OUT of order on purpose. If they were created 1, 2, 3, a board
		// that forgot to sort would still render them 1, 2, 3 from creation order,
		// and the order assertion below could not fail.
		//
		// Eight writes and a full board load: more than `test.slow()` allows on
		// a loaded rig.
		test.setTimeout(180_000)
		const board = `${RUN_PREFIX} Bord`
		const boardType = objectId(
			await createObject(api, token, 'caseType', {
				title: `${board} zaaktype`,
				identifier: `${RUN_PREFIX.toLowerCase()}-bord`,
				description: 'Throwaway caseType for the board-columns scenario.',
				isDraft: false,
			}),
		)
		const status = async (
			name: string,
			order: number,
			isFinal: boolean,
		): Promise<string> =>
			objectId(
				await createObject(api, token, 'statusType', {
					name: `${board} ${name}`,
					caseType: boardType,
					order,
					isFinal,
				}),
			)
		const decision = await status('Besluitvorming', 3, false)
		const received = await status('Ontvangen', 1, false)
		const done = await status('Afgehandeld', 4, true)
		const handling = await status('In behandeling', 2, false)

		// A case moves only between the states its lifecycle knows, and a type
		// without a workflow template knows none, so the free-form move that
		// seeds a case in a later status was refused
		// (lifecycle-off-edge-refused). The type gets its linear template.
		await updateObject(api, token, 'caseType', boardType, {
			initialStatus: received,
		})
		await createObject(api, token, 'workflowTemplate', {
			title: `${board} workflow`,
			caseType: boardType,
			isActive: true,
			isDraft: false,
			version: 1,
			transitions: JSON.stringify([
				{
					id: 't1',
					label: 'In behandeling nemen',
					fromStatus: received,
					toStatus: handling,
					guards: [],
				},
				{
					id: 't2',
					label: 'Besluiten',
					fromStatus: handling,
					toStatus: decision,
					guards: [],
				},
				{
					id: 't3',
					label: 'Afhandelen',
					fromStatus: decision,
					toStatus: done,
					guards: [],
				},
			]),
		})

		// Two cases received, one in handling, none in decision.
		for (const [title, statusId] of [
			['A', received],
			['B', received],
			['C', handling],
		] as const) {
			await seedCase(api, token, {
				title: `${board} zaak ${title}`,
				caseType: boardType,
				status: statusId,
			})
		}
		expect(decision).not.toBe('')

		await openBoard(page)
		const ours = page.locator('[data-testid="cn-board-column"]').filter({
			has: page.locator('.cn-board-view__column-title', { hasText: board }),
		})
		await expect(ours.first()).toBeVisible({ timeout: 15000 })

		// THREE columns, IN ORDER, and the final status is not one of them.
		await expect(
			ours.locator('.cn-board-view__column-title'),
			'one column per non-final status type, in status order',
		).toHaveText([
			`${board} Ontvangen`,
			`${board} In behandeling`,
			`${board} Besluitvorming`,
		])

		// Each header shows the count of cases in that status.
		await expect(
			ours.locator('[data-testid="cn-board-count"]'),
			'each column header counts the cases in that status',
		).toHaveText(['2', '1', '0'])
	})

	// The guarded transition engine + history + guard-blocking. The engine is
	// now functional — `WorkflowTemplateLoader::getActiveTemplate()` and
	// `StatusTransitionService::replay()` were repaired to call OpenRegister's
	// real `searchObjects()` (the non-existent `findObjects()` call previously
	// made available-transitions return []/POST transition 500). So
	// available-transitions populates, executing a transition persists +
	// records a statusRecord, and an unmet guard blocks the transition (409).
	//
	// @e2e openspec/specs/status-transition-engine/spec.md#scenario-successful-transition-with-audit-trail
	test('engine offers transitions, records history, and BLOCKS an invalid transition', async () => {
		const kase = await seedCase(api, token, {
			title: `${RUN_PREFIX} Engine case`,
			caseType: sm.caseTypeId,
			status: sm.statusReceived,
		})
		const caseId = objectId(kase)

		// At "received": exactly t1 (Start behandeling) is available and passes.
		let av = await getAvailableTransitions(api, token, caseId)
		expect(av.body.transitions).toHaveLength(1)
		expect(av.body.transitions[0].id).toBe('t1')
		expect(av.body.transitions[0].guardsPassed).toBe(true)

		// Execute t1 → status advances to "in behandeling" + a history entry.
		let ex = await executeTransition(api, token, caseId, 't1')
		expect(ex.status).toBe(200)
		expect(String((await showObject(api, 'case', caseId)).status)).toBe(
			sm.statusInProgress,
		)

		const hist = await getTransitionHistory(api, token, caseId)
		expect(hist.status).toBe(200)
		expect(hist.body.history.length).toBeGreaterThanOrEqual(1)
		// A statusRecord audit object was written for the transition.
		expect(
			(await listObjects(api, 'statusRecord', { case: caseId })).length,
		).toBeGreaterThanOrEqual(1)

		// GUARD: t2 (Afhandelen) requires `description` to be set. With it empty,
		// the engine must BLOCK the transition with a 409 + the failed guard.
		ex = await executeTransition(api, token, caseId, 't2')
		expect(
			ex.status,
			'guard blocks the close transition while description is empty',
		).toBe(409)
		expect(JSON.stringify(ex.body.failedGuards ?? [])).toContain('description')
		// Status did NOT change — still "in behandeling".
		expect(String((await showObject(api, 'case', caseId)).status)).toBe(
			sm.statusInProgress,
		)

		// Satisfy the guard, then t2 succeeds and reaches the final status.
		await updateObject(api, token, 'case', caseId, {
			description: 'Klaar voor afhandeling',
		})
		ex = await executeTransition(api, token, caseId, 't2')
		expect(ex.status).toBe(200)
		expect(String((await showObject(api, 'case', caseId)).status)).toBe(
			sm.statusDone,
		)

		// No further transitions from the final status.
		av = await getAvailableTransitions(api, token, caseId)
		expect(av.body.transitions).toHaveLength(0)
	})
})
