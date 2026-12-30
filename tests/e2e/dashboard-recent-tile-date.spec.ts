/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Recently opened tile keeps its date inside the tile (dashboard REQ-DASH-030
 * "The Recently opened tile shows when, whatever its width").
 *
 * WHAT IS ASSERTED, AND WHY THIS WAY
 * ----------------------------------
 * - A case with a long title is seeded and opened, so it heads the tile.
 * - The Dashboard is drawn 1440px wide, where the tile is about 340px.
 * - The row is measured on the rendered boxes: the date cell must end inside
 *   the tile's right edge, the long title must not push the date out (the
 *   tile shortens it with an ellipsis), and the case number must sit under
 *   the title.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-the-recently-opened-tile-shows-when-whatever-its-width-req-dash-030
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`

const LONG_TITLE = `${RUN_PREFIX} Aanvraag omgevingsvergunning voor het verbouwen en uitbreiden van een monumentaal pand aan de Oosthavenweg met een nieuwe dakkapel`

let api: APIRequestContext
let token = ''
let caseId = ''
let identifier = ''

test.describe('The Recently opened tile on a 1440px Dashboard', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseType = await ensureCaseType(api, token)
		const created = await seedCase(api, token, {
			title: LONG_TITLE,
			caseType: caseType.id,
		})
		caseId = trackCreatedObject('case', objectId(created))
		identifier = String(created.identifier ?? '')
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e dashboard::the-date-stays-visible-in-a-narrow-tile
	test('the date column stays inside the tile and the case number shows under the title', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 1000 })

		// Open the case so it heads the Recently opened list.
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		await page.goto(`${APP_URL}dashboard`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const tile = page.locator('.grid-stack-item[aria-label="recent-cases"]')
		await expect(tile).toBeVisible({ timeout: 30_000 })
		const tileBox = await tile.boundingBox()
		expect(tileBox, 'the tile has a drawn box').not.toBeNull()
		expect(
			tileBox!.width,
			'the tile is the narrow four-column tile of the scenario',
		).toBeLessThan(420)

		const row = tile
			.getByRole('row')
			.filter({ hasText: `${RUN_PREFIX} Aanvraag omgevingsvergunning` })
			.first()
		await expect(row).toBeVisible({ timeout: 30_000 })

		// THEN the date column is inside the tile.
		const cells = row.getByRole('cell')
		const date = cells.last()
		await expect(date, 'the date cell says when').toHaveText(/\S/)
		const dateBox = await date.boundingBox()
		expect(dateBox, 'the date cell has a drawn box').not.toBeNull()
		expect(
			dateBox!.x + dateBox!.width,
			'the date ends inside the tile',
		).toBeLessThanOrEqual(tileBox!.x + tileBox!.width + 1)
		expect(dateBox!.x, 'the date starts inside the tile').toBeGreaterThanOrEqual(
			tileBox!.x,
		)

		// AND the long title does not push the date out.
		const titleLink = row.getByRole('link').first()
		const titleBox = await titleLink.boundingBox()
		expect(titleBox, 'the title has a drawn box').not.toBeNull()
		// The link's own text runs on under an ellipsis; the cell is what is drawn.
		const titleCellBox = await cells.first().boundingBox()
		expect(titleCellBox, 'the title cell has a drawn box').not.toBeNull()
		expect(
			titleCellBox!.x + titleCellBox!.width,
			'the title cell ends before the date column',
		).toBeLessThanOrEqual(dateBox!.x + 1)

		// AND the case number shows under the title.
		expect(identifier, 'the seeded case carries a case number').not.toBe('')
		const number = row.getByText(identifier, { exact: true }).first()
		await expect(number).toBeVisible()
		const numberBox = await number.boundingBox()
		expect(numberBox, 'the case number has a drawn box').not.toBeNull()
		// The link's own box runs past its clamped lines, so "under" is read
		// from where the title starts: the number is lines below it, not beside it.
		expect(
			numberBox!.y,
			'the case number sits below the title, not beside it',
		).toBeGreaterThan(titleBox!.y + 20)
	})
})
