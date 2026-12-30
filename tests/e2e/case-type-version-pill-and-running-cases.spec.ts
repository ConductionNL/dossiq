/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types, two requirements of the case type page's header and side column
 * (src/menu-layout.simple.json CaseTypeDetail):
 *
 * - "The case type pill names its version": the status pill reads
 *   "Version {version} draft" in the warning (amber) tone for a draft, and
 *   "Version {version} published" in the success tone for a published one.
 * - "The Gegevens card says how many cases run on the type": the side column's
 *   Data card ends with "Running cases", the cases of the type that have not
 *   reached a final status. The run seeds three running cases and one closed
 *   one, so a count that also took the closed case reads 4.
 *
 * The run seeds its own case types (every name carries RUN_PREFIX). The simple
 * profile is pinned for the run and put back after. Labels are matched in
 * English and Dutch.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { openCaseTypeTab } from './helpers/nav.ts'

const DRAFT = `${RUN_PREFIX} Omgevingsvergunning concept`

let api: APIRequestContext
let token = ''
let profileBefore: 'full' | 'simple' = 'full'

/**
 * The header's status pill.
 *
 * @param page The Playwright page.
 * @return The pill.
 */
function statusPill(page: Page): Locator {
	return page.getByTestId('cn-detail-page-pill-status')
}

/**
 * The value of one row of a facts card, found by the card's title and the
 * row's label.
 *
 * @param page  The Playwright page.
 * @param card  The card's title.
 * @param label The row's label.
 * @return The row's value cell.
 */
function factValue(page: Page, card: RegExp, label: RegExp): Locator {
	return page
		.locator('.cn-widget-wrapper, .cn-detail-page__side-card, section, aside')
		.filter({ has: page.getByRole('heading', { name: card }) })
		.locator('.cn-facts-widget__row')
		.filter({ has: page.locator('.cn-facts-widget__label', { hasText: label }) })
		.locator('.cn-facts-widget__value')
		.first()
}

test.describe('The case type page names its version and counts its running cases', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
		profileBefore = await pinMenuStructure(api, token, 'simple')
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::a-draft-fifth-version
	test('a draft fifth version reads "Version 5 draft" in amber', async ({
		page,
	}) => {
		await createObject(api, token, 'caseType', {
			title: DRAFT,
			identifier: `${RUN_PREFIX.toLowerCase()}-version-pill`,
			description:
				'Throwaway caseType for case-type-version-pill-and-running-cases.',
			isDraft: true,
			version: 5,
		})
		await openCaseTypeTab(page, DRAFT, /^(Overview|Overzicht)/)
		const pill = statusPill(page)
		await expect(pill).toHaveText(/^\s*(Version 5 draft|Versie 5 concept)\s*$/, {
			timeout: 30_000,
		})
		await expect(pill).toHaveClass(/cn-status-badge--warning/)
		await expect(pill).not.toHaveText(/(published|gepubliceerd)/)
	})

	// @e2e case-types::a-permit-case-type-with-43-open-cases
	test('the Data card counts the running cases and leaves the closed one out', async ({
		page,
	}) => {
		const sm = await seedStateMachine(api, token)
		const result = trackCreatedObject(
			'resultType',
			objectId(
				await createObject(api, token, 'resultType', {
					name: `${RUN_PREFIX} Verleend`,
					caseType: sm.caseTypeId,
				}),
			),
		)
		for (let i = 1; i <= 3; i++) {
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Lopende vergunning ${i}`,
				caseType: sm.caseTypeId,
				...(i === 3 ? { status: sm.statusInProgress } : {}),
			})
		}
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Afgehandelde vergunning`,
			caseType: sm.caseTypeId,
			status: sm.statusDone,
			resultTypeId: result,
		})

		await openCaseTypeTab(page, sm.caseTypeTitle, /^(Overview|Overzicht)/)
		// A published version: the pill says so, in the success tone.
		await expect(statusPill(page)).toHaveText(
			/^\s*(Version 1 published|Versie 1 gepubliceerd)\s*$/,
			{ timeout: 30_000 },
		)
		await expect(statusPill(page)).toHaveClass(/cn-status-badge--success/)

		const running = factValue(
			page,
			/^(Data|Gegevens)$/,
			/^(Running cases|Lopende zaken)$/,
		)
		await expect(running).toHaveText(/^\s*3\s*$/, { timeout: 30_000 })
	})
})
