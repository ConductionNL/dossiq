/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case's deadline is its start date plus its case type's processing
 * deadline (case-types CT-05d): a type with P56D and a case started on
 * 2026-03-01 gives 2026-04-26, stored on the case and shown on its page.
 *
 * A second case of the same type with another start date is the control: the
 * deadline follows the start date, it is not a constant of the type.
 *
 * Hermetic: every object carries the run prefix and is removed afterwards.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let caseTypeId = ''
let statusId = ''

test.describe('The deadline of a new case is calculated from the case type', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const sm = await seedStateMachine(api, token)
		caseTypeId = sm.caseTypeId
		statusId = sm.statusInProgress
		const res = await api.patch(
			`/index.php/apps/openregister/api/objects/${REGISTER}/caseType/${caseTypeId}`,
			{
				headers: {
					requesttoken: token,
					'Content-Type': 'application/json',
					'OCS-APIREQUEST': 'true',
				},
				data: { processingDeadline: 'P56D' },
			},
		)
		expect(res.ok(), `PATCH caseType -> ${res.status()}`).toBeTruthy()
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-05d-deadline-calculation-on-case-creation
	test('P56D from 2026-03-01 is 2026-04-26, stored on the case and shown on its page; another start date moves it', async ({
		page,
	}) => {
		const march = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Termijn maart`,
				caseType: caseTypeId,
				assignee: 'admin',
				startDate: '2026-03-01',
				status: statusId,
			}),
		)
		const june = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Termijn juni`,
				caseType: caseTypeId,
				assignee: 'admin',
				startDate: '2026-06-01',
				status: statusId,
			}),
		)

		expect(
			String((await showObject(api, 'case', march)).deadline ?? ''),
		).toContain('2026-04-26')
		// Control: 56 days after 1 June is 27 July.
		expect(
			String((await showObject(api, 'case', june)).deadline ?? ''),
		).toContain('2026-07-27')

		await page.goto(`/apps/${REGISTER}/cases/${march}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const tile = page
			.getByRole('region', { name: /^(Deadline|Termijn)$/ })
			.first()
		await expect(tile).toBeVisible({ timeout: 60_000 })
		await expect(tile).toContainText(
			/26\s*(Apr|april)|(Apr|April)\w*\s*26|2026-04-26|26-04-2026|26\/04\/2026/i,
		)
	})
})
