/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shared navigation helpers for Dossiq e2e tests.
 *
 * The dossiq app ships a "Support Dossiq" dialog (`cn-support-dialog`)
 * that can auto-open over the app and whose modal-mask subtree intercepts
 * pointer events on the sidebar navigation — breaking nav clicks. Always
 * dismiss it before interacting with the app chrome.
 *
 * Navigation note: a direct deep-link `page.goto('/apps/dossiq/<route>')`
 * resets the Vue history-mode router to the Dashboard, so the deep-linked
 * route never renders its own view. Land on a route that resolves, then
 * click the sidebar nav entry (client-side) to reach the target view.
 */

import type { Locator, Page } from '@playwright/test'

import { expect } from '@playwright/test'
import { isOrApiPath } from './orApiPath.ts'

/**
 * The budget ONE full page load gets, in milliseconds.
 *
 * Measured, not guessed. A dossiq page load fetches and parses about 39 MB of
 * JavaScript (dossiq's own 17.1 MB in three bundles, decidiq's 12.0 MB
 * integration bundle, core's 5.6 MB and openregister's 4.4 MB, byte counts
 * from the network log of a CI trace), and on CI several Chromes do that at
 * once against one `php -S` on a four-vCPU runner. In the HTML report of run
 * 34585313834, a slow runner at four workers, all 354 page loads finished
 * within 27.4s, p99 25.6s, median 17.6s; on the green run 34581297676 the
 * median was 13.1s. Not one of the 87 four-worker jobs on 2026-09-10 and 11
 * logged a `page.goto` timeout — but #2517 later measured two of six SHARDED
 * runs failing on exactly that at the 30s this constant used to hold, and
 * #2513's own verification run hit an unrelated one that passed clean on
 * re-run. So this stays at 45s, the margin #2517 measured, until a run on
 * the current config (four workers, sharded) shows 30s holds again.
 *
 * It equals the config's `navigationTimeout` on purpose. Passing it at a call
 * site says that the budget of that load was sized, and keeps it sized if the
 * config default ever moves.
 */
export const PAGE_LOAD_MS = 45_000

/** `page.goto(url, PAGE_LOAD)`: one page load, at its measured budget. */
export const PAGE_LOAD = { timeout: PAGE_LOAD_MS } as const

/**
 * The test budget a journey of `loads` full page loads needs.
 *
 * 🔴 THE BUDGET HAS TO HOLD EVERY STEP'S OWN BUDGET, OR A FAILURE NAMES
 * NOTHING. The default test budget is 60s. A test that loads two pages gives
 * each load 45s, so two loads alone can spend more than it, and then the test
 * budget runs out before any load's does. Playwright then reports
 * `Test timeout of 60000ms exceeded.` and nothing else: the trace of
 * case-flow-human-steps.spec.ts:205 on run 34578124024 shows loads of 21.8s
 * and 21.0s and a third one 15s in when the budget ran out, with a message
 * that named none of them. Sized as below, a slow load fails as a slow load,
 * `page.goto: Timeout 45000ms exceeded`, naming its URL.
 *
 * `restMs` is everything that is not a page load. 30s covers the most any
 * two-load test spent outside its loads in the slow run's report (25.6s).
 *
 * @param loads  Full page loads the test makes, including those inside
 *               helpers such as `navTo`, which makes two.
 * @param restMs Budget for everything else the test does.
 * @return Milliseconds, for `test.setTimeout`.
 */
export function journeyBudget(loads: number, restMs = 30_000): number {
	return loads * PAGE_LOAD_MS + restMs
}

/**
 * The app's sidebar navigation container.
 *
 * @param page
 * @return The navigation locator.
 */
export function sidebarNav(page: Page) {
	return page.locator('[id^="app-navigation"]').first()
}

/**
 * Build the Settings foldout's entries, so its links are in the DOM.
 *
 * CnAppNav renders the `section: "settings"` entries (Case types, Flows, ...)
 * only after the foldout is first opened (`settingsListBuilt`); closed, the
 * list is not in the DOM at all. A reader that looks for those hrefs has to
 * open it first. Clicking the foldout's own button is what a user does; an app
 * without a Settings foldout is left alone.
 *
 * @param page The page.
 */
export async function openSettingsFoldout(page: Page): Promise<void> {
	const foldout = page.locator('[data-testid="cn-nav-settings"]').first()
	if ((await foldout.count()) === 0) {
		return
	}
	if ((await foldout.locator('.cn-app-nav__settings-list').count()) > 0) {
		return
	}
	await foldout.locator('button').first().click()
	await foldout
		.locator('.cn-app-nav__settings-list')
		.waitFor({ state: 'attached', timeout: 10_000 })
}

/**
 * Close a modal by testid if it is open, tolerating its absence.
 *
 * @param page   The page.
 * @param testid The modal's `data-testid-modal` value.
 */
async function closeModalIfOpen(page: Page, testid: string): Promise<void> {
	const modal = page.locator(`[data-testid-modal="${testid}"]`)
	if (await modal.isVisible().catch(() => false)) {
		await modal
			.getByRole('button', { name: 'Close' })
			.click()
			.catch(() => {})
		await modal.waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {})
	}
}

/**
 * Dismiss the "Support Dossiq" dialog if it is open. The dialog's
 * modal-mask intercepts pointer events on the navigation, so it must be
 * closed before any nav click.
 *
 * @param page
 */
export async function dismissSupportDialog(page: Page): Promise<void> {
	await closeModalIfOpen(page, 'cn-support-dialog')
	// The non-gating first-time-setup wizard mounts the same way and has the
	// same consequence: its modal-mask subtree swallows every click on the
	// app behind it. It only started appearing once CnAppRoot learned to tell
	// "the server reports this optional step as not done" from "the server
	// never mentioned it" — before that it could not open at all, so no spec
	// in this suite had ever had to account for it. It is dismissed here
	// rather than in each spec so a fresh browser profile (which has no
	// dismissal recorded, so the wizard DOES open) cannot silently redden
	// every click-driven test in the suite.
	await closeModalIfOpen(page, 'cn-wizard-dialog')
}

/**
 * Read every sidebar link as `{ label, href }` straight out of the DOM.
 *
 * Deliberately NOT `getByRole('link', …)`: most nav leaves live inside a
 * COLLAPSED group, so they are present in the DOM but `display:none`. A
 * role/visibility-based locator cannot see them, and the old implementation
 * therefore fell through to clicking a locator that matched nothing.
 *
 * @param page
 */
async function readNavLinks(
	page: Page,
): Promise<Array<{ label: string; href: string | null }>> {
	await openSettingsFoldout(page)
	return await sidebarNav(page)
		.locator('a')
		.evaluateAll((els) =>
			els.map((e) => ({
				label: (e.textContent || '').trim().replace(/\s+/g, ' '),
				href: e.getAttribute('href'),
			})),
		)
}

/**
 * Navigate to a dossiq view by its sidebar label.
 *
 * WHY THIS DEEP-LINKS INSTEAD OF CLICKING
 * ---------------------------------------
 * This helper used to land on the app root and CLICK the sidebar entry,
 * because of a belief — stated in this file for months — that "a cold deep
 * link resets the history-mode router to the Dashboard". Measured on a CI
 * runner (2026-08-04), that is false: `/index.php/apps/dossiq/cases`,
 * `/my-work`, `/doorlooptijd` and `/tasks` each render their own view on a
 * direct GET.
 *
 * The click path, by contrast, was the single largest cause of CI failure.
 * The nav renders its leaves inside COLLAPSED groups ("Work queue",
 * "Reports", "Personal settings"), so `My work`, `Workflow board`,
 * `Processing time`, `Objections` and `Appeals` are all
 * `display:none` on load. Playwright's `.click()` waits for actionability,
 * and this suite sets no `actionTimeout`, so each such click blocked for the
 * ENTIRE 60s test budget and then failed with a bare timeout that named an
 * element rather than the cause. 122 tests × up to 2×60s is what pushed the
 * job past the shared workflow's 45-minute cap, where it was cancelled having
 * run only 65 tests.
 *
 * Resolving the label to its `href` and navigating directly is immune to
 * collapsed groups, needs no group-expansion bookkeeping, and is faster.
 * ## Why a RegExp is accepted
 *
 * A pinned exact label is a standing tripwire. dossiq#1646 regrouped the work
 * surfaces and renamed three at once — `Cases` became `All issues`, and later `All cases`, the `My
 * work` PAGE became `Assigned to me` once the GROUP took that name, and
 * `Voorstellen` became `Proposals` — and every call site naming the old string
 * broke together. Three of them wrapped the call in `.catch(() => {})`, so they
 * did not break loudly: they carried on against whatever the Dashboard renders.
 *
 * Passing a RegExp lets a call site accept the label in either locale, and
 * survive a rename that keeps the meaning, without giving up the fail-fast
 * behaviour below.
 *
 * @param page
 * @param label exact sidebar label, or a RegExp matching it — e.g. 'Dashboard'
 *              or `/^(All cases|Alle zaken)$/`
 */
export async function navTo(page: Page, label: string | RegExp): Promise<void> {
	// TWO page loads, not one: this one to read the sidebar's links, the one
	// below to open the target. A test that calls this needs
	// `journeyBudget(2)` for this call alone.
	await page.goto('/index.php/apps/dossiq', PAGE_LOAD)
	await dismissSupportDialog(page)

	const matches = (l: string) =>
		typeof label === 'string' ? l === label : label.test(l)

	const links = await readNavLinks(page)
	// Prefer a real navigating entry; a group header renders as href="#".
	const target = links.find((l) => matches(l.label) && l.href && l.href !== '#')

	if (!target || !target.href) {
		// Fail FAST and by NAME. The old code swallowed this into two
		// full-length action timeouts and then silently asserted against the
		// Dashboard, so a renamed nav label surfaced as an unrelated
		// "element not found" 60s later.
		const available = links
			.filter((l) => l.href && l.href !== '#')
			.map((l) => l.label)
		throw new Error(
			`[dossiq e2e] navTo(${String(label)}): no navigating sidebar link matches.\n`
				+ `Available navigating labels: ${JSON.stringify(available)}`,
		)
	}

	await page.goto(target.href, PAGE_LOAD)
	await dismissSupportDialog(page)
}

/**
 * Navigate to a dossiq route that has no sidebar nav entry (e.g. the global
 * Tasks list, which the nav-dedup pass dropped as a top-level leaf). A direct
 * deep-link resets the history-mode router to the Dashboard, so land on a
 * resolving route first and then push the target route client-side via a
 * sidebar link is not possible — instead navigate from within the loaded SPA.
 *
 * @param page
 * @param route in-app vue-router path, e.g. '/tasks'
 */
export async function navToRoute(page: Page, route: string): Promise<void> {
	// A direct GET renders the target view — measured on a CI runner
	// (2026-08-04) for /cases, /my-work, /doorlooptijd and /tasks. The previous
	// `$router.push` dance existed only to work around a deep-link reset that
	// does not actually happen, and it silently went nowhere whenever the
	// router handle could not be reached (returning as if it had navigated).
	//
	// THE `/index.php` PREFIX IS NOT SAFE TO HARD-CODE (measured 2026-08-26).
	// The app's router base is `generateUrl('/apps/dossiq')`, which returns
	// `/index.php/apps/dossiq` only where Nextcloud's front-controller URLs are
	// in play; on an instance with pretty URLs (`htaccess.IgnoreFrontController`)
	// it returns `/apps/dossiq`. Against such an instance every prefixed URL
	// falls outside the router base, so vue-router matches its
	// `/:pathMatch(.*)*` catch-all and REDIRECTS TO THE DASHBOARD — and the
	// dashboard renders happily, so a spec asserting on generic content passes
	// while never having visited the route it named. Measured: `/cases` and
	// `/flows` both landed on "Dashboard" with the prefix and rendered
	// correctly without it.
	//
	// Probing both forms and keeping whichever actually resolves makes the
	// helper correct under either configuration rather than under the one the
	// CI runner happened to have.
	for (const url of [`/apps/dossiq${route}`, `/index.php/apps/dossiq${route}`]) {
		await page.goto(url, PAGE_LOAD)
		await dismissSupportDialog(page)
		// The catch-all redirect drops the requested path entirely, so a URL
		// that still carries it is the tell that the route resolved.
		if (new URL(page.url()).pathname.endsWith(route)) return
	}
	// Neither form resolved. Leave the page where the last attempt landed and
	// let the caller's own assertion report what is missing — throwing here
	// would mask a genuinely retired route, which several specs assert on.
}

/**
 * Open one case type on the Case types page and switch to one of its tabs.
 *
 * The case type is found on the list by its title and opened by clicking the
 * title, which is how an administrator reaches it; the tab is the page's own
 * tab strip (`role="tab"`).
 *
 * @param page  The page.
 * @param title The case type's title.
 * @param tab   The tab's label, English or Dutch.
 * @return Resolves once the tab is selected.
 */
export async function openCaseTypeTab(
	page: Page,
	title: string,
	tab: RegExp,
): Promise<void> {
	await navToRoute(page, '/settings/case-types')
	const row = page.getByRole('row').filter({ hasText: title })
	// The list pages: an instance with the shipped set holds 30+ case types,
	// so a run's own type is often not on the first page. Narrow the list by
	// its search box rather than paging, which finds it on any instance.
	const onFirstPage = await row
		.first()
		.waitFor({ state: 'visible', timeout: 15_000 })
		.then(() => true)
		.catch(() => false)
	if (!onFirstPage) {
		// The list's own search box (nextcloud-vue's "Search in this list");
		// the older page-specific placeholders stay for instances on an older
		// nextcloud-vue.
		const search = page.getByPlaceholder(
			/^(Search in this list|Zoeken in deze lijst|Search a case type|Zoek een zaaktype)/,
		)
		if (
			await search
				.first()
				.isVisible()
				.catch(() => false)
		) {
			await search.first().fill(title)
		}
	}
	await expect(
		row.first(),
		`the case type list should offer ${title}`,
	).toBeVisible({ timeout: 120_000 })
	// A row that opens its record carries a link over the whole row, which
	// takes the click from the title under it; follow that link when present.
	const link = row.first().getByTestId('cn-row-link')
	if ((await link.count()) > 0) {
		await link.first().click()
	} else {
		await row.first().getByText(title, { exact: true }).first().click()
	}
	await expect(page).toHaveURL(/\/settings\/case-types\/[^/]+$/, {
		timeout: 60_000,
	})
	// The page draws its editors either as tabs or, as the manifest's
	// CaseTypeDetail does now, as titled cards down one grid (Statuses,
	// Fields, Phases and tasks, ...). Click the tab when there is a strip;
	// otherwise bring the card of that title into view, scrolling so a card
	// that mounts when near the viewport is there.
	const strip = page.getByRole('tab', { name: tab })
	// The card's heading is the whole label: "Statuses, results and
	// attributes" (the blueprint) must not pass for "Statuses".
	const whole = new RegExp(
		tab.source.endsWith('$') ? tab.source : `${tab.source}$`,
		tab.flags,
	)
	// A declared widget draws its title in a .cn-widget-wrapper; a custom
	// widget (the Workflow canvas, Translations, ...) has its title as the
	// grid item's own heading, outside any wrapper.
	const card = page
		.locator('.cn-widget-wrapper, .cn-detail-page__grid-item')
		.filter({
			has: page.getByRole('heading', { name: whole }),
		})
	await expect(strip.or(card).first())
		.toBeAttached({ timeout: 60_000 })
		.catch(() => {})
	if (
		await strip
			.first()
			.isVisible()
			.catch(() => false)
	) {
		await strip.first().click()
		return
	}
	// Each card mounts only while its grid slot is near the viewport and
	// unmounts again when scrolled far off, and the wheel scrolls only what
	// is under the pointer. So walk the slots (each a group named by its
	// widget id) into view one by one until the card is there.
	const slots = page.locator('.cn-detail-page [role="group"][aria-label]')
	const total = await slots.count()
	for (let i = 0; i < total && (await card.count()) === 0; i++) {
		await slots
			.nth(i)
			.scrollIntoViewIfNeeded()
			.catch(() => {})
		await page.waitForTimeout(300)
	}
	await expect(
		card.first(),
		`the case type page should carry a ${tab} card or tab`,
	).toBeAttached({
		timeout: 60_000,
	})
	await card.first().scrollIntoViewIfNeeded()
}

/**
 * The dossiq admin settings page (`/settings/admin/dossiq`) renders its many
 * sections progressively — the lower ones (Case Email: Shared Mailbox,
 * KCC-werkplek Integration, …) only mount once scrolled near. Scroll to the
 * bottom in steps so every section's heading + fields are in the DOM before a
 * test asserts on them, then return to the top.
 *
 * @param page
 */
export async function loadAllAdminSections(page: Page): Promise<void> {
	// The admin page mounts its lower sections lazily as the viewport scrolls
	// near them, so drive real Playwright scrolls to the document bottom in a
	// few steps. The page does expensive layout on each scroll; the calling
	// tests use test.slow() so the per-test budget covers it.
	for (let i = 0; i < 4; i++) {
		await page
			.evaluate(() => window.scrollTo(0, document.body.scrollHeight))
			.catch(() => {})
		await page.waitForTimeout(500)
	}
	await page.evaluate(() => window.scrollTo(0, 0)).catch(() => {})
}

/**
 * Open the dossiq admin settings page on one of its tabs.
 *
 * The admin page is one CnAdminSettingsShell with tabs (General, System,
 * Integrations, Mail, Map layers, ..., Advanced; admin-settings-tabs), and a
 * tab mounts its sections only once selected. So a section is reached by its
 * tab, clicked as an administrator would, and then scrolled in.
 *
 * @spec openspec/specs/admin-settings/spec.md
 *
 * @param page The page.
 * @param tab  The tab's label (a count badge may follow it, so match the start).
 * @return Resolves once the tab is selected.
 */
export async function openAdminTab(page: Page, tab: RegExp): Promise<void> {
	await page.goto('/settings/admin/dossiq', {
		waitUntil: 'domcontentloaded',
		timeout: 60_000,
	})
	await expect(page).not.toHaveURL(/login/, { timeout: 10_000 })
	const button = page.getByRole('tab', { name: tab }).first()
	await expect(button, `the admin page should offer a ${tab} tab`).toBeVisible({
		timeout: 60_000,
	})
	await button.click()
	await expect(button).toHaveAttribute('aria-selected', 'true')
}

/**
 * Console / network errors that originate from Nextcloud core or the test
 * environment — NOT from the dossiq app — and must not fail a dossiq
 * coverage test. The dev instance emits a 500 on the core user-status
 * endpoint on every page load (`core: Failed to load user status`), which
 * surfaces as an un-attributed "Failed to load resource" console error.
 */
const NON_DOSSIQ_NOISE = [
	'favicon',
	'status.php',
	'Download the Vue Devtools',
	'Download the React',
	'user status', // core: Failed to load user status
	'/apps/user_status/',
	'Failed to load resource: the server responded with a status of 500', // generic, un-attributed
	// The dev/test instance serves a strict CSP (script-src 'nonce-…') with no
	// explicit worker-src, so the browser blocks registering dossiq's
	// service-worker.js. This is a CSP-hardening artifact of the test rig, not
	// an app-logic error — the page renders fine without the SW. (The URL is
	// dossiq-scoped so it is not caught by the generic filters above.)
	'service-worker.js',
	'worker-src',
	'violates the following Content Security Policy',
]

/**
 * Request URLs whose console errors are environment noise, matched against the
 * console message's LOCATION rather than its text.
 *
 * A failed subresource logs the bare text "Failed to load resource: the server
 * responded with a status of 404 (Not Found)" — the URL appears only in
 * `location()`. Filtering that text outright would hide real dossiq 404s, so
 * match the URL instead.
 *
 * dossiq probes optional cross-app capabilities on load (e.g. whether the
 * hermiq assistant is installed). On an instance that does not ship the other
 * app those probes 404 BY DESIGN, which is not a dossiq defect — the CI
 * instance installs only openregister alongside dossiq.
 */
const NON_DOSSIQ_URL_NOISE = [
	'/apps/hermiq/',
	'/apps/user_status/',
	'/status.php',
	'favicon',
]

/**
 * Attach console-error + 5xx listeners and return a live array of
 * dossiq-origin errors. Filters out known Nextcloud-core / environment
 * noise so a test fails only on errors the app itself is responsible for.
 * Read the returned array AFTER the page has settled.
 *
 * @param page
 */
export function trackDossiqErrors(page: Page): string[] {
	const errors: string[] = []
	// A single-object read that answers 404 is a DANGLING REFERENCE, not a
	// defect in the page that followed it. The browser logs "Failed to load
	// resource" for it with no url on the console message, so it has to be
	// recognised from the response instead.
	//
	// ⚠️ SCOPED TO 404, AND ONLY ON THE OBJECT ROUTE. A 5xx on the same path
	// still fails, and so does a 404 anywhere else, because either would be
	// this app's problem. What this admits is exactly one thing: a row whose
	// reference points at something that has been deleted.
	//
	// ⚠️ IT IS A RACE, NOT RESIDUE, and the difference decides whether
	// filtering is the right treatment. Four things were checked before this
	// was written this way:
	//
	//   - `FIXTURE_SCHEMAS` is already child-first — `case` 19th, `statusType`
	//     25th, `caseType` 27th — so one spec's own teardown never leaves its
	//     case pointing at a type it removed.
	//   - an archival case IS removed: `purgeObject` falls back through the
	//     trash DELETE to `occPurge`, and the 403 is what that fallback is for.
	//   - the run that produced these 404s left nothing behind: no
	//     "e2e teardown left objects behind" anywhere in its log.
	//   - the CI instance is installed fresh per run, so nothing carries over
	//     to accumulate.
	//
	// So the dashboard listed cases at one moment and resolved their types at
	// a later one, by which time a SIBLING spec's teardown had removed both.
	// Transient by construction, and invisible on one worker.
	let dangling = 0
	//
	// TWO PATHS ANSWER 404 AS DATA. `/api/objects/` is the dangling reference
	// described above. `/api/cases/` is OpenRegister's case layer, which
	// dossiq began reading in #2551, and `CasePlanPanel.readOpenRegisterPlan()`
	// catches its 404 on purpose: "a 404 is an answer: OpenRegister has no rows
	// for this case, which is what a BPMN case, an undrained case and a
	// caseType without a caseModel all look like". So every case without a plan
	// logs a console 404 the app has already handled and rendered around. The
	// allowlist did not learn that when the client shipped, and
	// `case-actions-menu.spec.ts` failed on it the first time the suite ran
	// again after decidiq#1300 revived it.
	page.on('response', (r) => {
		if (r.status() !== 404) {
			return
		}

		const url = r.url()
		if (isOrApiPath(url, 'objects/') || isOrApiPath(url, 'cases/')) {
			dangling += 1
		}
	})

	page.on('console', (m) => {
		if (m.type() !== 'error') return
		const text = m.text()
		if (NON_DOSSIQ_NOISE.some((n) => text.includes(n))) return

		// 🔴 URL NOISE IS FILTERED BEFORE THE PAIRING, NOT AFTER IT.
		//
		// The order is not cosmetic. `dangling` is a budget of 404s this app
		// asked for and handled, and a message that some OTHER app produced
		// must never be allowed to spend it. It used to be: a hermiq 404
		// (`/apps/hermiq/` is listed as environment noise below, and no hermiq
		// ships on this instance) reached the pairing first, decremented the
		// counter, and returned. A genuine handled 404 arriving afterwards
		// then found the budget at zero and was reported as an app error.
		//
		// Whether that happened on any given run depends on whether Chrome put
		// a url on the message, so this is a latent misattribution rather than
		// a proven cause of one. It is still the wrong order: a filter that
		// runs after the step it should have prevented does not filter, it
		// relabels. Same shape as the precondition-ordering defect in
		// `case-types-tabs.spec.ts`.
		const url = m.location()?.url ?? ''
		if (url && NON_DOSSIQ_URL_NOISE.some((n) => url.includes(n))) return

		if (dangling > 0 && text.includes('404 (Not Found)')) {
			// Paired one for one, and only downwards, so a second 404 with
			// nothing to answer for it still fails. The pairing relies on the
			// response event arriving before the console message it causes,
			// which is the order the browser reports them in; if that ever
			// inverts, this admits one error too few and the test says so.
			dangling -= 1
			return
		}
		errors.push(text)
	})
	page.on('response', (r) => {
		if (r.status() >= 500 && r.url().includes('/apps/dossiq/')) {
			errors.push(`HTTP ${r.status()} ${r.url()}`)
		}
	})
	return errors
}

/**
 * What a route query may carry for a manifest date token.
 *
 * A widget's `viewAllRoute` or a tile's `route` declares its window as a token
 * — `@today`, `@today+3d` — and the host resolves that token to a date before
 * it navigates. Both forms name the same day, so a test that pins the literal
 * fails on an implementation that resolved it and vice versa, while neither
 * outcome says anything about the filter the reader lands on.
 *
 * The KEY is what these assertions are about: a table that counts one set of
 * cases and a View all that lands on another is the dropped filter they exist
 * to catch. So match either spelling of the value, and keep the key exact.
 *
 * @param token The token as the manifest writes it, e.g. `@today+3d`.
 *
 * @return A pattern matching the token itself or the date it resolves to.
 */
export function dateTokenPattern(token: string): RegExp {
	const offset = /^@today(?:\+(\d+)d)?$/.exec(token)
	if (offset === null) {
		throw new Error(`dateTokenPattern: ${token} is not a @today token.`)
	}

	const day = new Date()
	day.setDate(day.getDate() + Number(offset[1] ?? 0))
	const resolved = day.toISOString().slice(0, 10)

	return new RegExp(`^(${token.replace('+', '\\+')}|${resolved})$`)
}

/**
 * Tick an `NcCheckboxRadioSwitch`, by clicking the control a person clicks.
 *
 * 🔴 `.check()` ON THE INPUT CANNOT WORK HERE, and it fails in a way that reads
 * as a hung page rather than as a wrong locator. The component renders a real
 * `<input type="checkbox">` underneath a `<span class="checkbox-content …">`
 * that carries the visible box and the label text. Playwright finds the input,
 * confirms it is "visible, enabled and stable", then retries the click for the
 * whole budget against:
 *
 *     <span … class="checkbox-content …"> intercepts pointer events
 *
 * So every actionability check passes and the click still never lands. That is
 * not an overlay to wait out; it is the component's own label, by design.
 *
 * The span carries `id="<input id>-label"`, which is the component's contract
 * and is what this uses. Clicking it is also what a user does, so the test
 * exercises the real path rather than forcing an event onto a hidden input.
 * `force: true` would also pass, and is rejected on purpose: it would silence a
 * genuine overlay later, which is the failure this suite can least afford.
 *
 * @param checkbox The `getByRole('checkbox')` locator for the input itself.
 *
 * @return Resolves once the box is ticked.
 */
export async function tickCheckbox(checkbox: Locator): Promise<void> {
	const id = await checkbox.getAttribute('id')
	if (id === null || id === '') {
		throw new Error(
			'tickCheckbox: the checkbox has no id, so its label cannot be '
				+ 'addressed. NcCheckboxRadioSwitch always sets one; if this '
				+ 'fires, the control is not that component.',
		)
	}

	await checkbox.page().locator(`#${id}-label`).click()
	await expect(checkbox).toBeChecked({ timeout: 10_000 })
}

/**
 * The option of one act in the case's "What you can do with this case" dialog.
 *
 * The dialog draws its acts as choice rows (board DqNextStep,
 * CnChoiceCards): one radio per act, valued `<kind>:<id>`, disabled with its
 * reason when the case does not allow it now. It replaced the per-act buttons
 * (`case-act-button-<id>`) the specs used to click.
 *
 * @param page The page with the dialog open.
 * @param act  The act id (a gesture such as `extend`, or a transition id).
 * @return The act's radio input.
 * @spec openspec/specs/case-management/spec.md
 */
export function caseActOption(page: Page, act: string): Locator {
	return page.getByTestId('case-acts-list').locator(`input[value$=":${act}"]`)
}

/**
 * The sentence that says why an act in the case's acts dialog is greyed out.
 *
 * Drawn inside the act's own choice row (CnChoiceCards), where the per-act
 * `case-act-reason-<id>` line used to be, so the row is what a spec reads.
 *
 * @param page The page with the dialog open.
 * @param act  The act id.
 * @return That act's row.
 * @spec openspec/specs/case-management/spec.md
 */
export function caseActReason(page: Page, act: string): Locator {
	// The row is the label around the act's radio; its text carries the
	// title, and for a greyed-out act the reason in place of the description.
	return page
		.getByTestId('case-acts-list')
		.locator('label', { has: page.locator(`input[value$=":${act}"]`) })
}

/**
 * Click one of a detail page's manifest header actions.
 *
 * These used to be buttons in the page header, so a test clicked them
 * directly. They are entries in the header's Actions menu now: CnDetailPage
 * feeds `headerActions` into CnActionsMenu instead of rendering a row of
 * buttons, which on a case with twelve of them squeezed the title to a stub.
 * The `data-testid` on each entry is unchanged, so the only new step is
 * opening the menu.
 *
 * The menu is `force-menu`, so nothing is inline and every entry is absent from
 * the DOM until it opens: a bare `getByTestId(...).click()` now fails with
 * `element(s) not found` after the full timeout, which reads as a missing
 * feature rather than as a closed menu. Hence this helper rather than an
 * open-the-menu line copied into each test.
 *
 * @param page The page showing the detail view.
 * @param testId The action entry's `data-testid`, e.g. `cn-action-copy-case`.
 *
 * @return Resolves once the entry has been clicked.
 */
export async function clickHeaderAction(page: Page, testId: string): Promise<void> {
	await openHeaderActionsMenu(page)
	const entry = page.getByTestId(testId)
	await expect(entry).toBeVisible({ timeout: 10_000 })
	await entry.click()
}

/**
 * Open a detail page's header Actions menu and wait for it to render.
 *
 * Split out from {@link clickHeaderAction} for the tests that assert on what
 * the menu holds — that Copy case is offered and Start is not, say — rather
 * than pressing one entry.
 *
 * Opening an already-open menu would close it, so this is a no-op when the
 * root already carries `action-item--open`.
 *
 * @param page The page showing the detail view.
 *
 * @return Resolves once the menu is open.
 */
export async function openHeaderActionsMenu(page: Page): Promise<void> {
	// `cn-detail-page-actions` lands on NcActions' ROOT div, not on the toggle:
	// NcActions renders its root with a class list and no attribute spread, so
	// Vue's fallthrough puts the testid there. That root is also what carries
	// `action-item--open`, which is the only open-state signal this version
	// publishes — the toggle button gets no `aria-expanded` of its own, so an
	// assertion on one would wait out its timeout on a menu that did open.
	const menu = page.getByTestId('cn-detail-page-actions')
	await expect(menu).toBeVisible({ timeout: 20_000 })

	const open = await menu.evaluate((el) =>
		el.classList.contains('action-item--open'),
	)
	if (!open) {
		await menu.locator('.action-item__menutoggle').click()
	}

	await expect(menu).toHaveClass(/action-item--open/, { timeout: 10_000 })
}

/**
 * The Sort section of an index page's sidebar, opened if it is closed.
 *
 * The sidebar draws the section in the card, list and map views (the table
 * sorts by its headers): a "Sort by" select with one option per entry of the
 * page's sort options, and a line naming the current order.
 *
 * @param page The Playwright page.
 * @return The Sort section.
 */
export async function openSortSection(page: Page): Promise<Locator> {
	const section = page.getByTestId('cn-index-sidebar-sort')
	if (!(await section.isVisible())) {
		await page.getByTestId('cn-actions-bar-filter-button').click()
	}
	await expect(section).toBeVisible({ timeout: 30_000 })
	return section
}

/**
 * Choose an order in the index sidebar's Sort section.
 *
 * @param page The Playwright page.
 * @param label The option's label, e.g. "Newest".
 */
export async function chooseSort(page: Page, label: string): Promise<void> {
	const section = await openSortSection(page)
	await section.getByRole('combobox').click()
	await page.getByRole('option', { name: label, exact: true }).click()
}

/**
 * Assert the order the index sidebar's Sort section names as current.
 *
 * An endpoint-ranked order (Urgency) is a fixed entry, which the section
 * names as "Current order: <label>".
 *
 * @param page The Playwright page.
 * @param label The option's label.
 */
export async function expectSort(page: Page, label: string): Promise<void> {
	const section = await openSortSection(page)
	// The line reads as a sentence ("Now: by urgency. ..."), so the label is
	// matched without regard to case.
	const wanted = new RegExp(label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'i')
	await expect(section.getByTestId('cn-index-sidebar-sort-current')).toContainText(
		wanted,
		{ timeout: 30_000 },
	)
}

/**
 * Assert that a case type's page lists one of its flows under Versions.
 *
 * The case type page does not print a flow's title: its Versions card
 * (manifest widget `case-type-versions`, an object-list over the type's
 * workflowTemplate rows) draws Version, Lifecycle status, Change note and
 * Updated. So the flow is first found by its title through the objects API,
 * which proves it belongs to this case type, and then its row is found on the
 * card by what the card shows of it: the change note (cut off on the card, so
 * its start) or, without one, its version. The card mounts when near the
 * viewport, so the page is scrolled until it is there.
 *
 * @spec openspec/specs/case-types/spec.md#an-on-request-package-installs-through-the-api
 *
 * @param page       The page, on the case type's detail page.
 * @param caseTypeId The case type's id.
 * @param flowTitle  The flow's (workflowTemplate's) title.
 * @return Resolves once the flow's row is visible on the Versions card.
 */
export async function expectFlowUnderVersions(
	page: Page,
	caseTypeId: string,
	flowTitle: string,
): Promise<void> {
	const flow = await page.evaluate(
		async ({ id, title }: { id: string; title: string }) => {
			const res = await fetch(
				`/index.php/apps/openregister/api/objects/dossiq/workflowTemplate?caseType=${encodeURIComponent(id)}&_limit=200`,
				{ headers: { Accept: 'application/json' } },
			)
			const body = await res.json().catch(() => null)
			const rows: any[] = Array.isArray(body) ? body : (body?.results ?? [])
			const row = rows.find((r) => r.title === title)
			return row
				? {
						version: String(row.version ?? ''),
						description: String(row.description ?? ''),
					}
				: null
		},
		{ id: caseTypeId, title: flowTitle },
	)
	expect(
		flow,
		`case type ${caseTypeId} should own the flow ${flowTitle}`,
	).not.toBeNull()

	// Every card's grid slot is there from the start, labelled by its widget
	// id; the card itself mounts once its slot is near the viewport and
	// unmounts again when scrolled far off, so bring the slot into view
	// rather than wheeling past it.
	const slot = page.getByRole('group', { name: 'case-type-versions', exact: true })
	await expect(
		slot,
		'the case type page should carry a Versions card',
	).toBeAttached({
		timeout: 60_000,
	})
	await slot.scrollIntoViewIfNeeded()
	const card = slot.locator('.cn-widget-wrapper').filter({
		has: page.getByRole('heading', { name: /^Versions$/ }),
	})
	await expect(card.first(), 'the Versions card should mount in view').toBeVisible(
		{
			timeout: 30_000,
		},
	)
	await card.first().scrollIntoViewIfNeeded()
	const shown =
		flow!.description.trim() !== ''
			? flow!.description.trim().slice(0, 40)
			: flow!.version
	// The card's cell shows a few rows; a case type with more flows than fit
	// (Handhavingszaak: two routes and a draft, with tied version numbers so
	// the order is not fixed) folds the rest behind View all, which opens the
	// workflow definitions list filtered to this case type.
	const inCard = card.first().getByRole('row').filter({ hasText: shown }).first()
	const viewAll = card.first().getByRole('link', { name: /^View all/ })
	await expect(
		inCard.or(viewAll).first(),
		`the Versions card should list the flow ${flowTitle} or lead to it`,
	).toBeVisible({ timeout: 30_000 })
	if (await inCard.isVisible()) {
		return
	}
	await viewAll.click()
	await expect(page).toHaveURL(/\/settings\/workflow-definitions/)
	await expect(
		page.getByRole('row').filter({ hasText: flowTitle }).first(),
		`View all on the Versions card should list the flow ${flowTitle}`,
	).toBeVisible({ timeout: 30_000 })
	await page.goBack()
}
