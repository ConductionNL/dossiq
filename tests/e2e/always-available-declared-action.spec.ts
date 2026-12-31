/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type's always-available act may name an action the case schema
 * declares (`alwaysAvailableActs: [{id, action}]`). The lifecycle menu then
 * takes OpenRegister's verdict for it, asks the inputs OpenRegister's inputs
 * schema names, and runs it through OpenRegister's action route.
 *
 * OpenRegister change object-actions-declared-and-run task 5.3 (dossiq#8440,
 * #8442, #8448). The unit spec (`caseActsMenuDeclaredActions.spec.js`) pins the
 * merge of the two answers; only a browser shows the real menu asking the
 * declared action's own fields and the body reaching OpenRegister.
 *
 * Seeds a case type whose `pauze` act runs the declared `hold`, and a case the
 * signed-in user handles. Holds it once; the run's effect is read back from
 * OpenRegister's action list (`release-hold` turns available).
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
import { clickHeaderAction, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

const USER = process.env.ADMIN_USER || 'admin'

let api: APIRequestContext
let token = ''
let caseId = ''

/**
 * OpenRegister's action list for the case, by key.
 *
 * @return The actions, keyed.
 */
async function objectActions(): Promise<
	Record<string, { available: boolean; reason?: string }>
> {
	const res = await api.get(
		`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/actions`,
		{
			headers: { requesttoken: token },
		},
	)
	expect(res.ok(), `actions -> ${res.status()}`).toBeTruthy()
	const keyed: Record<string, { available: boolean; reason?: string }> = {}
	for (const action of (await res.json()).actions ?? []) {
		keyed[action.key] = action
	}

	return keyed
}

/**
 * Open the case page and its lifecycle menu.
 *
 * @param page The page under test.
 */
async function openLifecycleMenu(page: Page): Promise<void> {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
	await expect(page.getByTestId('case-acts-list')).toBeVisible({ timeout: 25_000 })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseType = await createObject(api, token, 'caseType', {
		title: `${RUN_PREFIX} Declared always-available act`,
		identifier: `${RUN_PREFIX.toLowerCase()}-declared-always`,
		description:
			'Throwaway caseType whose always-available act runs a declared action.',
		isDraft: false,
		alwaysAvailableActs: [
			{ id: 'pauze', action: 'hold', label: 'Pauzeren' },
			{ id: 'notitie', label: 'Notitie' },
		],
	})
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Pauzeren uit het menu`,
			caseType: objectId(caseType),
			assignee: USER,
			description: 'Seeded by the always-available-declared-action layer.',
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('An always-available act that names a declared action', () => {
	test.setTimeout(120_000)

	// Anchorless on purpose: REQ-TASK-041's scenarios cover the two halves of the
	// menu, not an act that runs a declared action. That behaviour is OpenRegister's
	// object-actions-declared-and-run, so no dossiq scenario describes it.
	//
	// @e2e openspec/specs/process-step-configuration/spec.md
	test('runs through OpenRegister with the inputs its schema names', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		const before = await objectActions()
		expect(
			before.hold?.available,
			'OpenRegister offers hold on a fresh case',
		).toBe(true)
		expect(before['release-hold']?.available).toBe(false)

		const posted: Array<{ url: string; body: unknown }> = []
		page.on('request', (request) => {
			if (
				request.method() === 'POST'
				&& request.url().includes(`/case/${caseId}/actions/`)
			) {
				posted.push({ url: request.url(), body: request.postDataJSON() })
			}
		})

		await openLifecycleMenu(page)
		const list = page.getByTestId('case-acts-list')
		const pauze = list.locator('input[value="always:pauze"]')
		await expect(pauze, 'the declared act is offered and enabled').toBeEnabled({
			timeout: 20_000,
		})
		await expect(
			list.locator('input[value="always:notitie"]'),
			'the plain act stays beside it',
		).toHaveCount(1)
		await list
			.locator('label', { has: page.locator('input[value="always:pauze"]') })
			.click()

		// hold's inputs schema names reason and until, so the menu asks both.
		const dialog = page.getByTestId('case-acts-dialog')
		await dialog.locator('#case-act-reason').fill('Wacht op stukken')
		await dialog.locator('input[type="date"]').first().fill('2026-12-20')
		await dialog.getByRole('button', { name: 'Pauzeren' }).last().click()

		await expect.poll(() => posted.length, { timeout: 20_000 }).toBe(1)
		expect(posted[0].url).toContain(`/apps/openregister/`)
		expect(posted[0].url).toMatch(/\/actions\/hold$/)
		expect(posted[0].body).toEqual({
			inputs: { reason: 'Wacht op stukken', until: '2026-12-20' },
		})

		await expect
			.poll(async () => (await objectActions())['release-hold']?.available, {
				timeout: 20_000,
			})
			.toBe(true)
		expect(errors, 'no dossiq errors while running the act').toEqual([])
	})
})
