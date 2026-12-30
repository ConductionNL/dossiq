/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types "An administrator adds a handling team": on the case type's Edit
 * form the administrator picks the Nextcloud group "Toezicht en handhaving"
 * under Handling teams and saves. The case type then stores
 * `handling.teams` ["handhaving"], and the rest of the handling block (default
 * group, default handler, automatic messages, intake screen) is stored as it
 * was before.
 *
 * The run makes the group if the instance lacks it (through the provisioning
 * API) and its own case type, removed afterwards.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const GROUP_ID = 'handhaving'
const GROUP_NAME = 'Toezicht en handhaving'
const HANDLING = {
	defaultGroup: 'admin',
	defaultHandler: 'admin',
	automaticMessages: ['ontvangstbevestiging', 'decision-made'],
	intakeScreen: 'CaseIntake',
}

let api: APIRequestContext
let token = ''
let caseTypeId = ''
let madeGroup = false

test.describe('Handling teams on the case type form', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: process.env.ADMIN_USER ?? 'admin',
				password: process.env.ADMIN_PASSWORD ?? 'admin',
				send: 'always',
			},
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
		token = await getRequestToken(api)

		const existing = await api.get(
			`/ocs/v2.php/cloud/groups?search=${GROUP_ID}&format=json`,
		)
		const groups =
			((await existing.json()) as { ocs?: { data?: { groups?: string[] } } })
				.ocs?.data?.groups ?? []
		if (!groups.includes(GROUP_ID)) {
			const made = await api.post('/ocs/v2.php/cloud/groups?format=json', {
				form: { groupid: GROUP_ID, displayname: GROUP_NAME },
			})
			expect(made.ok(), await made.text()).toBeTruthy()
			madeGroup = true
		}

		caseTypeId = objectId(
			await createObject(api, token, 'caseType', {
				title: `${RUN_PREFIX} Handhavingsverzoek`,
				identifier: `${RUN_PREFIX.toLowerCase()}-handling-teams`,
				description:
					'Throwaway caseType for case-type-handling-teams-in-the-form.',
				isDraft: false,
				handling: HANDLING,
			}),
		)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		if (madeGroup) {
			await api
				.delete(`/ocs/v2.php/cloud/groups/${GROUP_ID}?format=json`)
				.catch(() => undefined)
		}
		await api.dispose()
	})

	// @e2e case-types::an-administrator-adds-a-handling-team
	test('picking Toezicht en handhaving under Handling teams stores ["handhaving"] and keeps the rest of the handling block', async ({
		page,
	}) => {
		const before = await showObject(api, 'caseType', caseTypeId)
		expect(
			(before.handling as Record<string, unknown>)?.teams ?? [],
			'no teams before the edit',
		).toEqual([])

		await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await page
			.getByRole('button', { name: /^\s*(Edit|Bewerken)\s*$/ })
			.first()
			.click()

		const form = page
			.getByRole('dialog')
			.filter({ has: page.locator('[data-cn-field="handling.teams"]') })
		await expect(form).toBeVisible({ timeout: 30_000 })
		const teams = form.locator('[data-cn-field="handling.teams"]')
		await teams.scrollIntoViewIfNeeded()
		const box = teams.getByRole('combobox').first()
		await box.click()
		await box.pressSequentially('Toezicht', { delay: 30 })
		const option = page
			.getByRole('option')
			.filter({ hasText: GROUP_NAME })
			.first()
		await expect(
			option,
			'the picker offers the Nextcloud group by its name',
		).toBeVisible({ timeout: 20_000 })
		await option.click()
		await expect(teams).toContainText(GROUP_NAME)

		await form
			.getByRole('button', { name: /^\s*(Save|Opslaan|Update|Bijwerken)\s*$/ })
			.click()
		await expect(form).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(
				async () => {
					const handling = (await showObject(api, 'caseType', caseTypeId))
						.handling as Record<string, unknown> | undefined
					return handling?.teams
				},
				{
					timeout: 20_000,
					message: 'the case type stores the picked group id',
				},
			)
			.toEqual([GROUP_ID])

		const handling = (await showObject(api, 'caseType', caseTypeId))
			.handling as Record<string, unknown>
		expect(handling.defaultGroup).toBe(HANDLING.defaultGroup)
		expect(handling.defaultHandler).toBe(HANDLING.defaultHandler)
		expect(handling.automaticMessages).toEqual(HANDLING.automaticMessages)
		expect(handling.intakeScreen).toBe(HANDLING.intakeScreen)
	})
})
