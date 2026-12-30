/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard's New case button (board DqDashboard, page header): it opens
 * the case dialog, where the reader picks a case type and types a title, and
 * the case it creates is stored with both.
 *
 * The case type is this run's own (RUN_PREFIX), so typing the prefix in the
 * picker narrows it to this run's types whatever the instance holds.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-007-quick-actions-mvp
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = `/apps/${REGISTER}/dashboard`
const TYPE_TITLE = `${RUN_PREFIX} Nieuwe zaak type`
const NEW_TITLE = `${RUN_PREFIX} Aangemaakt vanaf het dashboard`

/** Three case types, each with its own initial status and open cases. */
const STATUSES = [
	{ name: `${RUN_PREFIX} Kleur een`, open: 5 },
	{ name: `${RUN_PREFIX} Kleur twee`, open: 4 },
	{ name: `${RUN_PREFIX} Kleur drie`, open: 3 },
]

let api: APIRequestContext
let token: string
let caseTypeId: string

/**
 * Open the Dashboard on a hard load.
 *
 * @param page The page.
 */
async function openDashboard(page: Page): Promise<void> {
	await page.goto(DASHBOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
}

test.describe('the Dashboard New case button', () => {
	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		// One case type per status, each status its type's initial one: a case
		// is born in its type's initial status, and a seeded case moved off it
		// needs a lifecycle edge this spec has no reason to seed. The status
		// chart merges by NAME, so three types give three bars all the same.
		for (const [index, status] of STATUSES.entries()) {
			const typeId = objectId(
				await createObject(api, token, 'caseType', {
					title: index === 0 ? TYPE_TITLE : `${TYPE_TITLE} ${index + 1}`,
					identifier: `${RUN_PREFIX.toLowerCase()}-nieuwe-zaak-${index + 1}`,
					description:
						'Case type seeded by the Dashboard New case e2e spec.',
					isDraft: false,
				}),
			)
			if (index === 0) {
				caseTypeId = typeId
			}
			const statusId = objectId(
				await createObject(api, token, 'statusType', {
					name: status.name,
					caseType: typeId,
					order: 1,
					isFinal: false,
				}),
			)
			await updateObject(api, token, 'caseType', typeId, {
				initialStatus: statusId,
			})
			for (let n = 1; n <= status.open; n++) {
				await seedCase(api, token, {
					title: `${status.name} zaak ${n}`,
					caseType: typeId,
				})
			}
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-007a-new-case-button
	test('New case in the header opens the case dialog, and the case it creates has the chosen type and title', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await openDashboard(page)
		await page
			.getByRole('button', { name: /^(New case|Nieuwe zaak)$/i })
			.first()
			.click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })

		const picker = dialog.getByRole('combobox', { name: /case ?type|zaaktype/i })
		await expect(picker).toBeVisible({ timeout: 15_000 })
		await picker.fill(RUN_PREFIX)
		await page
			.getByRole('option')
			.filter({ hasText: TYPE_TITLE })
			.first()
			.click()

		await dialog
			.getByRole('textbox', { name: /^(Title|Titel)\b/i })
			.first()
			.fill(NEW_TITLE)
		await dialog
			.getByRole('button', { name: /^(Create case|Zaak aanmaken)$/i })
			.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(
				async () => {
					const rows = await listObjects(api, 'case', { title: NEW_TITLE })
					const row = rows.find(
						(candidate: any) => candidate.title === NEW_TITLE,
					)
					if (row !== undefined) {
						trackCreatedObject('case', objectId(row))
					}
					return row === undefined
						? ''
						: String(row.caseType?.id ?? row.caseType)
				},
				{
					message: 'the dialog should store a case with the typed title',
					timeout: 30_000,
				},
			)
			.toBe(caseTypeId)
	})
})
