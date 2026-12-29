/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An initiator link names the requester on the case (people-on-the-case,
 * REQ-POC-003a "The case lists the linked initiator by name" and REQ-POC-003b
 * "Removing the initiator link clears the name"): a person linked to a case in
 * a role type whose generic role is `initiator` shows by name in the Cases
 * list's Requester column, the case's `requester` stays empty, and removing
 * the link empties the column again.
 *
 * WHAT THIS SPEC WRITES. One case (purged afterwards), one Nextcloud user with
 * a display name of its own (deleted afterwards), and one link between them
 * through OpenRegister's contacts endpoint, removed by the second test.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	adoptableCaseTypes,
	getRequestToken,
	listObjects,
	objectId,
	purgeObject,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const TITLE = `${RUN_PREFIX} Requester from the link`
const UID = `${RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]/g, '')}-initiator`
const NAME = `Joris Hoekstra ${RUN_PREFIX.slice(-6)}`

let api: APIRequestContext
let token = ''
let caseId = ''
let initiatorRole = ''

/**
 * The Requester cell of this run's case on the Cases list, searched for by title.
 *
 * @param page The page.
 * @return The cell.
 */
async function requesterCell(page: Page): Promise<Locator> {
	await page.goto(`/apps/${REGISTER}/cases`, PAGE_LOAD)
	await dismissSupportDialog(page)
	const table = page.getByTestId('cn-object-list-table')
	await expect(table).toBeVisible({ timeout: 30_000 })
	await page
		.getByTestId('cn-actions-bar-row-search')
		.getByRole('searchbox')
		.or(page.getByTestId('cn-actions-bar-row-search').getByRole('textbox'))
		.first()
		.fill(TITLE)
	const row = table.getByTestId('cn-object-row').filter({ hasText: TITLE })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	const headers = (await table.locator('thead th').allInnerTexts()).map((text) =>
		text.trim(),
	)
	const at = headers.indexOf('Requester')
	expect(
		at,
		`the Cases list draws a Requester column (${headers.join(' | ')})`,
	).toBeGreaterThanOrEqual(0)
	return row.locator('td').nth(at)
}

test.describe('An initiator link names the requester on the Cases list', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const created = await api.post('/ocs/v2.php/cloud/users', {
			headers: { requesttoken: token, ...OCS },
			form: {
				userid: UID,
				password: `Pw-${RUN_PREFIX}-x9!`,
				displayName: NAME,
			},
		})
		expect(
			created.ok(),
			`create user -> ${created.status()} ${await created.text()}`,
		).toBeTruthy()

		const caseType = (await adoptableCaseTypes(api))[0]
		expect(
			caseType,
			'the instance must ship at least one published case type',
		).toBeTruthy()
		caseId = objectId(
			await seedCase(api, token, {
				title: TITLE,
				caseType: objectId(caseType),
				startDate: new Date().toISOString().slice(0, 10),
			}),
		)

		// The link vocabulary is the instance's role types (REQ-POC-002); take
		// one whose generic role is initiator.
		const initiators = new Set(
			(await listObjects(api, 'roleType'))
				.filter((type) => type.genericRole === 'initiator')
				.map((type) => objectId(type)),
		)
		const listing = await (
			await api.get(
				`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/contacts`,
				{
					headers: { requesttoken: token, ...OCS },
				},
			)
		).json()
		initiatorRole = String(
			(listing?.roles ?? []).find((role: any) =>
				initiators.has(String(role.key)),
			)?.key ?? '',
		)
		expect(
			initiatorRole,
			'the case schema must offer a role type with generic role initiator',
		).not.toBe('')
	})

	test.afterAll(async () => {
		if (caseId !== '') {
			await purgeObject(api, token, 'case', caseId).catch(() => undefined)
		}
		await api
			.delete(`/ocs/v2.php/cloud/users/${encodeURIComponent(UID)}`, {
				headers: { requesttoken: token, ...OCS },
			})
			.catch(() => undefined)
		await api.dispose()
	})

	// @e2e people-on-the-case::req-poc-003a-the-case-lists-the-linked-initiator-by-name
	test('a person linked as initiator shows by name in the Requester column, and requester stays empty', async ({
		page,
	}) => {
		expect(
			String(
				(await showObject(api, 'case', caseId))?.initiatorDisplayName ?? '',
			),
		).toBe('')
		await expect(await requesterCell(page)).not.toContainText(NAME)

		const linked = await api.post(
			`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/contacts`,
			{
				headers: {
					requesttoken: token,
					...OCS,
					'Content-Type': 'application/json',
				},
				data: { userId: UID, role: initiatorRole },
			},
		)
		expect(
			linked.ok(),
			`link -> ${linked.status()} ${await linked.text()}`,
		).toBeTruthy()

		await expect
			.poll(
				async () =>
					String(
						(await showObject(api, 'case', caseId))?.initiatorDisplayName
							?? '',
					),
				{ timeout: 20_000 },
			)
			.toBe(NAME)
		await expect(await requesterCell(page)).toHaveText(NAME, { timeout: 30_000 })

		const stored = await showObject(api, 'case', caseId)
		expect(String(stored?.initiatorSourceId ?? '')).toContain(UID)
		expect(stored?.requester ?? null).toBeFalsy()
	})

	// @e2e people-on-the-case::req-poc-003b-removing-the-initiator-link-clears-the-name
	test('removing the initiator link empties the Requester column again', async ({
		page,
	}) => {
		const unlinked = await api.delete(
			`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/contacts/${encodeURIComponent(`user:${UID}`)}?role=${encodeURIComponent(initiatorRole)}`,
			{ headers: { requesttoken: token, ...OCS } },
		)
		expect(unlinked.ok(), `unlink -> ${unlinked.status()}`).toBeTruthy()

		await expect
			.poll(
				async () =>
					String(
						(await showObject(api, 'case', caseId))?.initiatorDisplayName
							?? '',
					),
				{ timeout: 20_000 },
			)
			.toBe('')
		const stored = await showObject(api, 'case', caseId)
		expect(String(stored?.initiatorSourceId ?? '')).toBe('')
		await expect(await requesterCell(page)).not.toContainText(NAME)
	})
})
