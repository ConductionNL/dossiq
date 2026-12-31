/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * status-transition-engine REQ-TRD-01, in the place the handler meets it: the
 * case page's "What you can do with this case" dialog. A closing move that
 * waits on an open dependency is shown grey with the dependency's name, and
 * settling the dependency brings it back.
 *
 * `what-a-transition-declares.spec.ts` proves the engine's ANSWER (the move is
 * withheld with its reasons). That answer is only half of the scenario: a
 * dialog that dropped `withheld` would leave the API green and the handler
 * none the wiser. This test reads the dialog. The explanation and the
 * failed-actions warning have their own specs
 * (transition-guidance-while-choosing, transition-actions-did-not-run).
 *
 * Every locator is a data-testid, a role or a card value; the only text
 * asserted is text this file seeded.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	patchObject,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	updateObject,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const USER = process.env.ADMIN_USER || 'admin'
const ADVICE = `${RUN_PREFIX} the advice request`

let api: APIRequestContext
let token = ''

/**
 * A case type with one move into handling and one closing move waiting on an
 * open obligation of `kind`, and a case of it in `at`.
 *
 * @param kind The obligation kind the closing move declares.
 * @param at Which status the case is seeded in.
 */
async function seedMachineAndCase(kind: string, at: 'received' | 'inProgress') {
	const machine = await seedStateMachine(api, token)
	await createObject(api, token, 'workflowTemplate', {
		title: `${RUN_PREFIX} Workflow that says why`,
		caseType: machine.caseTypeId,
		isActive: true,
		isDraft: false,
		version: 2,
		transitions: JSON.stringify([
			{
				id: 't1',
				label: `${RUN_PREFIX} Start behandeling`,
				fromStatus: machine.statusReceived,
				toStatus: machine.statusInProgress,
				guards: [],
			},
			{
				id: 't2',
				label: `${RUN_PREFIX} Afhandelen`,
				fromStatus: machine.statusInProgress,
				toStatus: machine.statusDone,
				guards: [],
				requiresSettled: [{ kind: 'obligationOpen', obligationKind: kind }],
			},
		]),
	})
	// One active definition per route: version 1 of the machine is retired,
	// as what-a-transition-declares does, or OpenRegister's edges refuse moves.
	await patchObject(api, token, 'workflowTemplate', machine.workflowTemplateId, {
		isActive: false,
	})

	const seeded = await seedCase(api, token, {
		title: `${RUN_PREFIX} says why (${kind})`,
		caseType: machine.caseTypeId,
		assignee: USER,
		status:
			at === 'received' ? machine.statusReceived : machine.statusInProgress,
	})

	return { machine, caseId: objectId(seeded) }
}

/**
 * Open the case page and its "What you can do" dialog.
 *
 * @param page The page.
 * @param caseId The case.
 * @return The dialog's list of acts.
 */
async function openActs(page: Page, caseId: string) {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await dismissSupportDialog(page)
	await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
	const list = page.getByTestId('case-acts-list')
	await expect(list).toBeVisible({ timeout: 25_000 })
	return list
}

/**
 * One act's card in the list: the label that holds its radio.
 *
 * @param page The page.
 * @param value The card value, `<kind>:<id>`.
 */
function card(page: Page, value: string) {
	return page
		.getByTestId('case-acts-list')
		.locator('label', { has: page.locator(`input[value="${value}"]`) })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('The transition dialog says why', () => {
	test.setTimeout(240_000)

	// @e2e status-transition-engine::a-case-with-an-open-advice-request-cannot-be-closed
	// @e2e status-transition-engine::settling-the-dependency-restores-the-transition
	test('an open advice request greys out the closing move with its name, and settling it brings the move back', async ({
		page,
	}) => {
		const { caseId } = await seedMachineAndCase('advice', 'inProgress')
		const closing = 'input[value="transition:t2"]'

		// CONTROL: nothing is open yet, so the closing move is on offer. Without
		// it a move missing for an unrelated reason reads as the dependency.
		let list = await openActs(page, caseId)
		await expect(list.locator(closing)).toBeEnabled({ timeout: 20_000 })
		await expect(list).not.toContainText(ADVICE)

		const obligation = await createObject(api, token, 'obligation', {
			case: caseId,
			kind: 'advice',
			title: ADVICE,
			state: 'open',
			blocks: ['closing'],
		})

		// THEN no closing status is offered, and the list says the advice
		// request is open, on the closing move's own card.
		list = await openActs(page, caseId)
		await expect(list.locator(closing)).toBeDisabled({ timeout: 20_000 })
		await expect(card(page, 'transition:t2')).toContainText(ADVICE)
		// Nothing else in the list stands in for it.
		await expect(
			list.locator('input[value^="transition:"]:enabled'),
		).toHaveCount(0)

		// WHEN the advice is received and the request is settled...
		await updateObject(api, token, 'obligation', objectId(obligation), {
			state: 'met',
		})

		// ...THEN the closing status is offered again, and the reason is gone.
		list = await openActs(page, caseId)
		await expect(list.locator(closing)).toBeEnabled({ timeout: 20_000 })
		await expect(list).not.toContainText(ADVICE)
	})
})
