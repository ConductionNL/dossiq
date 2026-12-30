/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One layout, the administrator's (REQ-DASH-014, DASH-014c): a reader who
 * opens the Dashboard sees the arrangement as it is and is given no way to
 * change it for themselves: no in-page "Edit layout" button, no personal
 * arrangement and no "Reset layout" option, neither on the page nor in its
 * Actions menu.
 *
 * The reader is a fresh account that is not an administrator. The page is
 * read once the cards have drawn, so "nothing to edit with" is read from a
 * page that has finished loading.
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-014-dashboard-layout-mvp
 */

import { expect, test } from '@playwright/test'
import {
	captureStorageState,
	ensureUser,
	provisioningContext,
	storageStatePath,
} from './helpers/auth.ts'
import { REGISTER } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const READER = process.env.DOSSIQ_E2E_LAYOUT_READER ?? 'e2e-layout-reader'
const PASSWORD =
	process.env.DOSSIQ_E2E_LAYOUT_READER_PASSWORD ?? 'e2eLayoutReader!2026'
const READER_STATE = storageStatePath(READER)

const EDIT_CONTROL =
	/^(Edit|Edit layout|Reset layout|Customi[sz]e|Edit dashboard|Bewerken|Indeling bewerken|Indeling herstellen)$/i

test.describe('the Dashboard layout for a reader', () => {
	test.use({ storageState: READER_STATE })

	test.beforeAll(async ({ playwright, browser, baseURL }) => {
		const provisioning = await provisioningContext(playwright, String(baseURL))
		try {
			await ensureUser(provisioning, '', READER, PASSWORD)
		} finally {
			await provisioning.dispose()
		}
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: READER,
			password: PASSWORD,
			statePath: READER_STATE,
		})
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-014c-one-layout-the-administrators
	test('offers no Edit layout button, no Reset layout and no personal arrangement', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 1000 })
		await page.goto(`/apps/${REGISTER}/dashboard`, PAGE_LOAD)
		await dismissSupportDialog(page)

		// The page has drawn its cards: there is an arrangement to be read.
		await expect(page.locator('.grid-stack-item').first()).toBeVisible({
			timeout: 60_000,
		})
		const header = page
			.getByRole('button', { name: /^(New case|Nieuwe zaak)/ })
			.first()
		await expect(header).toBeVisible({ timeout: 30_000 })

		await expect(page.getByRole('button', { name: EDIT_CONTROL })).toHaveCount(0)
		await expect(page.getByRole('link', { name: EDIT_CONTROL })).toHaveCount(0)

		// Nor in the Actions menu, where the reader has one: it holds no layout entry.
		const actions = page.getByRole('button', { name: /^(Actions|Acties)$/ })
		if ((await actions.count()) > 0) {
			await actions.first().click()
			await expect(page.getByRole('menuitem').first()).toBeVisible({
				timeout: 15_000,
			})
			await expect(
				page.getByRole('menuitem', { name: EDIT_CONTROL }),
			).toHaveCount(0)
		}
		await expect(page.getByText(EDIT_CONTROL)).toHaveCount(0)

		// And the grid cannot be rearranged by dragging: its items are locked.
		const locked = await page
			.locator('.grid-stack')
			.first()
			.evaluate((grid) => {
				const el = grid as HTMLElement & {
					gridstack?: {
						opts?: { disableDrag?: boolean; staticGrid?: boolean }
					}
				}
				const opts = el.gridstack?.opts
				return opts === undefined
					? null
					: Boolean(opts.staticGrid || opts.disableDrag)
			})
		expect(
			locked === null || locked === true,
			"the reader's grid is not draggable",
		).toBe(true)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-a-reader-is-offered-no-add-widget-dialog
	test('shows no Add widget button and no in-page Edit button', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 1000 })
		await page.goto(`/apps/${REGISTER}/dashboard`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.locator('.grid-stack-item').first()).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			page.getByRole('button', { name: /^(New case|Nieuwe zaak)/ }).first(),
		).toBeVisible({ timeout: 30_000 })

		await expect(
			page.getByRole('button', { name: /^(Add widget|Widget toevoegen)/i }),
		).toHaveCount(0)
		await expect(
			page.getByRole('button', { name: /^(Edit|Bewerken)$/i }),
		).toHaveCount(0)
	})
})
