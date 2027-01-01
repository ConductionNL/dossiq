/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The bottom-left app chrome, in a browser (ADR-114).
 *
 * gate-107 reads the manifest and can prove the entries are DECLARED. It
 * cannot prove they RENDER, and this programme has already produced three
 * defects of exactly that shape: an icon name that is not registered renders
 * NO glyph (no fallback, no console error, and four apps shipped it), an entry
 * whose `route` names a page the app does not host renders a row that goes
 * nowhere, and `nav.includePersonalSettings: false` silently removed the entry
 * reaching the user's notification preferences in two apps.
 *
 * ⚠️ SCOPE EVERY SELECTOR TO `[data-testid="cn-nav"]`. An unscoped selector
 * also matches Nextcloud's own user menu, which is attached-but-hidden:
 * `waitFor({state:'attached'})` passes on it and the click never becomes
 * actionable, so the spec fails with "Target page has been closed" — a timeout
 * wearing a crash's clothes.
 *
 * ⚠️ SETTINGS ENTRIES ARE ATTACHED, NOT VISIBLE, inside a collapsed foldout.
 */

import { expect, test } from '@playwright/test'
import { openSettingsFoldout, PAGE_LOAD } from './helpers/nav.ts'

const APP_BASE = '/index.php/apps/dossiq'

test.describe('app chrome (ADR-114)', () => {
	test.beforeEach(async ({ page }) => {
		await page.goto(`${APP_BASE}/`, {
			...PAGE_LOAD,
			waitUntil: 'domcontentloaded',
		})
		await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
			timeout: 30_000,
		})
	})

	test('the footer reads Documentation, Marketplace, Features & roadmap, each with a glyph', async ({
		page,
	}) => {
		const footer = page.locator(
			'[data-testid="cn-nav"] .cn-app-nav__footer-list',
		)
		await expect(footer).toBeAttached({ timeout: 15_000 })

		const rows = footer.locator('li')
		// The list is attached before its rows are drawn; reading the texts at
		// once read an empty list under load.
		await expect(rows.filter({ hasText: /roadmap/i }).first()).toBeVisible({
			timeout: 15_000,
		})
		const texts = (await rows.allInnerTexts())
			.map((t) => t.trim())
			.filter(Boolean)

		// ORDER is the rule, not the numbers, and not the entry ids either:
		// this app reaches its reports through an entry called AnalyticsGroup
		// LABELLED "Reports". It sits in the Advanced foldout now, so the
		// footer must no longer carry it.
		const seen = texts.filter((t) =>
			/Documentation|Marketplace|Reports|roadmap/i.test(t),
		)
		expect(seen.length).toBe(3)
		expect(seen[0]).toMatch(/Documentation/i)
		expect(seen[1]).toMatch(/Marketplace/i)
		expect(seen[2]).toMatch(/roadmap/i)

		for (const row of await rows.all()) {
			await expect(
				row.locator('svg, .material-design-icon').first(),
			).toBeAttached()
		}
	})

	test('Reports carries the three reports as cards', async ({ page }) => {
		// Reports sits in the Advanced foldout, so open it first.
		const nav = page.locator('[data-testid="cn-nav"]')
		await nav.locator('[data-testid="cn-nav-settings"]').click()
		await nav
			.locator('[data-testid="cn-nav-entry-AnalyticsGroup"]')
			.getByRole('link', { name: /^Reports$/ })
			.first()
			.click()
		await expect(page).toHaveURL(/\/apps\/dossiq\/reports(\?|$)/, {
			timeout: 15_000,
		})

		// Named individually rather than counted: a count assertion reds on
		// ADDING a report, passes on a swap, and never names what went missing.
		// The labels are board DqRapportages' words (src/manifest.json, 23 Nov).
		for (const label of ['Lead time', 'Deadlines', 'Process analysis']) {
			await expect(page.getByText(label, { exact: true }).first()).toBeVisible(
				{ timeout: 15_000 },
			)
		}
	})

	test('the report pages behind the cards are still routable', async ({
		page,
	}) => {
		test.slow()

		// Process mining had NO menu entry before it was carded — it was a
		// standalone route reachable only if you already knew the URL. Carding
		// it gave it an entry point; this proves the route still answers.
		for (const path of ['/process-mining', '/termijn-dashboard']) {
			// 🔴 `domcontentloaded`, NOT the default `load`. Nextcloud's
			// notification poll keeps the network busy, so waiting for the load
			// event waits for something that does not settle — the loop dies
			// partway through and names whichever route it was on, which reads
			// as a broken route. The SPA mounts after DOM ready, and the
			// assertions below are what prove the mount.
			await page.goto(`${APP_BASE}${path}`, {
				...PAGE_LOAD,
				waitUntil: 'domcontentloaded',
			})
			await expect(page).toHaveURL(new RegExp(`${path}(\\?|$)`), {
				timeout: 15_000,
			})
			await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible()
		}
	})

	// No citation, on purpose. This test used to cite
	// openspec/specs/analytics-dashboard-surface/spec.md
	// with no anchor, which names a change-local file gate 19 cannot read and
	// credits no scenario. Every scenario in it is about page topology (dashboard type,
	// one heading, no nesting) and this test asserts none of that. The nearest
	// canonical scenario, `termijn-reporting::dashboard-kpi-endpoint-returns-aggregates`,
	// names a path, a field and a cache the endpoint does not have, so moving
	// the citation there would make it false. It stays as the regression
	// guard for the rename it was written for (e2e-citation-integrity, audit
	// group 3).
	test('the deadline-monitoring report loads its KPIs from the dossiq route', async ({
		page,
	}) => {
		// The store addressed /apps/procest/ after the rename, so the page
		// mounted and every figure 404'd. Assert the REQUEST, because the
		// empty state and the broken state look the same on screen.
		const kpiResponses: Array<{ status: number; url: string }> = []
		page.on('response', (r) => {
			if (r.url().includes('/api/deadlines/dashboard/kpi')) {
				kpiResponses.push({ status: r.status(), url: r.url() })
			}
		})
		await page.goto(`${APP_BASE}/termijn-dashboard`, {
			...PAGE_LOAD,
			waitUntil: 'domcontentloaded',
		})
		await expect
			.poll(() => kpiResponses.length, { timeout: 30_000 })
			.toBeGreaterThan(0)
		for (const r of kpiResponses) {
			expect(r.url, 'the request must address the dossiq app id').toContain(
				'/apps/dossiq/',
			)
			expect(r.status, r.url).toBeLessThan(400)
		}
	})

	test('Features & roadmap lists the shipped features', async ({ page }) => {
		// The page reads its list from initial state (ADR-018); dossiq handed
		// it nothing, so the tab was empty while docs/features.json held 23.
		await page.goto(`${APP_BASE}/features-roadmap`, {
			...PAGE_LOAD,
			waitUntil: 'domcontentloaded',
		})
		await expect(page.locator('.cn-features-and-roadmap-view')).toBeVisible({
			timeout: 30_000,
		})
		// CnFeaturesBoard draws each feature as a row or a card, both tagged
		// `cn-features-board-feature`.
		const features = page.locator('[data-testid="cn-features-board-feature"]')
		await expect(features.first()).toBeVisible({
			timeout: 15_000,
		})
		expect(await features.count()).toBeGreaterThan(5)
	})

	// @e2e openspec/specs/features-roadmap/spec.md#the-comparison-is-one-link-away
	//
	// The comparison left this page for dossiq.conduction.nl/compare on
	// 2026-10-07 (Ruben: how an app compares belongs on its public site). Its
	// caveats and tallies are asserted in tests/vitest/capabilityComparisonCopy.spec.js
	// and tests/vitest/capabilityComparison.spec.js; this test pins the two
	// things only a browser can: the tab is gone, and the link to its new home
	// is on the page.
	test('the features page links to the comparison from its notice instead of carrying it', async ({
		page,
	}) => {
		await page.goto(`${APP_BASE}/features-roadmap`, {
			...PAGE_LOAD,
			waitUntil: 'domcontentloaded',
		})
		const notice = page.locator('.cn-features-board__notice')
		await expect(notice).toBeVisible({ timeout: 30_000 })

		const link = notice.getByRole('link', { name: 'conduction.nl' })
		await expect(link).toHaveAttribute('href', /\/compare$/)
		await expect(link).toHaveAttribute('target', '_blank')

		await expect(
			page.getByRole('tab', { name: 'How dossiq compares' }),
		).toHaveCount(0)
		await expect(page.getByText('Before you use this table')).toHaveCount(0)
	})

	test('the settings foldout carries Personal settings, Admin settings and Flows', async ({
		page,
	}) => {
		const nav = page.locator('[data-testid="cn-nav"]')

		await expect(nav.locator('[data-testid="cn-nav-settings"]')).toBeAttached({
			timeout: 15_000,
		})
		// The foldout builds its entries the first time it opens.
		await openSettingsFoldout(page)
		await expect(
			nav.locator('[data-testid="cn-nav-personal-settings"]'),
		).toBeAttached()
		await expect(
			nav.locator('[data-testid="cn-nav-entry-FlowsMenu"]'),
		).toBeAttached()

		// ⚠️ The testid is on the <li> WRAPPER, not the <a>. Asserting href on
		// the wrapper reads back null and fails against a real browser, which
		// is invisible to `playwright test --list`.
		const admin = nav.locator('[data-testid="cn-nav-admin-settings"]')
		await expect(admin).toBeAttached()
		await expect(admin.locator('a').first()).toHaveAttribute(
			'href',
			/\/settings\/admin\/dossiq$/,
		)
	})

	test('Case types and Map layers stay in the settings foldout', async ({
		page,
	}) => {
		// Both configure how cases behave rather than reporting on them, so
		// ADR-114 keeps them out of the four-item footer. Asserted directly so
		// a later promotion fails here rather than in the footer-order test,
		// where the cause would be much harder to read.
		const nav = page.locator('[data-testid="cn-nav"]')
		await openSettingsFoldout(page)
		for (const id of ['CaseTypesMenu', 'ObjectTypesMenu', 'WmsLayersMenu']) {
			await expect(
				nav.locator(`[data-testid="cn-nav-entry-${id}"]`),
			).toBeAttached({ timeout: 15_000 })
		}
	})
})
