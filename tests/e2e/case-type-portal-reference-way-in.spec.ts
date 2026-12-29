/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * portal-contribution REQ-PORTAL-016: the case type editor's Portal card says
 * who may reach the type's cases from the portal. Reaching a case with a case
 * number and an e-mail address waits on portaliq checking the address against
 * the case, so the option is shown, switched off and disabled, with the
 * sentence that says why.
 *
 * The run seeds its own published case type (the title carries RUN_PREFIX),
 * pins the full menu profile (where CaseTypeDetail draws the Portal card) and
 * puts the profile back after.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	RUN_PREFIX,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { openCaseTypeTab } from './helpers/nav.ts'

const TITLE = `${RUN_PREFIX} Portaal bereik`

let api: APIRequestContext
let token = ''
let profileBefore: 'full' | 'simple' = 'full'

test.describe('The Portal card shows the reference way in as unavailable', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		profileBefore = await pinMenuStructure(api, token, 'full')
		await createObject(api, token, 'caseType', {
			title: TITLE,
			identifier: `${RUN_PREFIX.toLowerCase()}-portal-way-in`,
			description: 'Throwaway caseType for case-type-portal-reference-way-in.',
			isDraft: false,
		})
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	test('a case number and an e-mail address is offered disabled, with the reason', async ({
		page,
	}) => {
		// @e2e portal-contribution::the-option-is-visibly-unavailable
		await openCaseTypeTab(page, TITLE, /^(Portal|Portaal)/)
		const waysIn = page.getByTestId('case-type-portal-ways-in')
		await expect(waysIn).toBeVisible({ timeout: 60_000 })

		// The option is named by its label: the label is the accessible name of the box.
		const referenceName =
			/^(With a case number and an e-mail address|Met een zaaknummer en een e-mailadres)$/
		const box = waysIn.getByRole('checkbox', { name: referenceName })
		await expect(box).toHaveCount(1)
		await expect(box).toHaveAttribute(
			'data-testid',
			'case-type-portal-way-in-reference',
		)
		await expect(box).toBeDisabled()
		await expect(box).not.toBeChecked()

		// The sentence sits under that option, not somewhere else on the card.
		const field = waysIn
			.locator('.case-type-portal__field')
			.filter({ has: page.getByRole('checkbox', { name: referenceName }) })
		await expect(field).toContainText(
			/(Available once the portal checks the address against the case\.|Beschikbaar zodra het portaal controleert of het adres bij de zaak hoort\.)/,
		)

		// The account way in stays the one that works: on, and not offered to switch off.
		const account = waysIn.getByTestId('case-type-portal-way-in-account')
		await expect(account).toBeChecked()
	})
})
