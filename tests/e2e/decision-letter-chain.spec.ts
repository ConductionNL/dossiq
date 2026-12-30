/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The decision letters of a case as a chain: the Decision letters section
 * of the Decisions card on the Decisions tab (board DqCaseDecisions, "Beschikkingen van
 * deze zaak") lists a beschikking and its two corrections in issue order, the
 * first two replaced by the next one's number and the last in force, and
 * offers Start a correction on the one in force only.
 *
 * The card is found by the run-prefixed number of the first beschikking; its
 * rows are the run's own case's, so their order is the chain's.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

let api: APIRequestContext
let token: string
let caseId: string
let menuBefore = ''
const numbers: string[] = []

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
 * Sign a beschikking the way its lifecycle allows: a new one starts in
 * draft, and `sign` leaves only from an approved state (x-openregister-
 * lifecycle on the beschikking schema), so it is approved first.
 *
 * @param id The beschikking's id.
 */
async function sign(id: string): Promise<void> {
	await updateObject(api, token, 'beschikking', id, { currentStatus: 'approved' })
	await updateObject(api, token, 'beschikking', id, { currentStatus: 'signed' })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))

	// The chain card is drawn in the simple layout's Decisions tab.
	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')

	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} decision letter chain`,
			caseType: caseTypeId,
		}),
	)

	// A signed beschikking and two corrections, made through the successor
	// route the card's Start a correction calls; each correction is then
	// signed, so the earlier one is replaced and the last is in force.
	const first = await createObject(api, token, 'beschikking', {
		caseId,
		reference: `${RUN_PREFIX}-B1`,
		decisionType: 'toekenning',
		announcementDate: '2026-08-12',
	})
	await sign(objectId(first))
	let previous = objectId(first)
	numbers.push(String(first.reference))
	for (let index = 0; index < 2; index++) {
		const res = await api.post(
			`/index.php/apps/${REGISTER}/api/beschikkingen/${previous}/successor?decisionType=amendment`,
			{
				headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
			},
		)
		expect(res.status(), `successor of ${previous}`).toBe(201)
		const successor = await res.json()
		await sign(objectId(successor))
		numbers.push(String(successor.reference))
		previous = objectId(successor)
	}
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	// A signed beschikking is archival and refuses a delete by design; the
	// run's case goes, its beschikkingen stay with their run-prefixed case id.
	await cleanupRunObjects(api, token, ['case'])
	await api.dispose()
})

test.describe('the decision letters of a case', () => {
	test('the route answers the chain in issue order with what holds', async () => {
		const res = await api.get(
			`/index.php/apps/${REGISTER}/api/cases/${caseId}/decision-letters`,
			{
				headers: { 'OCS-APIRequest': 'true' },
			},
		)
		expect(res.status()).toBe(200)
		const { results } = await res.json()
		expect(results.map((row: any) => row.reference)).toEqual(numbers)
		expect(results.map((row: any) => row.state)).toEqual([
			'replaced',
			'replaced',
			'in-force',
		])
		expect(results.map((row: any) => row.replacedBy)).toEqual([
			numbers[1],
			numbers[2],
			'',
		])
	})

	// @e2e beschikking-generatie::the-case-shows-which-beschikking-was-served
	test('a case with a beschikking and two corrections lists all three, in force or replaced', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		await page.goto(`${APP_URL}cases/${caseId}#case-decisions-panel`, PAGE_LOAD)
		await dismissSupportDialog(page)
		// The first visit after the menu switch renders the page cold. The chain
		// is the Decision letters section of the Decisions card, drawn once.
		await expect(page.getByText(numbers[0]).first()).toBeVisible({
			timeout: 30_000,
		})
		const card = page
			.locator('[data-testid="cn-record-list"]')
			.filter({ hasText: numbers[0] })
		const rows = card.locator('[data-testid="cn-record-list-item"]')
		await expect(rows).toHaveCount(3)
		// Issue order, each with its number.
		for (const [index, reference] of numbers.entries()) {
			await expect(rows.nth(index)).toContainText(reference)
		}
		await expect(rows.nth(0)).toContainText(
			new RegExp(`(Replaced by|Vervangen door) ${numbers[1]}`),
		)
		await expect(rows.nth(1)).toContainText(
			new RegExp(`(Replaced by|Vervangen door) ${numbers[2]}`),
		)
		await expect(rows.nth(2)).toContainText(/In force now|Geldt nu/)

		// A correction starts from the one in force only.
		const correct = /Start a correction|Correctie starten/
		await expect(
			rows.nth(2).getByRole('button', { name: correct }),
		).toBeVisible()
		await expect(rows.nth(0).getByRole('button', { name: correct })).toHaveCount(
			0,
		)
		await expect(rows.nth(1).getByRole('button', { name: correct })).toHaveCount(
			0,
		)

		expect(errors).toHaveLength(0)
	})

	// @e2e beschikking-generatie::a-correction-can-be-started-from-a-signed-beschikking
	test('a correction started from the one in force is a draft, and the original reads as replaced', async ({
		page,
	}) => {
		await page.goto(`${APP_URL}cases/${caseId}#case-decisions-panel`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const card = page
			.locator('[data-testid="cn-record-list"]')
			.filter({ hasText: numbers[0] })
		const rows = card.locator('[data-testid="cn-record-list-item"]')
		await expect(rows).toHaveCount(3)

		await rows
			.nth(2)
			.getByRole('button', { name: /Start a correction|Correctie starten/ })
			.click()

		await expect(rows).toHaveCount(4)
		await expect(rows.nth(3)).toContainText(/Draft|Concept/)
		await expect(rows.nth(3)).toContainText(
			new RegExp(`(started from|gestart vanuit) ${numbers[2]}`),
		)
		await expect(rows.nth(2)).toContainText(/Replaced by|Vervangen door/)
		await expect(
			rows.nth(2).getByRole('button', {
				name: /Start a correction|Correctie starten/,
			}),
		).toHaveCount(0)
	})
})
