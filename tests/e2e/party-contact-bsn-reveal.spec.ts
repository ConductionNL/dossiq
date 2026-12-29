/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The BSN on a contact page is masked until a handler presses Show.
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

const BSN = '999991243'

let api: APIRequestContext
let token = ''
let contactId = ''

test.describe('the BSN on a contact page', () => {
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
			citizenServiceNumber: BSN,
			name: { givenNames: 'Femke', surname: `Gemaskeerd ${RUN_PREFIX}` },
			displayName: `Femke Gemaskeerd ${RUN_PREFIX}`,
			description: `Seeded by party-contact-bsn-reveal.spec.ts (${RUN_PREFIX}).`,
		})
		contactId = objectId(created)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['brpPerson'])
		await api.dispose()
	})

	// @e2e party-pages::dqcontact-masked-bsn-with-tonen
	test('the BSN is masked, says that showing it is logged, and Show reveals it', async ({
		page,
	}) => {
		const requests: string[] = []
		page.on('request', (r) => requests.push(`${r.method()} ${r.url()}`))
		await page.goto(`/apps/${REGISTER}/contacts/${contactId}`)
		await dismissSupportDialog(page)
		const identity = page.getByTestId('cn-detail-page-side-side-identity')
		await expect(identity).toBeVisible({ timeout: 30_000 })
		const row = identity.getByTestId('cn-fact-citizenServiceNumber')
		await expect(row).toContainText('*****1243')
		await expect(row).not.toContainText(BSN)
		await expect(identity).toContainText(
			/Showing the BSN is logged|Het tonen van het BSN wordt gelogd/,
		)
		requests.length = 0
		await identity.getByTestId('cn-fact-reveal-citizenServiceNumber').click()
		await expect(row).toContainText(BSN)
		// One press is one reveal read: the server records the reveal on that GET.
		const reveals = requests.filter((r) =>
			r.includes('_reveal=citizenServiceNumber'),
		)
		expect(reveals).toHaveLength(1)
	})
})
