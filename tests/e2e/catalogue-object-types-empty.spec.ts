/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The object types card when no case links an object (catalogue, "No case links an object").
 *
 * The card reads GET /apps/dossiq/api/catalogue/object-types. A seeded instance usually has cases
 * that link objects, so this spec answers that one read with an empty list (what the controller
 * answers when no case links an object, CatalogueControllerTest) and asserts what the
 * administrator then reads: the card's own empty text, and no table rows. Everything else on the
 * page is served by the instance as it is.
 */

import { expect, test } from '@playwright/test'
import { navToRoute, PAGE_LOAD } from './helpers/nav.ts'

const EMPTY_TEXT =
	/Object types appear here once cases link objects|Objecttypen verschijnen hier zodra zaken objecten koppelen/

test.describe('catalogue: object types card', () => {
	// @e2e catalogue::no-case-links-an-object
	test('says object types appear once cases link objects when none is linked', async ({
		page,
	}) => {
		let answered = 0
		await page.route(
			'**/apps/dossiq/api/catalogue/object-types**',
			async (route) => {
				answered++
				await route.fulfill({
					status: 200,
					contentType: 'application/json',
					body: JSON.stringify({ results: [], total: 0 }),
				})
			},
		)

		await navToRoute(page, '/settings/object-types')

		const card = page
			.locator('[data-widget-id="catalogue-object-types"], .cn-widget-wrapper')
			.filter({ hasText: /Object types|Objecttypen/ })
			.first()
		await expect(card).toBeVisible(PAGE_LOAD)
		await expect(card.getByText(EMPTY_TEXT)).toBeVisible()
		await expect(
			card.locator('tbody tr').filter({ hasNotText: EMPTY_TEXT }),
		).toHaveCount(0)
		expect(answered, 'the card asked the catalogue endpoint').toBeGreaterThan(0)
	})
})
