/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqHandOver: a team in the hand-over list reads its member count and
 * then the description its organisation role carries ("1 member · bezwaar,
 * beroep en Woo-advies"). Nextcloud keeps no description for a group, so the
 * organisatieRol that names the group (ncGroupId) holds it, and the case's
 * "Hand to another team" dialog reads it through `assignee.describe`.
 *
 * The team is a real Nextcloud group this run creates, with the signed-in
 * administrator as its one member, and the role is a real organisatieRol.
 * Both are removed afterwards. Nothing is stubbed.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	ensureTeam,
	getRequestToken,
	objectId,
	REGISTER,
	removeTeams,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`

/** The line the board draws for the team. */
const DESCRIPTION = 'bezwaar, beroep en Woo-advies'

let api: APIRequestContext
let token = ''
let caseId = ''
let team = { id: '', name: '' }

test.describe('the hand-over list reads a team description from its organisation role', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		team = await ensureTeam(api, token, 'juridische zaken')

		// One member, so the count is part of the line as the board draws it.
		const joined = await api.post(
			'/ocs/v2.php/cloud/users/admin/groups?format=json',
			{
				headers: { 'OCS-APIRequest': 'true' },
				form: { groupid: team.id },
			},
		)
		expect(
			joined.ok(),
			`add admin to ${team.id} -> ${joined.status()}`,
		).toBeTruthy()

		await createObject(api, token, 'organisatieRol', {
			roleName: `${RUN_PREFIX} Juridische zaken`,
			roleType: 'ambtelijk',
			ncGroupId: team.id,
			description: DESCRIPTION,
		})

		const caseTypeId = objectId(await ensureCaseType(api, token))
		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} hand-over team description`,
				caseType: caseTypeId,
			}),
		)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['case', 'organisatieRol'])
		await removeTeams(api)
		await api.dispose()
	})

	// @e2e case-management::dqhandover
	test('the team option reads its member count, then its role description', async ({
		page,
	}) => {
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await clickHeaderAction(page, 'cn-action-case-hand-over')

		const dialog = page.getByTestId('cn-assign-dialog')
		await expect(dialog).toBeVisible(PAGE_LOAD)

		await dialog
			.getByTestId('cn-assign-dialog-assignee')
			.locator('input')
			.fill('juridische')
		const option = page
			.getByRole('option')
			.filter({ hasText: team.name })
			.first()
		await expect(option).toBeVisible(PAGE_LOAD)
		await expect(option).toContainText(`1 member · ${DESCRIPTION}`)
	})
})
