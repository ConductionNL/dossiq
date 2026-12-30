/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Related tab's Sub-cases table (simple layout, switched for the run and
 * restored after) names each sub-case's status and handler: the status as a
 * pill with the status type's name, the handler as a person with a display
 * name, never the status type's uuid or the account's uid (board
 * DqCaseRelated Deelzaken).
 *
 * The case type, its two statuses and its lifecycle are this spec's own, so
 * the names are exactly the board's "In behandeling" and "Ontvangen". The
 * handlers are two accounts whose uid differs from their display name, so a
 * table that drew the uid fails.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedLinearLifecycle,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`
const OCS = { 'OCS-APIRequest': 'true' }
const SUFFIX = RUN_PREFIX.slice(-10)
	.toLowerCase()
	.replace(/[^a-z0-9]/g, '')
const LARS = `e2e-lars-${SUFFIX}`
const PIETER = `e2e-pieter-${SUFFIX}`
const PASSWORD = 'Behandelaar-wachtwoord-2026!'

let api: APIRequestContext
let token: string
let parentId: string
let received: string
let inProgress: string
let menuBefore = ''

/**
 * Save the app's menu structure.
 *
 * @param value `simple` or `full`.
 */
async function saveMenuStructure(value: string): Promise<void> {
	const saved = await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: value },
	})
	expect(saved.status(), `POST /api/settings menu_structure=${value}`).toBe(200)
}

/**
 * An account with a display name of its own.
 *
 * @param uid  The account.
 * @param name Its display name.
 */
async function person(uid: string, name: string): Promise<void> {
	await ensureUser(api, token, uid, PASSWORD)
	const set = await api.put(`/ocs/v2.php/cloud/users/${uid}?format=json`, {
		headers: { ...OCS, requesttoken: token },
		form: { key: 'displayname', value: name },
	})
	expect(set.ok(), `display name of ${uid}`).toBeTruthy()
}

/**
 * The Sub-cases card of the open case page.
 *
 * @param page The page.
 * @return The card.
 */
async function subCasesCard(page: Page): Promise<Locator> {
	const card = page
		.locator('section, article, .cn-card, [class*="card"]')
		.filter({
			has: page.getByText('Cases that hang under this case', { exact: true }),
		})
		.last()
	await expect(card).toBeVisible({ timeout: 60_000 })
	return card
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	await person(LARS, 'Lars de Koning')
	await person(PIETER, 'Pieter Jansen')

	const caseTypeId = objectId(
		await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Omgevingsvergunning`,
			identifier: `${RUN_PREFIX.toLowerCase()}-subcases`,
			description: 'Throwaway case type for the sub-cases table e2e.',
			isDraft: false,
		}),
	)
	received = objectId(
		await createObject(api, token, 'statusType', {
			name: 'Ontvangen',
			caseType: caseTypeId,
			order: 1,
			isFinal: false,
		}),
	)
	inProgress = objectId(
		await createObject(api, token, 'statusType', {
			name: 'In behandeling',
			caseType: caseTypeId,
			order: 2,
			isFinal: false,
		}),
	)
	await seedLinearLifecycle(api, token, caseTypeId, [received, inProgress])

	parentId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Hoofdzaak met deelzaken`,
			caseType: caseTypeId,
			assignee: 'admin',
		}),
	)
	// The sooner deadline is the In behandeling sub-case, so the table's
	// deadline order puts it first.
	const day = (n: number) =>
		new Date(Date.now() + n * 86_400_000).toISOString().slice(0, 10)
	await seedCase(api, token, {
		title: `${RUN_PREFIX} Deelzaak bouw`,
		caseType: caseTypeId,
		parentCase: parentId,
		assignee: LARS,
		deadline: day(10),
		status: inProgress,
	})
	await seedCase(api, token, {
		title: `${RUN_PREFIX} Deelzaak milieu`,
		caseType: caseTypeId,
		parentCase: parentId,
		assignee: PIETER,
		deadline: day(30),
	})

	const current = await api.get(SETTINGS_API, { headers: OCS })
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token)
	for (const uid of [LARS, PIETER]) {
		await api.delete(`/ocs/v2.php/cloud/users/${uid}`, {
			headers: { ...OCS, requesttoken: token },
		})
	}
	await api.dispose()
})

test.describe('the sub-cases table', () => {
	test.setTimeout(180_000)

	// @e2e case-page::two-sub-cases
	test('names each sub-case status and handler, never a uuid or a uid', async ({
		page,
	}) => {
		await page.goto(
			`${APP_URL}cases/${parentId}#case-related-cases-card`,
			PAGE_LOAD,
		)
		await dismissSupportDialog(page)

		const card = await subCasesCard(page)
		const first = card
			.getByRole('row')
			.filter({ hasText: `${RUN_PREFIX} Deelzaak bouw` })
		const second = card
			.getByRole('row')
			.filter({ hasText: `${RUN_PREFIX} Deelzaak milieu` })
		await expect(first).toBeVisible({ timeout: 60_000 })
		await expect(second).toBeVisible()

		await expect(first).toContainText('In behandeling')
		await expect(first).toContainText('Lars de Koning')
		await expect(second).toContainText('Ontvangen')
		await expect(second).toContainText('Pieter Jansen')

		const text = await card.innerText()
		for (const raw of [received, inProgress, LARS, PIETER]) {
			expect(text, `the table does not draw ${raw}`).not.toContain(raw)
		}
		expect(text).toContain(
			'A sub-case is a case, with a number and a term of its own.',
		)
	})
})
