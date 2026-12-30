/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Add party form offers the roles the case's own type defines
 * (CM-08b, case-management spec; CT-08c, case-types spec).
 *
 * Two case types are seeded, each with role types of its own. A handler adds
 * a party on a case of the first type: the Role picker must list that type's
 * roles and must not list a role the other type defines, so a role from the
 * wrong type cannot be assigned from the form.
 *
 * Role types that belong to no case type (the generic ones the instance
 * ships) may also be offered (the picker's `includeUnscoped`); this spec
 * asserts only on its own seeded rows, so the outcome does not depend on the
 * instance's demo data. Every role type carries its own `genericRole`, because
 * the picker folds rows that share one (`dedupeOn`), and a fold would hide a
 * row for a reason that is not the case type.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const ADMIN = process.env.ADMIN_USER ?? 'admin'
const OWN_ROLES = [`${RUN_PREFIX} Aanvrager`, `${RUN_PREFIX} Technisch adviseur`]
const OTHER_ROLE = `${RUN_PREFIX} Rol van een ander zaaktype`

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseId = ''

test.describe("The Add party form offers the case type's roles", () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: ADMIN,
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)
		// The full structure carries Add party in the case page's Actions menu.
		structureBefore = await pinMenuStructure(api, token, 'full')

		const own = (await seedStateMachine(api, token)).caseTypeId
		const other = (await seedStateMachine(api, token)).caseTypeId
		await createObject(api, token, 'roleType', {
			name: OWN_ROLES[0],
			caseType: own,
			genericRole: 'initiator',
		})
		await createObject(api, token, 'roleType', {
			name: OWN_ROLES[1],
			caseType: own,
			genericRole: 'advisor',
		})
		await createObject(api, token, 'roleType', {
			name: OTHER_ROLE,
			caseType: other,
			genericRole: 'decision_maker',
		})

		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Omgevingsvergunning met eigen rollen`,
				caseType: own,
			}),
		)
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token, ['role', 'roleType'])
		await api.dispose()
	})

	// @e2e case-management::cm-08b-add-participant-with-role-type-restriction-v1
	// @e2e case-types::ct-08c-role-types-restrict-case-role-assignment
	test("the role picker lists this type's roles and not another type's", async ({
		page,
	}) => {
		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})

		await clickHeaderAction(page, 'cn-action-add-party')
		const dialog = page.getByRole('dialog').filter({
			has: page.locator('[data-testid-modal="cn-form-dialog"]'),
		})
		await expect(dialog).toBeVisible({ timeout: 20_000 })

		await dialog
			.locator('[data-cn-field="roleType"]')
			.getByRole('combobox')
			.click()
		const options = page.getByRole('option')
		for (const name of OWN_ROLES) {
			await expect(
				options.filter({ hasText: name }),
				`${name} is a role of this case type`,
			).toHaveCount(1, { timeout: 20_000 })
		}
		await expect(
			options.filter({ hasText: OTHER_ROLE }),
			'a role of another case type is not offered',
		).toHaveCount(0)

		// Nor can it be typed in: searching for it finds nothing to pick.
		await dialog
			.locator('[data-cn-field="roleType"]')
			.locator('input')
			.first()
			.fill(OTHER_ROLE)
		await expect(options.filter({ hasText: OTHER_ROLE })).toHaveCount(0)
		await expect(options.filter({ hasText: OWN_ROLES[0] })).toHaveCount(0)
	})
})
