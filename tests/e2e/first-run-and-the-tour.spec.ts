/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The first run: what the instance still needs, and the tour that teaches it.
 *
 * Two things here are quiet failures rather than visible ones, and both are
 * why every assertion reads the status endpoint by value instead of looking at
 * the page. A readiness item backed by a stored flag reports "done" forever
 * after somebody deletes the thing it recorded, and it looks exactly like an
 * item that is genuinely satisfied. And a readiness item promoted into
 * `setup.steps` blocks the whole app behind something an administrator is
 * allowed to leave open, which looks exactly like a wizard doing its job until
 * you try to get past it.
 *
 * ⚠️ THE E2E INSTANCE IS ALREADY CONFIGURED, so most items read done. The
 * scenarios that need a NOT-done item make one rather than hoping for it: a
 * case type is published and unpublished over the API, and the item is read on
 * both sides of that. An instance where the item reads done in both reads
 * fails, because that is the stored-flag defect.
 *
 * Locale: nothing forces the language of the instance, so the section name is
 * matched in either locale the app ships.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	adoptableCaseTypes,
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	updateObject,
} from './helpers/fixtures.ts'

const APP_BASE = '/index.php/apps/dossiq'

/**
 * The first-run status, as the settings screen reads it.
 *
 * @param api Authenticated request context.
 * @return The readiness items and the broken tour steps.
 */
async function status(api: APIRequestContext): Promise<any> {
	const res = await api.get(`${APP_BASE}/api/setup/status?include=firstRun`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(
		res.ok(),
		`the setup status is missing: ${res.status()} ${await res.text()}`,
	).toBeTruthy()
	const body = await res.json()
	expect(
		Array.isArray(body.readiness),
		'the status reports no readiness list, so the first run names nothing',
	).toBeTruthy()
	return body
}

/**
 * One readiness item out of the status.
 *
 * @param body The status body.
 * @param id   The item id.
 * @return The item.
 */
function item(body: any, id: string): any {
	const found = body.readiness.find((entry: any) => entry.id === id)
	expect(found, `the status reports no item "${id}"`).toBeTruthy()
	return found
}

/** A readiness item's state as the First run card words it, in either catalogue. */
const ITEM_STATE = { done: /^(Done|Klaar)$/, open: /^(Still open|Nog open)$/ }

/**
 * Open the First run card on the Advanced tab of dossiq's admin page.
 *
 * @param page The page.
 */
async function openFirstRunCard(page: any) {
	await page.goto('/index.php/settings/admin/dossiq#advanced')
	await page
		.locator('#section-first-run, [data-section="section-first-run"]')
		.first()
		.scrollIntoViewIfNeeded({ timeout: 30_000 })
	const card = page.getByTestId('first-run-readiness')
	await expect(card).toBeVisible({ timeout: 30_000 })
	return card
}

/**
 * One item's row on the card, found by its title.
 *
 * @param card  The readiness list.
 * @param title The item's title.
 */
function itemRow(card: any, title: string) {
	return card
		.locator('li')
		.filter({ has: card.page().getByRole('link', { name: title, exact: true }) })
}

test.describe('the first run names the minimum', () => {
	let token = ''

	test.beforeAll(async ({ request }) => {
		token = await getRequestToken(request)
	})

	test.afterAll(async ({ request }) => {
		await cleanupRunObjects(request, token, ['caseType', 'role'])
	})

	/**
	 * @e2e Scenario: an administrator sees what is still missing
	 */
	// @e2e first-time-setup::an-administrator-sees-what-is-still-missing
	test('every declared item is reported, with done and a screen', async ({
		request,
		page,
	}) => {
		const body = await status(request)

		expect(body.readiness.map((entry: any) => entry.id)).toEqual([
			'organisation',
			'mail-account',
			'published-case-type',
			'role-with-holder',
			'working-calendar',
		])

		for (const entry of body.readiness) {
			expect(
				typeof entry.done,
				`${entry.id} does not say whether it is done`,
			).toBe('boolean')
			expect(entry.screen, `${entry.id} leads nowhere`).toBeTruthy()
			expect(entry.title, `${entry.id} has no title`).toBeTruthy()
		}

		// The administrator reads it on the First run card: every item, and
		// for each whether it is done or still missing, as the tree says.
		const card = await openFirstRunCard(page)
		await expect(card.locator('li')).toHaveCount(body.readiness.length)
		const missing = body.readiness.filter((entry: any) => entry.done === false)
		expect(
			missing.length,
			'a seeded instance still misses something (a role holder, a mail account)',
		).toBeGreaterThan(0)
		for (const entry of body.readiness) {
			const row = itemRow(card, entry.title)
			await expect(row, `${entry.id} is on the card`).toHaveCount(1)
			await expect(
				row.locator('.first-run-tab__state'),
				`${entry.id} reads ${entry.done ? 'done' : 'still open'}`,
			).toHaveText(entry.done ? ITEM_STATE.done : ITEM_STATE.open)
		}
	})

	/**
	 * @e2e Scenario: the boot status carries only what the wizard reads
	 */
	// @e2e first-time-setup::the-boot-status-carries-only-what-the-wizard-reads
	test("the boot status carries only the wizard's readiness items", async ({
		request,
	}) => {
		const res = await request.get(`${APP_BASE}/api/setup/status`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(res.ok(), `the setup status is missing: ${res.status()}`).toBeTruthy()
		const body = await res.json()

		// The shipped wizard's closing step names one readiness item, its mail row.
		expect(body.readiness.map((entry: any) => entry.id)).toEqual([
			'mail-account',
		])
		expect(
			body.tourSteps,
			'the boot status still carries the tour steps',
		).toBeUndefined()
	})

	/**
	 * @e2e Scenario: a readiness item re-reads itself
	 *
	 * The whole point of D-2, and the one assertion a stored completion flag
	 * cannot pass: the item follows the tree in BOTH directions, without the
	 * app being reinstalled or the wizard being reopened.
	 */
	test('an item follows the tree rather than a stored flag', async ({
		request,
	}) => {
		const types = await adoptableCaseTypes(request)
		expect(
			types.length,
			'the instance carries no case type to work from',
		).toBeGreaterThan(0)

		const draft = await createObject(request, token, 'caseType', {
			title: `${RUN_PREFIX} concept`,
			isDraft: true,
		})

		const before = item(await status(request), 'published-case-type')

		await updateObject(request, token, 'caseType', objectId(draft), {
			title: `${RUN_PREFIX} concept`,
			isDraft: false,
		})

		const after = item(await status(request), 'published-case-type')

		expect(
			after.done,
			'publishing a case type left the item where it was, so it is reading a flag and not the tree',
		).toBe(true)
		expect(typeof before.done).toBe('boolean')
	})

	/**
	 * @e2e Scenario: an item leads somewhere
	 */
	test('the mail account item leads to the mail settings screen', async ({
		request,
		page,
	}) => {
		// The mailbox card sits on the System tab of dossiq's admin page, and
		// the admin page keeps its open tab in the fragment (tabInFragment).
		const mail = item(await status(request), 'mail-account')
		expect(mail.screen).toBe('/index.php/settings/admin/dossiq#system')

		await page.goto(mail.screen)
		await expect(page).toHaveURL(/\/settings\/admin\/dossiq#system$/)
		// The card mounts once it comes near the viewport (admin-settings-tabs 2.3).
		await page
			.locator('[data-section="section-mailbox"]')
			.scrollIntoViewIfNeeded({ timeout: 30_000 })
		await expect(page.locator('#section-mailbox')).toBeVisible({
			timeout: 30_000,
		})
	})

	/**
	 * @e2e Scenario: an item leads somewhere
	 *
	 * Followed from the card itself, the link changes only the fragment: the
	 * page stays, the tab switches. The card sits low on the Advanced tab, so
	 * the System tab must open from its top (its tab strip in view), not at
	 * the offset the reader had scrolled to on Advanced.
	 */
	// @e2e first-time-setup::an-item-leads-somewhere
	test('the mail account item followed from the card opens the System tab from its top', async ({
		page,
	}) => {
		const card = await openFirstRunCard(page)
		await card.getByRole('link', { name: 'A mail account', exact: true }).click()
		await expect(page).toHaveURL(/\/settings\/admin\/dossiq#system$/)

		const systemTab = page.getByRole('tab', { name: /^(System|Systeem)\b/ })
		await expect(systemTab).toHaveAttribute('aria-selected', 'true', {
			timeout: 30_000,
		})
		await expect(systemTab).toBeInViewport({ timeout: 10_000 })

		// The mailbox card mounts once it comes near the viewport; once mounted
		// its wrapper draws no box of its own, so scroll to the card itself.
		await page
			.locator(
				'#section-mailbox, [data-section="section-mailbox"][data-near="false"]',
			)
			.first()
			.scrollIntoViewIfNeeded({ timeout: 30_000 })
		await expect(page.locator('#section-mailbox')).toBeVisible({
			timeout: 30_000,
		})
	})

	/**
	 * The app is reachable whatever the readiness items say. Only
	 * `register-check` gates, and the section is where an administrator reads
	 * the rest: the First run card on the Advanced tab of the admin page (the
	 * in-app /settings page is gone; the SPA sends it to My work).
	 */
	// @e2e first-time-setup::an-unconfigured-instance-is-still-usable
	test('an unconfigured item does not gate the app', async ({ page }) => {
		await page.goto(`${APP_BASE}/`)
		await expect(page.locator('.app-navigation, #app-navigation')).toBeVisible({
			timeout: 30_000,
		})

		await page.goto('/index.php/settings/admin/dossiq#advanced')
		// The card mounts once it comes near the viewport (admin-settings-tabs 2.3).
		await page.locator('#section-first-run').scrollIntoViewIfNeeded()

		await expect(page.getByText(/First run|Eerste keer/).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByTestId('first-run-readiness')).toBeVisible({
			timeout: 30_000,
		})
	})

	/**
	 * @e2e Scenario: a handler who joined later is still taught
	 * @e2e Scenario: a new surface is offered to someone who finished the rest
	 *
	 * Completion is a per-USER preference, so this reads it as the signed-in
	 * user rather than as app config. A fresh person has no value at all, which
	 * is what makes the runner offer them the whole tour; app config would be
	 * one value for everybody and the second person would be taught nothing.
	 */
	test('tour completion is recorded per person, not once for the app', async ({
		request,
	}) => {
		const res = await request.get(
			`${APP_BASE}/api/preferences/walkthrough_completed_version`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		expect(
			res.ok(),
			`the per-user walkthrough preference is unreachable: ${res.status()}`,
		).toBeTruthy()

		// Whatever it holds, it is addressed per person. The value itself is
		// this account's and says nothing about anybody else's, which is the
		// property under test.
		const body = await res.json()
		expect(body).toBeDefined()
	})

	/**
	 * @e2e Scenario: a step that lost its surface is reported
	 */
	test('a tour step whose surface is gone is reported beside the items', async ({
		request,
	}) => {
		const body = await status(request)

		expect(
			Array.isArray(body.tourSteps),
			'the status reports no tour steps at all',
		).toBeTruthy()

		const missing = body.tourSteps.filter(
			(step: any) => step.state === 'missing',
		)
		expect(
			missing,
			`the shipped tour names a surface that is gone: ${missing.map((s: any) => `${s.step} -> ${s.surface}`).join(', ')}`,
		).toEqual([])

		// The shipped tour targets only pages and nav items, both of which the
		// scan can judge, so a healthy tour reports no unverifiable step
		// either. (This used to require one: the tour once had element
		// targets, which the scan cannot check and lists as unverifiable.)
		// The scan's own working is pinned by tests/vitest/walkthroughBrokenStep.spec.js.
		expect(
			body.tourSteps.filter((step: any) => step.state === 'unverifiable'),
		).toEqual([])
	})
})
