/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two roles-decisions scenarios about what the case page does with a party
 * it cannot simply show:
 *
 * - REQ-ROLE-013 "A protected party is listed and cannot be asked for a file":
 *   a party whose indicator refuses a send is still listed in the Files tab's
 *   "Request a file from a party" dialog, cannot be picked, and the indicator
 *   is named beside it. The indicator lives on the OpenRegister party record
 *   (`indicators[].effect = refuse-send`), and dossiq's file-request parties
 *   route asks OpenRegister's guard about it.
 * - REQ-ROLE-014 "A failed read is not an empty case": when the case's
 *   parties cannot be read, the Roles section on the Parties tab says so and
 *   does not draw an empty party list. The read is made to fail in the
 *   browser (the parties route answers 503), the same case read normally
 *   shows its party, so the failed state cannot be an empty case in disguise.
 *
 * WHAT THIS SPEC WRITES. One case (purged afterwards) and one organisation
 * party record (kvkCompany) linked to it through OpenRegister's party route,
 * removed with the run's other kvkCompany rows.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCasePanel } from './helpers/case-panels.ts'
import {
	adoptableCaseTypes,
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	purgeObject,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

/** The indicator's label, as the dialog must name it. */
const INDICATOR = 'Geheim adres'
const PARTY_NAME = `${RUN_PREFIX} Bakkerij Verborgen BV`

let api: APIRequestContext
let token = ''
let caseId = ''
let partyId = ''

/**
 * Open the case page on a fresh load.
 *
 * @param page The page.
 */
async function openCase(page: Page): Promise<void> {
	await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 30_000 })
}

test.describe('roles-decisions: a protected party and a failed parties read', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const caseType = (await adoptableCaseTypes(api))[0]
		expect(
			caseType,
			'the instance must ship at least one published case type',
		).toBeTruthy()
		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Protected party`,
				caseType: objectId(caseType),
				startDate: new Date().toISOString().slice(0, 10),
			}),
		)

		// An organisation party carrying one indicator that refuses a send.
		// OpenRegister keeps an indicator only when it names a key.
		partyId = objectId(
			await createObject(api, token, 'kvkCompany', {
				tradeName: PARTY_NAME,
				kvkNumber: '90000077',
				indicators: [
					{ key: 'geheim-adres', label: INDICATOR, effect: 'refuse-send' },
				],
			}),
		)

		const linked = await api.post(
			`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/parties`,
			{
				headers: {
					requesttoken: token,
					...OCS,
					'Content-Type': 'application/json',
				},
				data: { partyUuid: partyId, role: 'belanghebbende' },
			},
		)
		expect(
			linked.status(),
			`link party -> ${linked.status()} ${await linked.text()}`,
		).toBe(201)

		// The party model must carry the indicator, or the dialog below has
		// nothing to name and the test would prove nothing.
		const party = await (
			await api.get(`/index.php/apps/openregister/api/parties/${partyId}`, {
				headers: { requesttoken: token, ...OCS },
			})
		).json()
		expect(
			(party.indicators ?? []).map((i: { effect: string }) => i.effect),
		).toContain('refuse-send')
	})

	test.afterAll(async () => {
		if (!api) return
		if (caseId !== '') {
			await purgeObject(api, token, 'case', caseId).catch(() => undefined)
		}
		await cleanupRunObjects(api, token, ['kvkCompany'])
		await api.dispose()
	})

	// @e2e openspec/specs/roles-decisions/spec.md#a-protected-party-is-listed-and-cannot-be-asked-for-a-file
	// @e2e roles-decisions::a-protected-party-is-listed-and-cannot-be-asked-for-a-file
	test('the file request dialog lists the protected party, disabled, naming its indicator', async ({
		page,
	}) => {
		await openCase(page)
		await page.getByRole('tab', { name: 'Files' }).click()
		await page
			.getByRole('button', { name: 'Request a file from a party' })
			.click()

		const dialog = page.getByRole('dialog', {
			name: 'Request a file from a party',
		})
		await expect(dialog).toBeVisible({ timeout: 30_000 })

		// Listed: the party is in the dialog, not quietly left out.
		const row = dialog.locator(`[data-party="party:${partyId}"]`)
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText(PARTY_NAME)

		// Not selectable.
		await expect(row).toHaveAttribute(
			'data-testid',
			'file-request-party-unavailable',
		)
		await expect(row.locator('input[type="radio"]')).toBeDisabled()

		// The indicator is named, and the reason is the indicator rather than
		// the missing address the same row would otherwise show.
		await expect(row.getByTestId('file-request-party-reason')).toHaveText(
			`Refused by the indicator ${INDICATOR} on this party`,
		)

		// Nobody else can be asked, so nothing is picked and Send stays off.
		await expect(row.locator('input[type="radio"]')).not.toBeChecked()
		await expect(dialog.getByTestId('file-request-send')).toBeDisabled()
	})

	// @e2e openspec/specs/roles-decisions/spec.md#a-failed-read-is-not-an-empty-case
	// @e2e roles-decisions::a-failed-read-is-not-an-empty-case
	test('a parties read that fails says so and never draws an empty party list', async ({
		page,
	}) => {
		// Control: read normally, the Roles section shows the party.
		await openCase(page)
		await openCasePanel(page, 'parties')
		const section = page.locator('[data-testid="cn-object-parties"]')
		await expect(
			section
				.locator('[data-testid="cn-object-parties-party"]')
				.filter({ hasText: PARTY_NAME }),
		).toBeVisible({ timeout: 30_000 })
		await expect(section.getByTestId('cn-object-parties-failed')).toHaveCount(0)

		// The same case, with the parties listing failing.
		let failedReads = 0
		await page.route(
			// The widget reads OpenRegister's versioned route
			// (`/api/v1/objects/...`); the unversioned one is matched too so a
			// route move cannot turn this into a test of nothing.
			(url) =>
				new RegExp(`/api/(v1/)?objects/[^/]+/[^/]+/${caseId}/parties$`).test(
					url.pathname,
				),
			async (route) => {
				if (route.request().method() !== 'GET') return route.continue()
				failedReads++
				await route.fulfill({
					status: 503,
					contentType: 'application/json',
					body: '{"message":"unavailable"}',
				})
			},
		)
		await openCase(page)
		await expect(await openCasePanel(page, 'parties')).toBeVisible()

		const failed = section.getByTestId('cn-object-parties-failed')
		await expect(failed).toBeVisible({ timeout: 30_000 })
		// dossiq's manifest words it for a case ("The parties of this case
		// could not be read"); the library default is "The parties could not
		// be read". Either says the read failed and that nothing was removed.
		await expect(failed).toContainText(
			/parties( of this case)? could not be read/,
		)
		await expect(failed).toContainText('Nothing has been removed')
		expect(failedReads).toBeGreaterThan(0)

		// Not an empty case: no empty state, no party rows, no Add party
		// action offered over a list nobody could read.
		await expect(section.getByTestId('cn-object-parties-empty')).toHaveCount(0)
		await expect(section).not.toContainText(
			/No parties on this case yet|Nog geen betrokkenen bij deze zaak/,
		)
		await expect(
			section.locator('[data-testid="cn-object-parties-party"]'),
		).toHaveCount(0)
		await expect(section.getByTestId('cn-object-parties-add')).toHaveCount(0)
	})
})
