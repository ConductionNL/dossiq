/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Three things a clean install got wrong, all of them "the app declared it,
 * wired it, shipped it, and no user could reach it".
 *
 * 1. The case-type row menu carried blank rows — action entries with no label
 *    and no icon, which CnRowActions still draws as full-height clickable
 *    items. 15 shipped across 6 pages of this manifest.
 * 2. The index opened an edit MODAL over a record that has its own detail
 *    page, and that modal shows only the schema's flat scalars — so a case
 *    type's statuses, results, roles and properties were uneditable from the
 *    surface that claimed to edit it.
 * 3. The optional setup step that loads the sample data was reported by the
 *    server and suppressed by the shell, so a fresh install had 88 case types,
 *    zero cases, and no affordance anywhere to load any.
 *
 * These assert the USER-VISIBLE end of each. The unit suites pin the
 * mechanisms (CnAppRoot.setupGate / CnIndexPageEditTarget /
 * CnPageRendererEditTarget in @conduction/nextcloud-vue,
 * SetupControllerStatusTest here).
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	dismissSupportDialog,
	openSettingsFoldout,
	PAGE_LOAD,
} from './helpers/nav.ts'

/**
 * Open the case-types index by ROUTE, not by sidebar label.
 *
 * `navTo()` resolves a nav entry by its exact visible text, which is
 * translated: on a Dutch-locale instance the sidebar reads "Zaaktypen", not
 * "Case types", and the helper fails by name with a list of Dutch labels. A
 * spec that asserts on case types has no business also asserting on the
 * language the instance happens to run in.
 *
 * @param page The page.
 */
async function gotoCaseTypes(page: Page): Promise<void> {
	await page.goto('/index.php/apps/dossiq', PAGE_LOAD)
	await dismissSupportDialog(page)
	await openSettingsFoldout(page)
	const href = await page.evaluate(() => {
		const nav = document.querySelector('[id^="app-navigation"]')
		const link = nav
			? [...nav.querySelectorAll('a')].find((a) =>
					/\/settings\/case-types$/.test(a.getAttribute('href') || ''),
				)
			: null
		return link ? link.getAttribute('href') : null
	})
	if (!href) {
		throw new Error(
			'[dossiq e2e] no sidebar link routes to /settings/case-types — the Case types menu entry is missing from the manifest or the nav did not render.',
		)
	}
	await page.goto(href, PAGE_LOAD)
}

/**
 * Open the row-actions overflow menu on the first table row.
 *
 * @param page The page.
 * @return The opened menu locator.
 */
async function openFirstRowMenu(page: Page) {
	// The list opens with a section row ("Own case types") that carries no
	// button, so take the first row that has one: a case type's own row.
	const row = page
		.locator('tbody tr')
		.filter({ has: page.locator('button') })
		.first()
	await expect(row).toBeVisible({ timeout: 30000 })
	// The overflow trigger is the only button in the row-actions cell.
	await row.locator('button').last().click()
	const menu = page.locator('[role="menu"]').last()
	await expect(menu).toBeVisible({ timeout: 10000 })
	return menu
}

/**
 * The Nextcloud CSRF request token for the loaded page.
 *
 * NOT `meta[name=requesttoken]`: that meta tag does not exist on NC 34, so a
 * lookup through it yields `undefined`, the header goes out empty, and the
 * request comes back `412 {"message":"CSRF check failed"}` — a refusal that a
 * caller checking only for a 2xx reads as data. The token lives on
 * `OC.requestToken`, with `<head data-requesttoken>` as the fallback.
 *
 * @param page The page.
 * @return The token, or an empty string.
 */
async function requestToken(page: Page): Promise<string> {
	return await page.evaluate(() => {
		const w = window as unknown as { OC?: { requestToken?: string } }
		return (
			w.OC?.requestToken
			|| document.head.getAttribute('data-requesttoken')
			|| ''
		)
	})
}

/**
 * Read `/api/setup/status` from the loaded page, with CSRF.
 *
 * @param page The page.
 * @return The parsed status payload, or null when the answer was not one.
 */
async function readSetupStatus(page: Page): Promise<any> {
	const token = await requestToken(page)
	return await page.evaluate(async (tok) => {
		const res = await fetch('/index.php/apps/dossiq/api/setup/status', {
			headers: { Accept: 'application/json', requesttoken: tok },
		})
		const body = await res.json().catch(() => null)
		return body && body.steps ? body : null
	}, token)
}

/**
 * Fetch the app's main bundle — the artefact the browser actually loaded.
 *
 * The URL is read off the page's own `<script src>` rather than hardcoded:
 * `/apps/dossiq/js/dossiq-main.js` answers 200 with the app's HTML shell, not
 * the bundle, so a hardcoded path yields a page that contains none of the
 * strings being looked for and fails as though the code were missing.
 *
 * @param page The page.
 * @return The bundle source.
 */
async function mainBundleSource(page: Page): Promise<string> {
	return await page.evaluate(async () => {
		const el = [...document.querySelectorAll('script[src]')].find((s) =>
			/dossiq-main\.js/.test(s.getAttribute('src') || ''),
		)
		if (!el) return ''
		const res = await fetch(el.getAttribute('src') as string)
		return res.ok ? await res.text() : ''
	})
}

// 🔴 SIX CITATIONS WITHDRAWN 2026-09-12, AND THEY NAMED A TASK, NOT A
// REQUIREMENT. Every test in this describe and the next carried
// `openspec/changes/archive/2026-06-13-case-types-04-property-doc-decision-tabs/tasks.md#TASK-CT-13`.
//
// Three things are wrong with that, and the first is the one that matters.
// TASK-CT-13 is a task, and a `tasks.md` entry declares no scenario, so no
// gate can ever credit it and no reader can check a claim against it. Read
// it and the citation gets worse rather than better: the task is
// `[x] DEFERRED`, and what it defers is a smoke run over the SEVEN-TAB case
// type detail integration. None of these six tests opens a tab. They are
// about the row action menu and about Edit opening a page instead of a
// dialog, which is a different defect entirely.
//
// So the citation claimed a deferred task's subject while proving something
// else, and it read as coverage of the seven tabs for as long as it stood.
//
// WHERE THE REAL REQUIREMENTS ARE. The tabs are `case-types` REQ-CT-15. It
// described wireframe 3.7's six tabs, which the page no longer has; since
// dossiq#2591 it states board DqCaseType's tabs, and
// `case-type-page-tabs.spec.ts` covers CT-15a and CT-15b in a browser.
//
// NO SCENARIO STATES WHAT THESE SIX DO PROVE. `case-types` has no scenario
// for row-menu labels, and none anywhere in `openspec/specs` states the
// modal-versus-page rule these tests guard (searched 2026-09-12). Writing
// one is not this file's call: the rule comes from ADR-044 and applies to
// every index in the fleet, so it belongs in a capability, not invented
// here to give six tests a home. They stay uncited and keep guarding the
// defect they were written for.
test.describe('Case types — the row action menu', () => {
	test.setTimeout(120_000)

	// Uncited on purpose: see the note above this describe.
	test('every entry in the row menu has a visible label', async ({ page }) => {
		await gotoCaseTypes(page)
		const menu = await openFirstRowMenu(page)

		const items = menu.locator('[role="menuitem"], li')
		const count = await items.count()
		expect(count).toBeGreaterThan(0)

		const labels: string[] = []
		for (let i = 0; i < count; i++) {
			labels.push(((await items.nth(i).innerText()) || '').trim())
		}

		// The defect, stated exactly: an entry that renders as empty space.
		// Reading every label and asserting on the SET means a regression names
		// itself instead of surfacing as "expected 4, got 7".
		expect(labels.filter((l) => l === '')).toEqual([])
	})

	// Uncited on purpose: see the note above this describe.
	test('the menu offers View and Edit exactly once each', async ({ page }) => {
		// The manifest used to hand-roll a `view` action next to the built-in
		// one; both now resolve to the same detail route, so only one should
		// remain.
		await gotoCaseTypes(page)
		const menu = await openFirstRowMenu(page)
		const text = ((await menu.innerText()) || '').trim()

		expect(text.match(/\bView\b/g) || []).toHaveLength(1)
		expect(text.match(/\bEdit\b/g) || []).toHaveLength(1)
	})
})

// EDIT OPENS THE FORM, VIEW OPENS THE PAGE (30 Nov 2026). These two tests
// asserted that Edit routed to the detail page. nextcloud-vue retired that
// routing: CnPageRenderer no longer derives `editOpensDetail`, because Edit
// bound to the row-open navigation did exactly what View does and left the
// form unreachable from the list (CnPageRenderer, "Opening a record and
// editing it are different acts"). A page that wants the old routing opts in
// with `config.editOpensDetail: true`; CaseTypes does not, and its form is
// the curated two-column one (`formColumns: 2`, `includeFields`: the
// case-type core plus processingDeadline and validFrom, every one of them
// also on CaseTypeDetail). The relation lists, statuses and tabs stay on the
// detail page, which View reaches (tests in the next describe).
test.describe('Case types: Edit opens the record form, View opens the page', () => {
	test.setTimeout(120_000)

	// Uncited on purpose: see the note above the row-menu describe.
	test('Edit opens the case type form over the index', async ({ page }) => {
		await gotoCaseTypes(page)
		const menu = await openFirstRowMenu(page)

		await menu.getByText('Edit', { exact: true }).click()

		const form = page.getByRole('dialog').filter({ hasText: 'Edit Case type' })
		await expect(form).toBeVisible({ timeout: 20000 })
		// The curated form, not the schema's 41 flat properties: Title first,
		// the term among the fields.
		await expect(form.getByLabel('Title', { exact: true })).toBeVisible()
		await expect(
			form.locator('label[for="cn-form-processingDeadline"]'),
		).toBeVisible()
		await expect(page).toHaveURL(/\/settings\/case-types$/)
	})

	// Uncited on purpose: see the note above the row-menu describe.
	test('Edit and View are different acts: Cancel leaves the index as it was', async ({
		page,
	}) => {
		await gotoCaseTypes(page)
		const menu = await openFirstRowMenu(page)

		await menu.getByText('Edit', { exact: true }).click()
		const form = page.getByRole('dialog').filter({ hasText: 'Edit Case type' })
		await expect(form).toBeVisible({ timeout: 20000 })
		await form.getByRole('button', { name: 'Cancel' }).click()
		await expect(form).toHaveCount(0, { timeout: 10000 })
		await expect(page).toHaveURL(/\/settings\/case-types$/)
	})
})

test.describe('Case type detail — the record can be edited there', () => {
	test.setTimeout(120_000)

	// Uncited on purpose: see the note above this describe.
	test('the detail page offers an Edit button', async ({ page }) => {
		// Without this the change above would simply have made every case type
		// read-only — which is what "0 of 233 detail pages declared an edit
		// action" measured across the fleet.
		await gotoCaseTypes(page)
		const menu = await openFirstRowMenu(page)
		await menu.getByText('View', { exact: true }).click()
		await expect(page).toHaveURL(/\/settings\/case-types\/[^/]+$/, {
			timeout: 20000,
		})

		await expect(
			page.locator('[data-testid="cn-detail-page-edit"]'),
		).toBeVisible({ timeout: 20000 })
	})

	// Uncited on purpose: see the note above this describe.
	test('the Edit button opens the record form', async ({ page }) => {
		await gotoCaseTypes(page)
		const menu = await openFirstRowMenu(page)
		await menu.getByText('View', { exact: true }).click()
		await expect(page).toHaveURL(/\/settings\/case-types\/[^/]+$/, {
			timeout: 20000,
		})

		await page.locator('[data-testid="cn-detail-page-edit"]').click()
		await expect(page.getByRole('dialog')).toBeVisible({ timeout: 20000 })
	})
})

test.describe('Setup — every step it offers is one it can finish', () => {
	test.setTimeout(120_000)

	// @e2e openspec/specs/first-time-setup/spec.md#no-step-is-offered-that-the-wizard-cannot-fulfil
	//
	// The scenario's SECOND clause, "it SHALL still report the steps the
	// manifest does declare, `register-check` among them". The test below at
	// "the wizard offers no step the seed action cannot fulfil" proves the
	// other three, so this is the pair splitting one scenario rather than two
	// tests claiming the same thing.
	//
	// ⚠️ IT CREDITS NO NEW SCENARIO, and that is worth saying rather than
	// leaving to be rediscovered. Gate-19 counts distinct scenarios, and this
	// one is already credited by that sibling, so the repair moves the
	// citation from naming nothing to naming its requirement without moving
	// coverage. The reader gains a checkable claim; the number does not move.
	test('the server reports every actionable step, and reports the optional ones as outstanding', async ({
		page,
	}) => {
		// `reported` vs `absent` is the whole distinction: CnAppRoot only
		// prompts for a step the server actually answered for, so a step that
		// merely goes unmentioned can never reach a user.
		await page.goto('/index.php/apps/dossiq')
		const body = await readSetupStatus(page)

		expect(body).not.toBeNull()
		// `register-check` is an admin settings action now, and the dataset
		// cards load themselves (wizard-dataset-card-load).
		expect(body.steps).not.toHaveProperty('register-check')
		expect(body.steps).not.toHaveProperty('load-demo-data')
		expect(body.steps).toHaveProperty('demo-data')
		// first-time-setup "The wizard opens with a welcome, then the example
		// data": the wizard does not ask for the dwangsom callback secret any
		// more (admin settings > Financial integration holds it).
		expect(Object.keys(body.steps).sort()).toEqual([
			'case-types',
			'demo-data',
			'done',
			'house-style',
			'organisation-details',
			'welcome',
		])
		expect(body.steps).not.toHaveProperty('dwangsom-secret')
		for (const id of Object.keys(body.steps)) {
			expect(typeof body.steps[id].done).toBe('boolean')
		}
	})

	// 🔴 LEFT UNCITED 2026-09-12, BECAUSE THE TEST BRANCHES AND BOTH BRANCHES
	// PASS. The body is `if (second.completed === true) { … } else { … }`, and
	// on dossiq's CI instance the register is not provisioned, so the else
	// branch is the only one that ever runs and it asserts
	// `register-check.done === false`. That is the scenario's GIVEN, not a
	// THEN: the claim in this test's own name, that a completed wizard settles
	// the optional secret step, is never exercised where it runs.
	//
	// `#status-drives-gating-and-completion` is the nearest scenario and it
	// asserts neither `completed === false` nor that the wizard gates, so
	// naming it would claim two clauses this body never reaches.
	//
	// WHAT WOULD CLOSE IT: an instance with `register-check` done, which is a
	// fixture question rather than a citation one. Not written here: I have no
	// instance to watch it fail on, and a branch nobody has seen go red is
	// what this programme removes.
	test('a completed wizard keeps no secret step outstanding', async ({ page }) => {
		// The dwangsom callback secret used to be an optional wizard step, and
		// while it reported "not done" for as long as the secret was empty,
		// CnAppRoot reopened the wizard at that step on every fresh browser
		// profile. The step is gone (first-time-setup: the wizard SHALL NOT ask
		// for it), so a completed wizard reports every step it has as done.
		// status() records completion as a side effect of the first read, so
		// the SECOND read is the one that sees a completed wizard.
		await page.goto('/index.php/apps/dossiq')
		const first = await readSetupStatus(page)
		expect(first).not.toBeNull()
		const second = await readSetupStatus(page)
		expect(second).not.toBeNull()

		expect(second.steps).not.toHaveProperty('dwangsom-secret')
		if (second.completed === true) {
			expect(
				second.steps.welcome.done,
				'a completed wizard still reports its welcome as done',
			).toBe(true)
		} else {
			// No wizard step is required any more, so this branch should not
			// run. If it does, the register state is what to read.
			expect(second.registerReady).toBe(false)
		}
	})

	// 🔴 LEFT UNCITED 2026-09-12: IT SKIPS WHERE IT RUNS. The body calls
	// `test.skip(status.completed !== true, …)`, and dossiq's CI instance has
	// no provisioned register, so `completed` is false and this test skips on
	// every run. A skip renders as a pass in every summary that counts
	// failures, so a citation here would have reported the reopen defect as
	// covered by a test that has never executed an assertion in CI.
	//
	// The skip itself is honest and well reasoned: a gating wizard genuinely
	// is not the reopen defect. What is not honest is calling it coverage.
	test('a completed wizard stays closed on a fresh browser profile', async ({
		page,
	}) => {
		// The reopen defect, end to end: the wizard came back at step 5 (the
		// optional dwangsom secret) on every new browser profile, because the
		// server kept reporting that step outstanding and CnAppRoot's
		// dismissal is only a localStorage key. A fresh profile is simulated
		// by clearing that key and reloading, which is what every Playwright
		// context and every new device does for real.
		await page.goto('/index.php/apps/dossiq')
		// status() writes the completion marker on its first read; the second
		// read is the one that answers for a completed wizard.
		await readSetupStatus(page)
		const status = await readSetupStatus(page)
		expect(status).not.toBeNull()
		test.skip(
			status.completed !== true,
			'required steps outstanding on this instance: the wizard gates, which is not the reopen defect',
		)

		await page.evaluate(() => {
			try {
				for (let v = 0; v <= 20; v++) {
					window.localStorage.removeItem(
						`cn-setup-wizard-dismissed:dossiq:${v}`,
					)
				}
			} catch {
				/* blocked storage */
			}
		})
		await page.reload()
		await expect(page.locator('[data-testid="cn-app-root"]')).toBeAttached({
			timeout: 30000,
		})
		await expect(page.locator('main')).toBeAttached()

		// The server side of the fix: there is no secret step left to report.
		expect(
			status.steps,
			'the wizard no longer asks for the dwangsom secret',
		).not.toHaveProperty('dwangsom-secret')

		// The client side: nothing reopens the wizard AT that step. Another
		// optional step (demo data on a bare instance) may legitimately still
		// open it, so the assertion is on the step it shows, not on the
		// dialog alone. `dwangsom-secret` was the only `config-fields` step,
		// so no such panel may come back.
		const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
		const outstanding = Object.entries(status.steps)
			.filter(([, s]) => (s as { done: boolean }).done === false)
			.map(([id]) => id)
		if (outstanding.length === 0) {
			await expect(wizard).toHaveCount(0, { timeout: 10000 })
		} else {
			test.info().annotations.push({
				type: 'optional-steps-outstanding',
				description: outstanding.join(', '),
			})
			await expect(
				wizard.locator('[data-step-type="config-fields"]'),
			).toHaveCount(0, { timeout: 10000 })
		}
	})

	// 🔴 LEFT UNCITED 2026-09-12: THE ONLY SCENARIO THIS MATCHES IS EXCLUDED.
	// What it proves is that an optional step does not gate, the shell stays
	// reachable, and the wizard is on screen exactly when the server reports
	// optional work outstanding. That is `#optional-seed-does-not-gate`, and
	// that scenario carries a reason-bearing `@e2e exclude`: its second clause
	// is about an offered `seed` step, which was retired, and the exclusion
	// says plainly that rewording it to mean some other optional step would
	// quietly change what it requires.
	//
	// An excluded scenario needs no citation and gets no credit, so naming it
	// would add nothing and naming a different one would claim clauses this
	// body does not reach. The honest state is uncited until a scenario
	// describes the wizard that ships.
	test('the wizard opens exactly when an optional step is outstanding', async ({
		page,
	}) => {
		// Asserted against the SERVER's own answer rather than against a fixed
		// expectation, so the test describes the rule instead of describing
		// this instance: outstanding optional work => the wizard offering it is
		// on screen; none => it is not. Either way the shell stays reachable —
		// this wizard does not gate.
		await page.goto('/index.php/apps/dossiq')
		// global-setup seeds the wizard's dismissal marker so its modal-mask
		// cannot swallow clicks across the rest of the suite. This spec is the
		// one place that needs it armed, so clear it here — otherwise the
		// assertion below could only ever observe a wizard that was suppressed
		// before it had a chance to open.
		await page.evaluate(() => {
			try {
				for (let v = 0; v <= 20; v++) {
					window.localStorage.removeItem(
						`cn-setup-wizard-dismissed:dossiq:${v}`,
					)
				}
			} catch {
				/* blocked storage */
			}
		})
		await page.reload()

		const body = await readSetupStatus(page)
		expect(body).not.toBeNull()

		const outstanding = Object.entries(body.steps)
			.filter(
				([id, s]) =>
					id !== 'register-check'
					&& (s as { done: boolean }).done === false,
			)
			.map(([id]) => id)

		// The DIALOG, not `.cn-app-root__setup-optional`: CnSetupWizard teleports
		// its NcDialog to <body>, so that wrapper is left empty and zero-height
		// — permanently "hidden" to Playwright whether the wizard is open or
		// not, which makes it a locator that can only ever fail.
		const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
		if (outstanding.length > 0) {
			await expect(
				wizard,
				`outstanding optional steps: ${outstanding.join(', ')}`,
			).toBeVisible({ timeout: 30000 })
		} else {
			await expect(wizard).toHaveCount(0, { timeout: 10000 })
		}
		// The shell stays reachable behind it — this wizard does not gate.
		await expect(page.locator('main')).toBeAttached()
	})

	// THE ONE ANTI-COVERAGE IN THE AUDIT, SETTLED. This test asserts the
	// wizard's step list does NOT contain `seed`, while REQ-SETUP-PRO-001 used
	// to mandate a `seed` step and REQ-SETUP-PRO-003 a `seed.done` key:
	// implementing the cited requirement would have turned this test red, and
	// the anchorless citation made the contradiction invisible.
	//
	// The product is the current half. `SetupController::status()` carries the
	// reasoning and `testEveryActionableManifestStepIsReported` compares the
	// declared and reported step sets in both directions. So the spec moved:
	// the step list it mandates is now the one the manifest ships, and the
	// retirement of `seed` is stated rather than contradicted.
	//
	// MUTATION CHECKED 2026-09-11 against a live instance. `status()` was made
	// to report `'seed' => ['done' => true]` again. Settled rather than
	// outstanding on purpose, so the wizard never opened over anyone else's
	// page loads while the mutation was live. This test reddened on its first
	// assertion:
	//
	//   Error: a step the wizard cannot render is one it can never prompt for
	//   Expected value: not "seed"
	//   Received array: ["demo-data", "load-demo-data", "register-check",
	//                    "seed", "dwangsom-secret"]
	//
	// 🔴 OPCACHE. The instance serves PHP with `opcache.revalidate_freq=60`, so
	// an edit is on disk for up to a minute before it is served. The mutation
	// was only run once the LIVE payload reported `seed`, and the restore was
	// only trusted once the live payload stopped reporting it (24 seconds after
	// the file was clean). A mutation check that trusts the file instead can
	// run against the unmutated code and report a guard as unable to fail.
	//
	// 🔑 #2543 SETTLED THIS THE OTHER WAY AND THE MERGE KEPT BOTH HALVES. It
	// took the citation DOWN and put a reason-bearing `@e2e exclude` on the two
	// scenarios instead, on the grounds that the spec was the stale half and
	// the test should stay uncited "until this requirement and REQ-SETUP-PRO-002
	// are rewritten to describe the wizard that ships". That rewrite is what
	// this branch does, so its own precondition is met: the anchor below now
	// exists and says what the product does. #2543's exclusion survives on
	// "Optional seed does not gate", which is a different scenario and is still
	// about an offered `seed` step that no longer exists.
	//
	// It still proves a declared step (`demo-data`) is reported. `register-check`
	// left the wizard for the admin settings page (wizard-dataset-card-load).
	// @e2e openspec/specs/first-time-setup/spec.md#no-step-is-offered-that-the-wizard-cannot-fulfil
	test('the wizard offers no step the seed action cannot fulfil', async ({
		page,
	}) => {
		// The step went when the seed data was parked and every click was a
		// 422. The action stays and now installs the on-request bezwaar-beroep
		// package; offering it in the wizard again has not been decided.
		await page.goto('/index.php/apps/dossiq')
		const before = await readSetupStatus(page)
		expect(
			Object.keys(before?.steps ?? {}),
			'a step the wizard cannot render is one it can never prompt for',
		).not.toContain('seed')
		expect(
			Object.keys(before?.steps ?? {}),
			'the payload must still carry the steps the wizard does declare',
		).toContain('demo-data')

		const token = await requestToken(page)
		// `/api/setup/action/{id}` — NOT `/run/{id}`, which answers 405 and whose
		// empty body then reads as "the seeder returned nothing".
		const run = await page.evaluate(async (tok) => {
			const res = await fetch('/index.php/apps/dossiq/api/setup/action/seed', {
				method: 'POST',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					requesttoken: tok,
				},
			})
			return { status: res.status, body: await res.json().catch(() => null) }
		}, token)

		// Fail by NAME when the call itself did not land, rather than reading a
		// refusal as a seeder result.
		expect(
			run.body,
			`POST /api/setup/action/seed returned ${run.status} with no JSON body`,
		).not.toBeNull()

		// The action installs the on-request bezwaar-beroep package. Installed
		// or already current is a success; a refusal answers 422 rather than a
		// success-shaped zero.
		if (['installed', 'current'].includes(run.body?.detail?.status)) {
			expect(run.status).toBe(200)
			expect(run.body.success).toBe(true)
		} else {
			expect(run.status).toBe(422)
			expect(run.body.success).toBe(false)
		}

		// Either way the payload must not have grown a step back.
		const after = await readSetupStatus(page)
		expect(Object.keys(after.steps)).not.toContain('seed')
	})
})

// 🔴 FOUR CITATIONS WITHDRAWN 2026-09-12: THE WALKTHROUGH IS NOT THE SETUP
// WIZARD, AND HAS NO CAPABILITY AT ALL. All four tests below cited
// `openspec/specs/first-time-setup/spec.md` with no requirement. That spec
// describes the setup WIZARD: the manifest `setup` block, its six steps,
// `setup_completed_version`, the status endpoint and the seed action. It says
// nothing about the walkthrough tour, which is a different surface with a
// different dismissal key (`cn-walkthrough-seen:dossiq`).
//
// So every assertion here survives any breakage of the manifest setup block,
// the seed action or the status endpoint, and vice versa. Re-anchoring onto
// one of first-time-setup's four live scenarios would attach these to
// requirements they never touch, which reads as coverage and survives review.
//
// Since then the tour has a capability, `getting-started-tour` (dossiq#2591).
// Its "The tour has the six steps of board DqTour" is what the first test
// proves, and it cites it. The other three prove behaviour no scenario states
// (the tour opening for a user who has not seen it, each menu stop anchoring
// to its nav item); they stay uncited on purpose, as regression guards.
//
// ⚠️ AND ONE OF THEM CANNOT FAIL THE WAY IT READS. "the tour opens for a user
// who has not seen it" ends on
// `expect(recorded, …).not.toBe('')`, where `recorded` is the first value of
// the seen-version object. EVERY non-empty string satisfies that, including a
// version from another app, a `"false"` or a stray character, so it proves a
// key exists rather than that a recorded seen-version explains the tour's
// absence. Not tightened here: the stored shape is not established, and a
// pattern guessed rather than observed is the same defect one layer along.
test.describe('Walkthrough — it points at the configuration surfaces', () => {
	test.setTimeout(120_000)

	// @e2e openspec/specs/getting-started-tour/spec.md#requirement-the-tour-has-the-six-steps-of-board-dqtour
	test('the tour a user actually gets has the six stops of board DqTour', async ({
		page,
	}) => {
		// Asserted against the SERVED BUNDLE, not the manifest on disk: the tour
		// a user gets is the one webpack built into `dossiq-main.js`, and a
		// source-level check cannot see a stale bundle. (`/api/manifest` is a
		// delta endpoint and does not carry the walkthrough, so it is no use
		// here.)
		await page.goto('/index.php/apps/dossiq')
		const bundle = await mainBundleSource(page)
		expect(bundle.length, 'could not fetch the app bundle').toBeGreaterThan(1000)

		for (const id of [
			'welcome',
			'go-dashboard',
			'go-cases',
			'go-tasks',
			'see-case-types',
			'done',
		]) {
			expect(
				bundle,
				`walkthrough step "${id}" missing from the built bundle`,
			).toContain(id)
		}
	})

	// Uncited on purpose: see the note above this describe.
	test('the tour opens for a user who has not seen it, and offers all six steps', async ({
		page,
	}) => {
		// The step COUNT is the user-visible consequence of the board's six
		// steps: it cannot read 6 unless the shell composed that tour.
		//
		// NOT `test.skip` on "the tour isn't showing": that reads "this user
		// already finished it" off the tour's ABSENCE, which is the same
		// observation you would get if the tour were broken and never opened
		// at all. The seen-version is readable, so the absence is made to
		// prove its own reason instead.
		//
		// The tour declares `startOn: ["Dashboard"]` (getting-started-tour:
		// MUST start only from the dashboard), and the app root is My work
		// (MyWorkHome, route `/`), so the tour is read on /dashboard.
		await page.goto('/index.php/apps/dossiq/dashboard')
		// "Has not seen it" also means no tour left half-way: a tour closed
		// mid-step is stored as paused progress
		// (`walkthrough_completed_version-progress`, useWalkthrough) and does
		// not auto-open again, so an earlier run on the same instance left
		// this test red on every later run. PUT with an empty value deletes
		// the preference (PreferencesController::setPreference).
		await page.evaluate(async () => {
			try {
				window.localStorage.removeItem('cn-walkthrough-seen:dossiq')
				for (const key of Object.keys(window.localStorage)) {
					if (key.startsWith('cn-walkthrough-progress:')) {
						window.localStorage.removeItem(key)
					}
				}
			} catch {
				/* blocked storage */
			}
			const token =
				document.head?.dataset?.requesttoken
				?? (window as unknown as { OC?: { requestToken?: string } }).OC
					?.requestToken
				?? ''
			await fetch(
				'/index.php/apps/dossiq/api/preferences/walkthrough_completed_version-progress',
				{
					method: 'PUT',
					headers: {
						'Content-Type': 'application/json',
						requesttoken: token,
					},
					body: JSON.stringify({ value: '' }),
				},
			).catch(() => null)
		})
		await page.reload()

		const tour = page
			.getByRole('dialog')
			.filter({ hasText: 'Welcome to Dossiq' })
		// `isVisible` answers at once and ignores its timeout, so right after the
		// reload it raced the tour and read a tour still mounting as absent.
		const opened = await tour
			.first()
			.waitFor({ state: 'visible', timeout: 20_000 })
			.then(() => true)
			.catch(() => false)
		if (opened) {
			// The counter reads "Step 1 of 7": board DqTour's six steps plus the
			// optional Flows stop before the last (getting-started-tour spec).
			await expect(tour).toContainText(/\b(?:of|van) 7\b/)
			return
		}

		// Not showing — then the server preference must say this user has seen
		// a version at least as new as the manifest's. Anything else is the
		// tour failing to open, and must fail the test.
		// `/apps/{appId}/api/preferences/{completionConfigKey}` is the
		// authoritative store (useWalkthrough.js); the manifest declares the key
		// as `walkthrough_completed_version`.
		const seen = await page.evaluate(async () => {
			const res = await fetch(
				'/index.php/apps/dossiq/api/preferences/walkthrough_completed_version',
				{
					// A CSRF-guarded GET answers 412 without the request token, and
					// 412 is not ok, so the fallback would read as "no seen-version".
					headers: {
						Accept: 'application/json',
						requesttoken:
							document.head?.dataset?.requesttoken
							?? (
								window as unknown as {
									OC?: { requestToken?: string }
								}
							).OC?.requestToken
							?? '',
					},
				},
			).catch(() => null)
			if (!res || !res.ok) return null
			const body = await res.json().catch(() => null)
			// An HTML SPA fallback answers 200 too — only a real payload counts.
			return body && typeof body === 'object' && !Array.isArray(body)
				? body
				: null
		})
		const recorded = seen ? String(Object.values(seen)[0] ?? '') : ''
		expect(
			recorded,
			'the walkthrough did not open and no recorded seen-version explains why — that is the tour failing to open, not a user who has already finished it',
		).not.toBe('')
	})

	// Uncited on purpose: see the note above this describe.
	test('every menu stop can actually anchor to its nav item', async ({ page }) => {
		// The tests above prove the steps are DECLARED and reach the built
		// bundle; this one proves each menu stop has the anchor
		// CnWalkthrough.resolveTarget() queries. Case types sits in the
		// SETTINGS section, which CnAppNav only anchors since nextcloud-vue#811.
		await page.goto('/index.php/apps/dossiq')
		await expect(page.locator('.app-navigation, #app-navigation')).toBeVisible({
			timeout: 20000,
		})
		// Case types sits in the settings foldout, whose entries are built the
		// first time it opens; CnWalkthrough opens it the same way
		// (openUnbuiltSettings) before it looks for the anchor.
		await openSettingsFoldout(page)

		// Expected entry per stop: the menu label the tour's task names.
		const stops: Record<string, string> = {
			Dashboard: 'Dashboard',
			Cases: 'All cases',
			Tasks: 'Tasks',
			CaseTypes: 'Case types',
		}
		for (const [route, label] of Object.entries(stops)) {
			// CnWalkthrough.resolveTarget() keys a nav-item on the ROUTE
			// (`data-cn-route` is set from `item.route`). Four entries open
			// `Cases` (Queue, Assigned to me, All cases, Workflow board), so the
			// route alone is not unique: among them the resolver takes the
			// entry whose menu id is the ref (nextcloud-vue#2533), here
			// `cn-nav-entry-Cases`, labelled All cases.
			const routed = page.locator(`[data-cn-route="${route}"]`)
			await expect(
				routed.first(),
				`no [data-cn-route="${route}"] anchor: the "${route}" stop would be `
					+ 'silently skipped for every user. Check that CnAppNav renders '
					+ 'data-cn-route on the SETTINGS menu loop (nextcloud-vue#811) and '
					+ "that this app's package-lock.json pins a library new enough to "
					+ 'contain it.',
			).toBeAttached({ timeout: 10000 })
			const named = page.locator(
				`[data-cn-route="${route}"][data-testid="cn-nav-entry-${route}"]`,
			)
			const anchor = (await routed.count()) > 1 ? named : routed
			await expect(
				anchor,
				`the "${route}" stop cannot tell its entry from the ${await routed.count()} that open the route`,
			).toHaveCount(1)
			await expect(anchor).toContainText(label)
		}
	})
})
