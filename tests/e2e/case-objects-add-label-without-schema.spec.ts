/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Objects index MUST read like the All cases index: its add button has a
 * fixed label (`CaseObjects.config.addLabel`), so it does not fall back to
 * the library's generic "Add Item" when the schema, which would otherwise
 * name the button, never arrives.
 *
 * The page asks OpenRegister for the case object schema
 * (`/apps/openregister/api/v1/schemas/caseObject?register=dossiq`, measured
 * live 12 Dec). The test answers that request with a 503 in the browser, so
 * the page renders without a schema, and reads the button.
 */

import { expect, test } from '@playwright/test'
import { REGISTER } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const OBJECTS_URL = `/apps/${REGISTER}/objects`
const SCHEMA_REQUEST = /\/apps\/openregister\/api\/(v1\/)?schemas\/caseObject(\?|$)/

test.describe('The Objects index keeps its own add label', () => {
	// @e2e case-management::the-schema-cannot-be-read
	test('the schema cannot be read: the add button still says Add case object', async ({
		page,
	}) => {
		let refused = 0
		await page.route(SCHEMA_REQUEST, async (route) => {
			refused++
			await route.fulfill({
				status: 503,
				contentType: 'application/json',
				body: '{"message":"unavailable"}',
			})
		})

		await page.goto(OBJECTS_URL, PAGE_LOAD)
		await dismissSupportDialog(page)

		const add = page.getByRole('button', {
			name: /^(Add case object|Zaakobject toevoegen)$/i,
		})
		await expect(add.first()).toBeVisible(PAGE_LOAD)
		// The request really went out and was really refused: without this the
		// test would pass on a page that never asked for the schema at all.
		expect(refused).toBeGreaterThan(0)
		await expect(
			page.getByRole('button', { name: /^(Add Item|Item toevoegen)$/i }),
		).toHaveCount(0)
	})
})
