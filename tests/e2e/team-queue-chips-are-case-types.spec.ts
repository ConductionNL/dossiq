/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqTeamQueue: the team queue (the `team-queue` view of the Cases
 * list) opens with the case types as its chips, "Alle typen 11 / Woo-verzoek
 * 4 / …", not the case list's lenses (Alles, Mijn zaken, …). With nothing
 * selected the bulk band is not drawn.
 *
 * `teamQueueToolbar.spec.js` proves the view declares `quickFilters: []` and
 * `bulkBandAlways: false`. Whether an empty `quickFilters` actually gives way
 * to the generated `quickFiltersFrom` chips is nextcloud-vue's behaviour, and
 * only a browser on a real Cases page shows the two agree.
 *
 * Read-only: it opens the view and seeds nothing.
 */

import { expect, test } from '@playwright/test'
import { REGISTER } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

test.describe('The team queue opens with its case types as chips', () => {
	test.setTimeout(120_000)

	// @e2e openspec/specs/add-work-queue/spec.md#the-queue-narrows-by-case-type
	test('the chips are the case types, not the case list lenses, and no bulk band shows', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		await page.goto(
			`/apps/${REGISTER}/cases?savedView=default:team-queue`,
			PAGE_LOAD,
		)
		await dismissSupportDialog(page)

		const bar = page.locator('.cn-quick-filter-bar').first()
		await expect(bar).toBeVisible({ timeout: 30_000 })
		await expect(
			// The chips are toggle buttons in the toolbar, each with its count.
			bar.getByRole('button', { name: /^(All types|Alle typen)/ }),
			'the first chip is every case type',
		).toBeVisible({ timeout: 30_000 })
		await expect(
			bar.getByRole('button', { name: /^(Mine|My cases|Mijn zaken)/ }),
			'the case list lenses are set aside in this view',
		).toHaveCount(0)

		await expect(page.getByTestId('cn-bulk-band')).toBeHidden()
		expect(errors, 'no dossiq errors on the team queue').toEqual([])
	})
})
