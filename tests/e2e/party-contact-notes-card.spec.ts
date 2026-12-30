/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Notes card on a contact page, for a contact nobody has written a note on.
 *
 * @spec openspec/specs/party-pages/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let contactId = ''
const TEMPLATES = [
	'Eerste contact',
	'Terugbelgesprek',
	'Klachtafhandeling',
	'Afspraak gemaakt',
].map((n) => `${RUN_PREFIX} ${n}`)

test.describe('the notes card on a contact page', () => {
	test.setTimeout(120_000)
	test.use({ viewport: { width: 1440, height: 1000 } })

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		const created = await createObject(api, token, 'brpPerson', {
			citizenServiceNumber: '999991231',
			name: { givenNames: 'Noor', surname: `Zonder Notities ${RUN_PREFIX}` },
			displayName: `Noor Zonder Notities ${RUN_PREFIX}`,
			description: `Seeded by party-contact-notes-card.spec.ts (${RUN_PREFIX}).`,
		})
		contactId = objectId(created)
		for (const name of TEMPLATES) {
			await createObject(api, token, 'contentTemplate', {
				name,
				kind: 'note',
				presets: { body: `${name} text` },
			})
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['brpPerson', 'contentTemplate'])
		await api.dispose()
	})

	// @e2e party-pages::dqcontact-without-notes
	test('a contact without notes says so on its Notes card', async ({ page }) => {
		await page.goto(`/apps/${REGISTER}/contacts/${contactId}`)
		await dismissSupportDialog(page)
		const card = page.getByTestId('cn-tabs-widget-stack-contact-notes')
		await expect(card).toBeVisible({ timeout: 30_000 })
		await expect(card).toContainText(/No notes yet|Nog geen notities/)
	})

	// @e2e party-pages::dqcontact-with-templates
	test('the Templates menu on the Notes card lists the templates the administrator keeps', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/contacts/${contactId}`)
		await dismissSupportDialog(page)
		const card = page.getByTestId('cn-tabs-widget-stack-contact-notes')
		await expect(card).toBeVisible({ timeout: 30_000 })
		await card
			.getByRole('button', { name: /Add note|Notitie toevoegen/ })
			.click()
		await card.getByText(/Start from a template|Begin met een sjabloon/).click()
		// The picker ellipsises long names in the middle and splits them with
		// breaks, so compare the names with their whitespace removed.
		const offered = page.getByRole('option').filter({ hasText: RUN_PREFIX })
		await expect(offered).toHaveCount(TEMPLATES.length)
		const names = (await offered.allInnerTexts()).map((n) =>
			n.replace(/\s/g, ''),
		)
		expect(names.sort()).toEqual(
			TEMPLATES.map((n) => n.replace(/\s/g, '')).sort(),
		)
	})
})
