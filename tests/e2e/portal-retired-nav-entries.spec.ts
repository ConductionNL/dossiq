/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The in-app portal surfaces are gone from the sidebar (REQ-PORTAL-004).
 *
 * The supplier dashboard, the citizen's case and notification pages and the
 * inspections page moved to portaliq. Their Vue views, manifest fragments,
 * routes and the `PortaalGroup` nav group were removed. A unit test can pin
 * the manifest; only a browser shows what the sidebar finally renders once the
 * manifest fragments and the menu layout are merged.
 *
 * Every link is read straight out of the DOM, because most nav leaves sit in
 * collapsed groups and are `display:none` until opened: a visibility-based
 * locator would pass for an entry that is merely folded away.
 *
 * Labels are matched in English and Dutch, because the instance may run in
 * either; the hrefs are locale-free and are checked as well.
 */

import { expect, test } from '@playwright/test'
import { dismissSupportDialog, PAGE_LOAD, sidebarNav } from './helpers/nav.ts'

/** The labels the retired entries carried, in both locales. */
const RETIRED_LABELS = [
	/leverancier|supplier/i,
	/^(my cases|mijn zaken)$/i,
	/^(my notifications|mijn notificaties)$/i,
	/^(inspections|inspecties)$/i,
	/^(portal|portaal)$/i,
]

/** The routes the retired Vue views were mounted on. */
const RETIRED_ROUTES = /\/(leverancier|portaal|inspecties)(\/|$|\?|#)/i

test.describe('REQ-PORTAL-004 the retired portal surfaces', () => {
	test.setTimeout(75_000)

	test.beforeEach(async ({ page }) => {
		await page.goto('/index.php/apps/dossiq', PAGE_LOAD)
		await dismissSupportDialog(page)
	})

	// @e2e portal-contribution::retired-portal-nav-entries-no-longer-render
	test('no supplier, citizen or inspection entry is left in the sidebar', async ({
		page,
	}) => {
		const nav = sidebarNav(page)
		await expect(nav).toBeVisible()

		const links = await nav.locator('a').evaluateAll((els) =>
			els.map((el) => ({
				label: (el.textContent || '').trim().replace(/\s+/g, ' '),
				href: el.getAttribute('href') ?? '',
			})),
		)

		// THE CONTROL. Without it the absence below passes on a sidebar that
		// failed to render at all.
		expect(
			links.length,
			'the sidebar renders its entries; an empty one would pass every absence vacuously',
		).toBeGreaterThan(5)
		expect(
			links.some((link) => /^(dashboard)$/i.test(link.label)),
			`the Dashboard entry is there; the sidebar holds ${JSON.stringify(links.map((l) => l.label))}`,
		).toBe(true)

		const retiredByLabel = links.filter((link) =>
			RETIRED_LABELS.some((label) => label.test(link.label)),
		)
		expect(retiredByLabel, 'no entry carries a retired label').toEqual([])

		const retiredByRoute = links.filter((link) => RETIRED_ROUTES.test(link.href))
		expect(retiredByRoute, 'no entry points at a retired route').toEqual([])
	})
})
