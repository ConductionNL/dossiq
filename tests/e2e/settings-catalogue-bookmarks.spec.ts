/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The catalogue is no navigation level any more (settings-navigation): its
 * folders are entries under Advanced. An old bookmark to the catalogue must
 * still land on the matching entry, and the Object types page keeps what only
 * the catalogue offered.
 *
 * The redirect is a route record in `src/utils/manifestRoutes.js`; only a
 * browser shows it resolves to a page that renders, at its own address.
 *
 * Read-only: it opens pages and seeds nothing.
 */

import { expect, test } from '@playwright/test'
import { REGISTER } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

const APP = `/apps/${REGISTER}`

test.describe('Old catalogue links land on the matching entry', () => {
	test.setTimeout(120_000)

	// @e2e openspec/specs/settings-navigation/spec.md#a-bookmark-to-a-case-type-folder-of-the-catalogue
	test('a case type folder bookmark opens Case types filtered on that folder', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		await page.goto(`${APP}/settings/catalogue?category=VTH`, PAGE_LOAD)
		await dismissSupportDialog(page)

		await expect(page).toHaveURL(
			/\/settings\/case-types\?(.*&)?category=VTH(&|$)/,
			{
				timeout: 30_000,
			},
		)
		await expect(page).toHaveTitle(/^Case types - /, { timeout: 30_000 })
		expect(errors, 'no dossiq errors on the redirect').toEqual([])
	})

	// @e2e openspec/specs/settings-navigation/spec.md#a-bookmark-to-the-catalogue
	test('a catalogue bookmark opens Object types', async ({ page }) => {
		const errors = trackDossiqErrors(page)
		await page.goto(`${APP}/settings/catalogue`, PAGE_LOAD)
		await dismissSupportDialog(page)

		await expect(page).toHaveURL(/\/settings\/object-types(\?|$)/, {
			timeout: 30_000,
		})
		await expect(page).toHaveTitle(/^Object types - /, { timeout: 30_000 })
		expect(errors, 'no dossiq errors on the redirect').toEqual([])
	})
})

test.describe('Object types keeps what only the catalogue offered', () => {
	test.setTimeout(120_000)

	// @e2e openspec/specs/settings-navigation/spec.md#an-administrator-opens-object-types
	test('the object types table, Download and New object type are there', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		await page.goto(`${APP}/settings/object-types`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const table = page.getByRole('region', {
			name: /^(Object types|Objecttypen)$/,
		})
		await expect(table, 'the object types table').toBeVisible({
			timeout: 30_000,
		})
		await expect(
			table
				.getByRole('columnheader', { name: /(Object type|Objecttype)/ })
				.first(),
			'the table keeps its object type column',
		).toBeVisible()

		await expect(
			page.getByRole('button', { name: /^(Download|Downloaden)$/ }),
		).toBeVisible({ timeout: 15_000 })
		const create = page.getByRole('link', {
			name: /^(New object type|Nieuw objecttype)$/,
		})
		await expect(create).toBeVisible({ timeout: 15_000 })
		await expect(
			create,
			'a new object type is an OpenRegister schema',
		).toHaveAttribute('href', /\/apps\/openregister\/schemas$/)
		expect(errors, 'no dossiq errors on Object types').toEqual([])
	})
})
