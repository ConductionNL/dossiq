import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const sidebarNav = (page: Page) => page.locator('[id^="app-navigation"]').first()

test.describe('Sidebar Navigation', () => {
	test('shows all navigation items', async ({ page }) => {
		await page.goto('/index.php/apps/dossiq')
		const nav = sidebarNav(page)

		// Main route entries that render as visible app-navigation links.
		// ("Documentation" is a `section: "footer"` external link in the
		// manifest — it lives in a collapsed footer area and is not a visible
		// top-level nav entry, so it is asserted separately below.)
		// Labels and visibility measured on a CI runner (2026-08-04). The
		// manifest ships "My work" (lower-case w), NOT "My Work", and a flat
		// "Cases" leaf — the "All cases" label this spec used to assert was
		// removed when the "Cases" GROUP IA was reverted, so it matched zero
		// links and the assertion could only ever fail.
		//
		// "Dashboard" was the only top-level visible leaf after dossiq#1646
		// gathered the work surfaces under a "My work" GROUP and "Cases" moved
		// into it as "All cases" — rendered but `display:none` until the group
		// is expanded, and asserted with the other collapsed leaves below.
		//
		// `contacts-domain` adds the second: Contacts is a top-level DOMAIN,
		// not a work surface, so it is a leaf beside Dashboard rather than a
		// sixth entry inside the group. It is asserted VISIBLE for that
		// reason — an entry that ends up inside a collapsed group is hidden,
		// and that failure is exactly the one this line exists to catch.
		for (const label of ['Dashboard', 'Contacts']) {
			await expect(
				nav.getByRole('link', { name: label, exact: true }),
			).toBeVisible()
		}

		// Collapsed-group leaves: present in the navigation, hidden until the
		// group is expanded. They must be matched by CSS, NOT by getByRole —
		// `display:none` removes an element from the accessibility tree, so
		// `getByRole` resolves to 0 elements even under `toHaveCount`.
		//
		// `/doorlooptijd` USED TO BE HERE and is deliberately gone (ADR-112,
		// dossiq#1583). Reports are no longer a nav group with one leaf per
		// report; they are one page of cards, reached from the footer. The
		// page stays routable — every other spec still reaches it with a
		// direct GET — but it no longer has a navigation entry of its own,
		// and asserting one is asserting the IA we retired.
		// The workflow board is the Cases list in board view (dossiq#3989), so
		// its entry ends in `/cases?_view=board`.
		// The queue and My work are views of the case list since the retired
		// routes of 19 October 2026 (RETIRED_ROUTES), so their entries end in
		// the saved view they open.
		for (const href of [
			'/cases?savedView=default:team-queue',
			'/cases?savedView=default:my-work',
			'/cases?_view=board',
			'/cases',
		]) {
			await expect(nav.locator(`a[href$="${href}"]`)).toHaveCount(1)
		}

		// And the group headers themselves are visible toggles. "Work queue" is
		// NOT among them any more — dossiq#1646 renamed the group to "My work"
		// after the surfaces it gathers, and renamed the PAGE that held that
		// name to "Assigned to me" so the sidebar does not read
		// "My work > My work". "Reports" is not among them either: it is a
		// footer link to the reports page, asserted below.
		for (const group of ['My work']) {
			await expect(
				nav.getByRole('link', { name: group, exact: true }),
			).toBeVisible()
		}

		// The reports page itself, in the footer between Documentation and
		// Features & roadmap. This is the entry the three retired report
		// leaves were replaced BY, so its absence would mean the reports
		// became unreachable rather than regrouped.
		//
		// Matched by TEXT, like the Documentation footer link below it and for
		// the same measured reason: a `section: "footer"` entry does not
		// render as a plain top-level `<a>` the way a nav leaf does, so an
		// href locator is the wrong instrument here.
		await expect(nav.getByText('Reports', { exact: true })).toHaveCount(1)

		// The Documentation footer link is present in the navigation DOM.
		await expect(nav.getByText('Documentation', { exact: true })).toHaveCount(1)
	})

	test('sidebar links point to correct URLs', async ({ page }) => {
		await page.goto('/index.php/apps/dossiq')
		const nav = sidebarNav(page)

		// Hrefs measured on a CI runner (2026-08-04). Note the rendered hrefs
		// carry the `/index.php` prefix — the bare `/apps/dossiq/...` values
		// this spec used to assert never matched what the nav actually emits.
		// "Tasks" is not a top-level nav entry; its /tasks route stays
		// deep-linkable and is covered by pages.spec.ts.
		//
		// Every entry below now lives in a collapsed group and is therefore
		// absent from the accessibility tree — `display:none` removes an
		// element from it, so `getByRole` resolves to zero even under
		// `toHaveCount`. Assert their href wiring via the DOM instead, checking
		// the label text travels with the expected link.
		const byHref = async (href: string, label: string) => {
			const link = nav.locator(`a[href="${href}"]`)
			await expect(link).toHaveCount(1)
			await expect(link).toHaveText(new RegExp(label))
		}
		await byHref('/index.php/apps/dossiq/cases', 'All cases')
		await byHref(
			'/index.php/apps/dossiq/cases?savedView=default:my-work',
			'Assigned to me',
		)
		await byHref('/index.php/apps/dossiq/cases?_view=board', 'Workflow board')
	})

	test('the retired workflow board address opens the Cases board', async ({
		page,
	}) => {
		// A bookmark of the old page must not land on the dashboard.
		await page.goto('/index.php/apps/dossiq/workflow-board')
		await expect(page).toHaveURL(/\/apps\/dossiq\/cases\?_view=board$/)
		await expect(page.locator('.cn-board-view')).toBeVisible({
			timeout: 30_000,
		})
	})

	test('settings button is visible', async ({ page }) => {
		await page.goto('/index.php/apps/dossiq')
		// The foldout button at the bottom of the app sidebar, which the
		// library labels "Advanced".
		//
		// The testid is still the right target, but the collision it was
		// guarding against is gone: the SettingsMenu nav entry was relabelled
		// "Configuration" under ADR-079 D4, precisely because two things
		// reading "Settings" rendered "Settings > Settings".
		await expect(
			page
				.getByTestId('cn-nav-settings')
				.getByRole('button', { name: 'Advanced' }),
		).toBeVisible()
	})

	test('clicking nav item navigates', async ({ page }) => {
		await page.goto('/index.php/apps/dossiq')

		// A "Support Dossiq" dialog can auto-open over the app and intercept
		// pointer events on the navigation. Dismiss it if present.
		const supportDialog = page.locator('[data-testid-modal="cn-support-dialog"]')
		if (await supportDialog.isVisible().catch(() => false)) {
			await supportDialog.getByRole('button', { name: 'Close' }).click()
			await expect(supportDialog).toBeHidden()
		}

		const nav = sidebarNav(page)

		// "All cases" (formerly "Cases", briefly "All issues") now sits INSIDE the collapsed "My
		// work" group, so it cannot be clicked until the group is expanded:
		// Playwright waits for actionability on a `display:none` element and
		// then fails with a timeout naming the element rather than the cause.
		//
		// Expanding first is what makes this a real click-path test. Navigating
		// straight to the href would pass without the group ever opening, which
		// is precisely the interaction a reader depends on.
		//
		// dashboard-my-work-split gave the group's own label a route (it now
		// opens the My Work landing page), so clicking the LABEL navigates
		// instead of expanding — the collapse CHEVRON is the only thing that
		// still toggles. Scoped to this one entry: Contacts is also a
		// collapsible group and carries the same "Open menu" accessible name.
		const workGroupEntry = page.getByTestId('cn-nav-entry-WorkGroup')
		await workGroupEntry
			.getByRole('button', { name: /^(Open menu|Collapse menu)$/ })
			.click()

		const casesLink = nav.getByRole('link', {
			name: /^(All cases|Alle zaken)$/,
		})
		await expect(casesLink).toBeVisible({ timeout: 15_000 })
		await casesLink.click()
		await expect(page).toHaveURL(/.*cases/)
	})

	// @e2e openspec/specs/my-work-landing/spec.md#scenario-clicking-the-label-navigates-without-requiring-expansion
	test('clicking the My work label opens My Work without requiring expansion', async ({
		page,
	}) => {
		// Land somewhere other than "/" first, so a navigation actually has to
		// happen for this assertion to mean anything.
		await page.goto('/index.php/apps/dossiq/cases')
		const nav = sidebarNav(page)
		await nav.getByRole('link', { name: 'My work', exact: true }).click()
		await expect(page).toHaveURL(/\/index\.php\/apps\/dossiq\/?$/)
	})
})
