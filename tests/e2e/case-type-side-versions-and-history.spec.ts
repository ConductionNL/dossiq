/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-types, the side column of a case type page (src/menu-layout.simple.json
 * CaseTypeDetail `sideColumn`):
 *
 * - "The side Versions card labels each version": a draft reads Draft, a
 *   version closed for new cases (validUntil set) Frozen, any other Active.
 *   A published version ends with the note that it no longer changes above
 *   "Make a new version"; a draft ends with "Publish".
 * - "The Historie card names the case type's reference": the History card
 *   beside Phases and tasks ends in "Reference {identifier}".
 *
 * The run seeds four versions of one case type (one identifier): 2 and 3
 * closed, 4 in force, 5 a draft. The simple profile is pinned for the run and
 * put back after. Labels are matched in English and Dutch.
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
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { navToRoute } from './helpers/nav.ts'

const TITLE = `${RUN_PREFIX} Omgevingsvergunning regulier`
const IDENTIFIER = `${RUN_PREFIX.toLowerCase()}-zt-omv-reg`

let api: APIRequestContext
let token = ''
let profileBefore: 'full' | 'simple' = 'full'
const versions: Record<number, string> = {}

/**
 * The side Versions card.
 *
 * @param page The Playwright page.
 * @return The card.
 */
function versionsCard(page: Page): Locator {
	return page
		.getByRole('region', { name: /^(Versions|Versies)$/ })
		.filter({ has: page.getByRole('listitem') })
		.first()
}

/**
 * One version's row on the card.
 *
 * @param card    The Versions card.
 * @param version The version number.
 * @return The row.
 */
function versionRow(card: Locator, version: number): Locator {
	return card
		.getByRole('listitem')
		.filter({ hasText: new RegExp(`(Version|Versie) ${version}(?!\\d)`) })
}

/**
 * Open one version's page.
 *
 * @param page    The Playwright page.
 * @param version The version number.
 */
async function openVersion(page: Page, version: number): Promise<void> {
	await navToRoute(page, `/settings/case-types/${versions[version]}`)
	await expect(page.getByTestId('cn-detail-page-pill-status')).toHaveText(
		new RegExp(`(Version|Versie) ${version}(?!\\d)`),
		{ timeout: 60_000 },
	)
}

test.describe('The side column names each version and the reference', () => {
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

		const shapes: Array<[number, Record<string, unknown>]> = [
			[
				2,
				{
					isDraft: false,
					validFrom: '2023-01-01',
					validUntil: '2023-12-31',
				},
			],
			[
				3,
				{
					isDraft: false,
					validFrom: '2024-01-01',
					validUntil: '2024-12-31',
				},
			],
			[4, { isDraft: false, validFrom: '2025-01-01' }],
			[5, { isDraft: true }],
		]
		for (const [version, shape] of shapes) {
			versions[version] = objectId(
				await createObject(api, token, 'caseType', {
					title: TITLE,
					identifier: IDENTIFIER,
					description:
						'Throwaway caseType for case-type-side-versions-and-history.',
					version,
					...shape,
				}),
			)
		}
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, profileBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::version-4-of-omgevingsvergunning-regulier-published
	test('on version 4 in force the card reads Active, Frozen, Frozen and ends with the note and Make a new version', async ({
		page,
	}) => {
		await openVersion(page, 4)
		const card = versionsCard(page)
		await expect(versionRow(card, 4)).toContainText(/(Active|Actief)/, {
			timeout: 30_000,
		})
		await expect(versionRow(card, 3)).toContainText(/(Frozen|Vastgezet)/)
		await expect(versionRow(card, 2)).toContainText(/(Frozen|Vastgezet)/)
		await expect(versionRow(card, 4)).not.toContainText(
			/(Frozen|Vastgezet|Draft|Concept)/,
		)

		await expect(card).toContainText(
			/(A published version no longer changes\. Changing it makes a new version\.|Een gepubliceerde versie verandert niet meer\. Wijzigen maakt een nieuwe versie\.)/,
		)
		await expect(
			card.getByRole('button', {
				name: /^(Make a new version|Nieuwe versie maken)$/,
			}),
		).toBeVisible()
		await expect(
			card.getByRole('button', { name: /^(Publish|Publiceren)$/ }),
		).toHaveCount(0)
	})

	// @e2e case-types::version-5-a-draft
	test('on version 5, a draft, the card reads Draft for it and ends with Publish', async ({
		page,
	}) => {
		await openVersion(page, 5)
		const card = versionsCard(page)
		await expect(versionRow(card, 5)).toContainText(/(Draft|Concept)/, {
			timeout: 30_000,
		})
		await expect(versionRow(card, 4)).toContainText(/(Active|Actief)/)
		await expect(
			card.getByRole('button', { name: /^(Publish|Publiceren)$/ }),
		).toBeVisible()
	})

	// @e2e case-types::the-permit-case-type
	test('the History card beside Phases and tasks ends in the reference', async ({
		page,
	}) => {
		await openVersion(page, 4)
		const phases = /^(Phases and tasks|Fasen en taken)/
		await expect(async () => {
			const inStrip = page
				.getByRole('tablist')
				.getByRole('tab', { name: phases })
			if (
				await inStrip
					.first()
					.isVisible()
					.catch(() => false)
			) {
				await inStrip.first().click()
				return
			}
			const item = page.getByRole('menuitem', { name: phases })
			if (!(await item.isVisible().catch(() => false))) {
				await page.keyboard.press('Escape')
				await page
					.getByRole('tablist')
					.getByRole('tab', { name: /^(More|Meer)$/ })
					.click()
			}
			await item.click({ timeout: 5_000 })
		}).toPass({ timeout: 60_000 })
		const history = page.getByTestId(
			'cn-detail-page-side-side-case-type-history',
		)
		await expect(history).toContainText(
			new RegExp(
				`(Reference|Kenmerk) ${IDENTIFIER.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*$`,
			),
			{ timeout: 30_000 },
		)
	})
})
