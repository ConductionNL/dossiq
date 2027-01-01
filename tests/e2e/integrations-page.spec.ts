/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Integrations page: every connection Dossiq has to a system outside it,
 * on one page, with a status the app can back.
 *
 * WHERE THE ROWS COME FROM (adopt-connection-registry). The rows are
 * integriq's `app_connection` objects, synced from `lib/Settings/connections.json`,
 * with `app` equal to `dossiq`. Dossiq no longer seeds or writes a row: a probe
 * sends integriq a report and a save asks integriq to resolve again, and
 * integriq decides the status (hydra connection-registry D4). So this spec
 * needs integriq installed and synced, and it reads the rows from
 * `/apps/openregister/api/objects/integriq/app_connection?app=dossiq`.
 *
 * WHAT THIS SPEC IS GUARDING, because none of it fails loudly on its own.
 * The page's whole value is that it does not overstate. A seed row that
 * claimed Configured, a card whose Open settings link points at an anchor no
 * admin section carries, or a probe that ran and wrote nothing all leave the
 * page rendering perfectly while telling the reader something untrue. So the
 * assertions here are about the CONTENT of the claim, not about whether a
 * table drew.
 *
 * Locale: nothing forces the language of the E2E instance, so nothing is
 * asserted on an English label. Status is read back from the saved object over
 * the API, and the page itself is addressed by route, by row identity (the
 * connection's own title, which is declared in connections.json and not
 * translated) and by the href of the settings link.
 *
 * The Required apps section (REQ-ADMIN-021, dossiq#2452) is a footer-slot
 * widget under the connections; its test reads which declared apps are
 * missing from the instance's own enabled-apps list.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { readFileSync } from 'fs'
import { resolve } from 'path'
import {
	captureStorageState,
	STORAGE_STATE,
	storageStatePath,
} from './helpers/auth.ts'
import { getRequestToken } from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

/** The connection keys connections.json declares, in the order row A34 lists them. */
const SEEDED_KEYS = [
	'zgw',
	'stuf',
	'kcc',
	'dmn',
	'mailbox',
	'store',
	'financial',
	'brp',
	'kadaster',
	'kvk',
	'pdok',
	'berichtenbox',
	'templates',
	'smartdocuments',
	'xential',
]

/**
 * The one connection nothing calls.
 *
 * Dossiq ships no KvK client and nothing in dossiq looks a company up
 * (ADR-118): integriq holds the KvK source. So configuring KvK in dossiq
 * changes nothing an admin can see, and that is what Not available means on
 * this row.
 */
const UNAVAILABLE_KEYS = ['kvk']

/**
 * Called, and off until integriq's BRP source allows it.
 *
 * Dossiq ships no BRP client (ADR-118): the conflict-of-interest check reads
 * family relations through integriq's BRP source. connections.json gives the
 * row an `unconfiguredMessage` naming `relationFields`, the setting on that
 * source, which integriq shows while the row is unconfigured (contract D4
 * rule 6), because no admin section in dossiq writes it.
 */
const DORMANT_KEYS = ['brp']

/** Declared without a settings section. */
const UNLINKED_KEYS = [
	'brp',
	'kvk',
	'pdok',
	'berichtenbox',
	'templates',
	'smartdocuments',
	'xential',
]

/** Integriq's objects endpoint for dossiq's connection rows. */
const CONNECTIONS_API =
	'/index.php/apps/openregister/api/objects/integriq/app_connection'

/**
 * The seam that ships a mock adapter by default.
 *
 * Berichtenbox was the second one; since digital post goes through integriq by
 * default (the app says so: "Set berichtenbox_adapter to mock to go back to
 * simulating"), it reads Not configured until a digital-post source is named.
 *
 * These are the rows the page did not have and most needed. The seams WORK:
 * the compose dialog opens, the send succeeds, an id comes back. Neither
 * reaches anything outside this instance. A row that read Configured or Not
 * available would be the same lie the page was built to remove, one layer
 * down, so the invariant asserted below is that they read as neither.
 */
const SIMULATED_KEYS = ['templates']

/** Declared, and switched off in dossiq's settings until an admin turns it on. */
const DISABLED_KEYS = ['kadaster']

/** The ordinary user `ci-seed.sh` creates. */
const PLAIN_USER = process.env.E2E_USER_NAME || 'e2euser'
const PLAIN_PASS = process.env.E2E_USER_PASS || 'e2e-user-pass'

let api: APIRequestContext
let token: string

/**
 * Dossiq's rows in integriq's connection registry.
 *
 * `app` is a BARE filter key: the objects endpoint reads `filter[app]` as a
 * filter on nothing and answers the empty set without an error.
 *
 * @param request The authenticated request context.
 */
async function listConnections(request: APIRequestContext): Promise<any[]> {
	const res = await request.get(`${CONNECTIONS_API}?app=dossiq&_limit=200`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.ok(), `list integriq/app_connection -> ${res.status()}`).toBeTruthy()
	const body = await res.json()
	return body.results ?? []
}

/**
 * Dossiq's connection rows, keyed by connection key.
 *
 * @param request The authenticated request context.
 */
async function integrationsByKey(
	request: APIRequestContext,
): Promise<Record<string, any>> {
	const rows = await listConnections(request)
	const byKey: Record<string, any> = {}
	for (const row of rows) {
		// The preset is the page's; this read makes its own. A row from another
		// app here would mean the filter was dropped, not that dossiq owns it.
		expect(String(row.app), 'a connection row from another app').toBe('dossiq')
		byKey[String(row.key)] = row
	}
	return byKey
}

/**
 * Open the Integrations page and wait for its table.
 *
 * @param page The Playwright page.
 */
/**
 * A row name pattern for a connection's title, its characters taken literally.
 *
 * Titles carry parentheses ("Kadaster (BRK) and WOZ"), which an unescaped
 * pattern reads as a group and then never matches.
 *
 * @param title The connection's title.
 * @return The pattern.
 */
function titlePattern(title: string): RegExp {
	return new RegExp(String(title).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'i')
}

async function openIntegrations(page: any) {
	// The menu entry carries `query: {app: dossiq}`; open the page the way it does.
	await page.goto('/apps/dossiq/settings/integrations?app=dossiq')
	await dismissSupportDialog(page)
	await expect(page.locator('.cn-index-page')).toBeVisible({ timeout: 30_000 })
}

/**
 * The connection titles the page shows, top to bottom.
 *
 * @param page  The Playwright page, on the Integrations page.
 * @param byKey Dossiq's declared rows, keyed by connection key.
 */
async function shownTitles(
	page: any,
	byKey: Record<string, any>,
): Promise<string[]> {
	const texts: string[] = await page.locator('tbody tr').allInnerTexts()
	const titles = Object.values(byKey).map((row: any) => String(row.title))
	return texts.map(
		(text) =>
			titles.find((title) => titlePattern(title).test(text))
			?? `(not dossiq's) ${text.slice(0, 40)}`,
	)
}

/**
 * One connection's row on the page.
 *
 * @param page  The Playwright page, on the Integrations page.
 * @param title The connection's title.
 */
function connectionRow(page: any, title: string) {
	return page.getByRole('row', { name: titlePattern(title) })
}

/**
 * The status labels the page draws, in the two catalogues this app ships.
 *
 * Case-sensitive on purpose: a row's text runs its cells together, and
 * "Configured" with a capital C is not inside "Not configured".
 */
const STATUS_LABEL = {
	configured: /Configured|Ingericht/,
	unconfigured: /Not configured|Niet geconfigureerd/,
	unavailable: /Not available|Niet beschikbaar/,
	simulated: /Simulated|Gesimuleerd/,
}

test.describe('Integrations', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		// 🔴 THE ADMIN SESSION IS NAMED, NOT INHERITED — the same fix
		// `dashboard-tiles.spec.ts` and `vth-inspection-result-authz.spec.ts`
		// needed. This used to build the context from `browser.newContext()`,
		// which merges the project's `use` block and therefore resolves
		// whatever the default storage state happens to be at that moment
		// rather than naming the admin's explicitly. This file provisions no
		// account of its own — `PLAIN_USER` below comes from `ci-seed.sh`, for
		// the password-confirmation reason `provisioningContext` documents —
		// but every test in it saves app settings and posts a probe as this
		// `api`, and an ambiguous session would let those writes silently run
		// as whichever account the config's default happened to be.
		api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		token = await getRequestToken(api)

		const whoami = await api.get('/ocs/v2.php/cloud/user?format=json', {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(whoami.ok(), `whoami -> ${whoami.status()}`).toBeTruthy()
		expect(
			String((await whoami.json())?.ocs?.data?.id ?? ''),
			'the seeding session must be the admin, or the settings writes below '
				+ 'run as whoever the default session resolved to',
		).toBe(process.env.ADMIN_USER ?? 'admin')
	})

	test.afterAll(async () => {
		await api.dispose()
	})

	// @e2e admin-settings::the-page-lists-the-declared-connections
	// @e2e admin-settings::the-menu-opens-the-page-on-dossiqs-own-rows
	test("lists the declared connections in order, and only dossiq's", async ({
		page,
	}) => {
		const byKey = await integrationsByKey(api)
		expect(Object.keys(byKey).sort()).toEqual([...SEEDED_KEYS].sort())

		const ordered = SEEDED_KEYS.map((k) => Number(byKey[k].order))
		expect([...ordered].sort((a, b) => a - b)).toEqual(ordered)

		await openIntegrations(page)
		for (const key of SEEDED_KEYS) {
			await expect(connectionRow(page, byKey[key].title)).toBeVisible({
				timeout: 30_000,
			})
		}
		// The page draws them in the declared order, and nothing else: another
		// app's row (OpenRegister declares its own) would show up here.
		expect(
			await shownTitles(page, byKey),
			"the page lists dossiq's declared connections, in declared order, and no other app's",
		).toEqual(SEEDED_KEYS.map((key) => String(byKey[key].title)))
	})

	// @e2e admin-settings::open-settings-lands-on-the-section
	test('offers a settings link that lands on the section', async ({ page }) => {
		const byKey = await integrationsByKey(api)
		expect(byKey.stuf.settingsUrl).toBe(
			'/settings/admin/dossiq?tab=advanced#section-stuf',
		)

		await openIntegrations(page)
		const link = page.locator(
			'a[href="/settings/admin/dossiq?tab=advanced#section-stuf"]',
		)
		await expect(link).toBeVisible({ timeout: 30_000 })

		// The cell renderer sets `target="_blank"`, so the settings page opens
		// in a NEW TAB and this one never navigates. Asserting on `page` after
		// the click therefore waits out the whole budget while the link works
		// perfectly. Take the popup instead, which is also what the reader
		// gets: the list they were reading stays where it was.
		const [settings] = await Promise.all([
			page.waitForEvent('popup'),
			link.click(),
		])
		await expect(settings).toHaveURL(
			/\/settings\/admin\/dossiq\?tab=advanced#section-stuf$/,
		)
		await expect(settings.locator('#section-stuf')).toBeVisible({
			timeout: 30_000,
		})
		await settings.close()
	})

	// @e2e admin-settings::the-declaration-keeps-the-pages-keys-and-links
	test('keeps the declared links: StUF opens its section, the rest offer none', async ({
		page,
	}) => {
		const byKey = await integrationsByKey(api)
		for (const key of UNLINKED_KEYS) {
			expect(byKey[key].statusMessage || '').not.toMatch(/not built/i)
			// connections.json omits the field, so the row reads back with no
			// such key at all or an empty one. Both say the same thing, and the
			// assertion that matters is the one below: the affordance is absent
			// from the page.
			expect(byKey[key].settingsUrl || '').toBe('')
		}

		await openIntegrations(page)
		for (const key of UNLINKED_KEYS) {
			const row = page.getByRole('row', {
				name: titlePattern(byKey[key].title),
			})
			await expect(row).toBeVisible({ timeout: 30_000 })
			// The whole point: the affordance is ABSENT, not disabled.
			await expect(
				row.locator('a[href^="/settings/admin/dossiq?tab="]'),
			).toHaveCount(0)
		}

		// And the one that has a section keeps its link, on its own row.
		await expect(
			connectionRow(page, byKey.stuf.title).locator(
				'a[href="/settings/admin/dossiq?tab=advanced#section-stuf"]',
			),
		).toBeVisible()
	})

	// @e2e admin-settings::kvk-reads-not-available-and-says-why
	// @e2e admin-settings::kvk-reads-not-available-because-nothing-calls-it
	// @e2e admin-settings::brp-reads-not-configured-and-names-the-key-that-wakes-it
	// @e2e admin-settings::the-declared-brp-row-reads-not-configured-and-names-the-key-that-wakes-it
	test('reads KvK as Not available and BRP as Not configured, each saying why on its row', async ({
		page,
	}) => {
		const byKey = await integrationsByKey(api)
		await openIntegrations(page)

		// The message is cut short in the cell and carried whole in its title.
		const kvk = connectionRow(page, byKey.kvk.title)
		await expect(kvk).toBeVisible({ timeout: 30_000 })
		await expect(kvk, 'KvK reads Not available').toContainText(
			STATUS_LABEL.unavailable,
		)
		const kvkMessage = String(byKey.kvk.statusMessage || '')
		expect(kvkMessage).toMatch(/ships no KvK client/i)
		expect(kvkMessage, 'integriq holds the KvK source').toMatch(
			/Integriq holds the KvK source/i,
		)
		expect(kvkMessage).not.toMatch(/not built/i)
		await expect(
			kvk.locator(`[title="${kvkMessage}"]`),
			'the row carries that message',
		).toHaveCount(1)
		await expect(kvk.getByRole('link')).toHaveCount(0)

		const brp = connectionRow(page, byKey.brp.title)
		await expect(brp, 'BRP reads Not configured').toContainText(
			STATUS_LABEL.unconfigured,
		)
		const brpMessage = String(byKey.brp.statusMessage || '')
		expect(brpMessage, 'it names the setting that wakes it').toMatch(
			/relationFields/,
		)
		expect(
			brpMessage,
			"it reads family relations from integriq's BRP source",
		).toMatch(/family relations/i)
		expect(brpMessage).not.toMatch(/integration\.brp\.mode/)
		expect(brpMessage).not.toMatch(/not built/i)
		await expect(brp.locator(`[title="${brpMessage}"]`)).toHaveCount(1)
		await expect(
			brp.getByRole('link'),
			'no section in dossiq writes that setting',
		).toHaveCount(0)
	})

	test('claims nothing it has not checked', async () => {
		const byKey = await integrationsByKey(api)
		for (const key of SEEDED_KEYS) {
			const row = byKey[key]
			if (row.status === 'configured') {
				// Another spec in the same run may legitimately have saved a
				// section. The invariant that must hold either way is that a
				// Configured row carries the evidence for it.
				expect(String(row.checkedAt || '')).not.toBe('')
				continue
			}
			if (row.status === 'error') {
				// An Error is a check that ran and failed, so it carries the same
				// evidence plus the reason. On an instance with integriq the
				// shipped StUF endpoints (register.d/80-stuf-zkn-outbound.json)
				// read Error: no integriq source on those endpoints yet.
				expect(
					String(row.checkedAt || ''),
					`${key}: an Error says when it was checked`,
				).not.toBe('')
				expect(
					String(row.statusMessage || ''),
					`${key}: an Error says why`,
				).not.toBe('')
				continue
			}
			if (UNAVAILABLE_KEYS.includes(key)) {
				expect(row.status).toBe('unavailable')
				continue
			}
			if (DISABLED_KEYS.includes(key)) {
				expect(row.status).toBe('disabled')
				continue
			}
			if (DORMANT_KEYS.includes(key)) {
				expect(row.status).toBe('unconfigured')
				expect(row.statusMessage).toMatch(/relationFields/)
				continue
			}
			if (SIMULATED_KEYS.includes(key)) {
				expect(row.status).toBe('simulated')
				continue
			}
			expect(row.status).toBe('unconfigured')
		}
	})

	// @e2e admin-settings::the-mailbox-card-reads-what-the-mail-accounts-read-found
	// @e2e admin-settings::the-mail-accounts-read-reaches-the-row
	test("shows what the mailbox section's Mail accounts read found on the mailbox row, with a fresh timestamp", async ({
		page,
	}) => {
		const before = new Date()

		// The IMAP Test connection (test-imap) is gone: it was a port prober.
		// The mailbox section reads the Nextcloud Mail accounts intake can use
		// when it mounts (MailIntakeSettings::accounts), and that read reports
		// the mailbox row. The card sits on the System tab and mounts once it
		// comes near the viewport.
		const accountsRead = page.waitForResponse(
			(response) =>
				response.url().includes('/api/settings/email/mail-accounts')
				&& response.request().method() === 'GET',
			{ timeout: 60_000 },
		)
		await page.goto('/index.php/settings/admin/dossiq#system')
		await dismissSupportDialog(page)
		await page
			.locator('[data-section="section-mailbox"]')
			.scrollIntoViewIfNeeded({ timeout: 30_000 })
		await expect(page.locator('#section-mailbox')).toBeVisible({
			timeout: 30_000,
		})
		const answered = await accountsRead
		expect(answered.ok(), `mail-accounts -> ${answered.status()}`).toBeTruthy()
		const read = await answered.json()
		const holdsAccount =
			read.available === true
			&& Array.isArray(read.accounts)
			&& read.accounts.length > 0

		// The next load of the Integrations page reads what that read found.
		const byKey = await integrationsByKey(api)
		const mailbox = byKey.mailbox
		expect(mailbox.status).toBe(holdsAccount ? 'configured' : 'unconfigured')
		const message = String(mailbox.statusMessage || '')
		expect(message, 'the message says which it found').toMatch(
			holdsAccount
				? /account\(s\) intake can read/
				: /Mail app is not installed|No mail account/,
		)
		expect(
			new Date(mailbox.checkedAt).getTime(),
			'the row was checked by this read, not an older one',
		).toBeGreaterThanOrEqual(before.getTime() - 60_000)

		await openIntegrations(page)
		const row = connectionRow(page, mailbox.title)
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText(
			holdsAccount ? STATUS_LABEL.configured : STATUS_LABEL.unconfigured,
		)
		// A short message is drawn whole; a long one is cut and carried in a title.
		await expect(
			row
				.locator(`[title="${message}"]`)
				.or(row.getByText(message, { exact: true }))
				.first(),
			'the row carries the message',
		).toBeVisible()
	})

	// @e2e admin-settings::saving-the-kcc-section-marks-it-configured
	// @e2e admin-settings::saving-the-kcc-section-asks-for-a-refresh
	test('marks the KCC row configured once its section is saved on the settings page', async ({
		page,
	}) => {
		const settingsApi = '/index.php/apps/dossiq/api/settings'
		const writeHeaders = {
			requesttoken: token,
			'OCS-APIRequest': 'true',
			'Content-Type': 'application/json',
		}

		// Snapshot the one key this test writes. The row is integriq's and
		// follows the saved value, so putting the VALUE back is what leaves the
		// next run a page that claims nothing it has not checked.
		const before = await api.get(settingsApi, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(before.ok(), `settings read -> ${before.status()}`).toBeTruthy()
		const previous = String(
			(await before.json())?.config?.identification_method ?? '',
		)

		try {
			// GIVEN the KCC row reading Not configured.
			const cleared = await api.post(settingsApi, {
				headers: writeHeaders,
				data: { identification_method: '' },
			})
			expect(
				cleared.ok(),
				`settings clear -> ${cleared.status()}`,
			).toBeTruthy()
			const byKey = await integrationsByKey(api)
			await openIntegrations(page)
			await expect(
				connectionRow(page, byKey.kcc.title),
				'the KCC row starts Not configured',
			).toContainText(STATUS_LABEL.unconfigured, { timeout: 30_000 })

			// WHEN the admin fills the section's required field and saves.
			await page.goto(
				'/index.php/settings/admin/dossiq?tab=advanced#section-kcc',
			)
			await dismissSupportDialog(page)
			const section = page.locator('#section-kcc')
			await expect(section).toBeVisible({ timeout: 30_000 })
			await section
				.getByTestId('cn-settings-field-identification_method')
				.locator('input')
				.first()
				.click()
			await page.getByRole('option', { name: /^DigiD$/ }).click()

			const saved = page.waitForResponse(
				(response) =>
					/\/apps\/dossiq\/api\/settings(\?|$)/.test(response.url())
					&& ['POST', 'PUT'].includes(response.request().method()),
			)
			await section.getByTestId('cn-settings-fields-save').click()
			const answer = await saved
			expect(answer.ok(), `the save answered ${answer.status()}`).toBe(true)
			expect(
				JSON.parse(answer.request().postData() || '{}')
					.identification_method,
				'the form sent the chosen method',
			).toBe('digid')

			// THEN the KCC row reads Configured on the next page load.
			await openIntegrations(page)
			await expect(
				connectionRow(page, byKey.kcc.title),
				'the save asked integriq to refresh the row, and it now reads Configured',
			).toContainText(STATUS_LABEL.configured, { timeout: 30_000 })
			const kcc = (await integrationsByKey(api)).kcc
			expect(kcc.status).toBe('configured')
			expect(
				String(kcc.checkedAt || ''),
				'a Configured row says when it was checked',
			).not.toBe('')
		} finally {
			await api.post(settingsApi, {
				headers: writeHeaders,
				data: { identification_method: previous },
			})
		}
	})

	// @e2e admin-settings::add-integration-goes-to-integriq-not-to-a-form
	test('sends Add integration to integriq instead of offering a form', async ({
		page,
	}) => {
		await openIntegrations(page)

		// No generic Add button: a row nothing declared has nothing to check.
		await expect(page.locator('[data-testid="cn-cta-primary"]')).toHaveCount(0)

		// The action lives in the overflow menu. English and Dutch are the two
		// catalogues this app ships, and nothing forces the E2E locale.
		await page.locator('[data-testid="cn-actions"] button').first().click()
		await Promise.all([
			page.waitForURL(/\/apps\/integriq\/connections\?app=dossiq&link=1$/, {
				timeout: 30_000,
			}),
			page
				.getByRole('menuitem', {
					name: /Add integration|Integratie toevoegen/i,
				})
				.click(),
		])
	})

	/**
	 * THE ONE TEST IN THIS FILE THAT IS NOT ABOUT THE PAGE'S CLAIMS.
	 *
	 * It was written with `browser.newContext({ httpCredentials })` and neither
	 * half of that worked, in opposite directions:
	 *
	 *  1. Playwright's `browser` FIXTURE patches `newContext()` to merge the
	 *     project's `use` options, so `use.storageState` — the ADMIN session
	 *     written by global-setup — came along uninvited. The context reported
	 *     `OC.getCurrentUser().uid === 'admin'` and `OC.isUserAdmin() === true`,
	 *     and the failure screenshot said "Avatar of admin" in the header. The
	 *     test asserted an admin cannot see an admin page, so it could only
	 *     ever fail — and it never ran, because this project is skipped whole
	 *     while its dependency is red.
	 *  2. Clearing the storage state does not rescue basic auth: Nextcloud's
	 *     web entry point does not authenticate an `Authorization: Basic`
	 *     header, it redirects to `/login`. A context with credentials and no
	 *     cookie lands on the login page as ANONYMOUS — where the nav has no
	 *     entries and the route has no rows, so both assertions below pass for
	 *     a reason that has nothing to do with permissions.
	 *
	 * #2305 fixed that identity half, and it is what the setup below does:
	 * `captureStorageState` is the sanctioned second session, and the account
	 * comes from `ci-seed.sh` rather than from an API call, because
	 * provisioning one is password-confirmation protected and this spec runs
	 * too late in the project for that window. Given a genuine non-admin, the
	 * link-count
	 * assertion below does catch the leak — measured, not assumed: run against
	 * an unguarded build it reports `Received: 7`.
	 *
	 * The DESTINATION assertion is here for a different reason, and it is not
	 * that the count is too weak today. It is that "no admin-settings links" is
	 * also what a page that never rendered looks like — a bundle that 404s, a
	 * JS error during mount, a route that silently 500s. Any of those would
	 * satisfy the count while telling us nothing about the guard, and this is
	 * the one test in the suite whose whole job is to be believed. Asserting
	 * where the router actually LANDED distinguishes "the guard turned this
	 * account away" from "nothing rendered", which the count cannot.
	 */
	// @e2e admin-settings::a-regular-user-does-not-reach-the-page
	test('is not reachable by a user who is not an admin', async ({
		browser,
		baseURL,
	}) => {
		// LOG IN, do not send credentials. Basic auth does not authenticate
		// Nextcloud's HTML route here: with the admin jar cleared and
		// `httpCredentials` set, the page came back with no session at all
		// (`OC.getCurrentUser` absent). And with the jar NOT cleared it came back
		// as `uid=admin isAdmin=true`, which is how this test spent its life
		// asserting the admin's view under a name promising the opposite.
		//
		// `captureStorageState` is the sanctioned second session, the one
		// `dashboard-tiles.spec.ts` uses for the same reason, and its own
		// docblock carries the warning this test walked into: an OMITTED
		// `storageState` in a spec silently becomes the admin's.
		// NOT `ensureUser`. Provisioning a user is a password-confirmation
		// protected action, and this spec runs late enough in the
		// `chromium-instance-state` project that the admin session is outside the
		// window: it answered `HTTP 403, OCS 403 Password confirmation is
		// required` and failed the test before it reached a single assertion. I
		// added that call as belt-and-braces and it was the only thing that broke.
		//
		// `ci-seed.sh` owns this account and logs `created the non-admin user
		// e2euser`. If it ever stops, the identity assertion below says so by
		// name rather than leaving a login to fail obscurely.
		const plainState = storageStatePath(PLAIN_USER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: PLAIN_USER,
			password: PLAIN_PASS,
			statePath: plainState,
		})

		const context = await browser.newContext({
			baseURL,
			storageState: plainState,
		})
		const page = await context.newPage()

		await page.goto('/apps/dossiq')
		await dismissSupportDialog(page)

		// NAME THE USER IN THE FAILURE. This assertion has failed on
		// `development` while every link in the permission chain reads correct:
		// the menu entry declares `permission: "admin"`, CnAppNav's
		// `visibleItems` applies `passesPermission` before `settingsItems`
		// filters on `section === "settings"`, and `App.vue` answers
		// `['user']` for a non-admin, never `[]`. So either the chain is not
		// what it reads as, or this context is not the user it asks for, and
		// the failure as written cannot tell those apart.
		//
		// `httpCredentials` on a fresh context is an assumption about how
		// Nextcloud authenticates an HTML route, not a measurement. Reading
		// the identity the PAGE settled on turns the next red into an answer.
		const whoami = await page.evaluate(() => ({
			uid:
				(window as any).OC?.getCurrentUser?.()?.uid
				?? '(no OC.getCurrentUser)',
			isAdmin:
				typeof (window as any).OC?.isUserAdmin === 'function'
					? (window as any).OC.isUserAdmin()
					: '(no OC.isUserAdmin)',
		}))

		// ASSERT THE IDENTITY FIRST. Without this the test still passes or
		// fails on whatever user it happens to get, which is exactly how it came
		// to assert the admin's view under a name that promised the opposite.
		expect(
			whoami,
			'this test must act as the non-admin, not as whoever the shared '
				+ 'storage state logged in',
		).toEqual({ uid: PLAIN_USER, isAdmin: false })

		// The gear foldout does not carry the entry.
		await expect(
			page.locator('.app-navigation a[href$="/settings/integrations"]'),
			`the page rendered as uid=${whoami.uid} isAdmin=${whoami.isAdmin}; `
				+ `it should be the non-admin ${PLAIN_USER}`,
		).toHaveCount(0)

		// And the route does not render the page even when typed in directly.
		// This is the half nothing enforced: the manifest declares
		// `permission: "admin"` on the PAGE, `CnAppNav` only ever read the
		// declaration on the MENU entry, and the router built by `main.js`
		// dropped the field — so this route answered an ordinary account with
		// eleven integration rows and seven links into `/settings/admin/dossiq`.
		await page.goto('/apps/dossiq/settings/integrations')
		await dismissSupportDialog(page)
		// The guard redirects to the dashboard. Assert the DESTINATION, not
		// only the absence of a link: a page that never rendered has no links
		// either, so the count alone cannot tell a working guard from a broken
		// bundle. See the docblock.
		await expect(page).not.toHaveURL(/\/settings\/integrations$/)
		await expect(
			page.locator('a[href^="/settings/admin/dossiq?tab="]'),
		).toHaveCount(0)
		await expect(
			page.getByRole('row', { name: /ZGW APIs/i }),
			'no integration row survives the redirect',
		).toHaveCount(0)

		await context.close()
	})

	/**
	 * THE DATA HALF OF THE SAME GUARD, and the reason the test above does not
	 * cover it.
	 *
	 * The test above proves the ROUTER turns an ordinary account away. It
	 * cannot prove anything about the rows, because the rows are not the
	 * page's to withhold: they live in OpenRegister and the page fetches them
	 * over `GET /apps/openregister/api/objects/integriq/app_connection`. Since
	 * adopt-connection-registry the `authorization` block that guards them is
	 * integriq's (connection-registry D3), not dossiq's.
	 * A client-side guard cannot narrow a server-side list, so for as long as
	 * that endpoint answered, "not reachable" was true of the page and false
	 * of the data. Measured before the fix, as an account in no groups at all:
	 * HTTP 200 and TEN rows — every connection this instance has, whether it
	 * is configured, and the admin-settings anchor that configures it.
	 *
	 * WHAT MAKES THIS TEST ABLE TO FAIL, which is the only property that makes
	 * it worth having. "An ordinary account sees no rows" is also what an
	 * anonymous session sees, what an empty register looks like, and what a
	 * broken route returns. All three would satisfy the assertion while
	 * proving nothing about permissions, so all three are excluded here:
	 *
	 *  1. AN EMPTY REGISTER or a broken route is excluded by reading the same
	 *     endpoint as the admin FIRST and requiring rows to come back. If that
	 *     read is empty the test fails on the control, naming the cause,
	 *     rather than passing on the denial.
	 *  2. AN ANONYMOUS SESSION is excluded by asking the request context who
	 *     it is. This is the trap the router-guard test above walked into from
	 *     the other side: clearing the admin jar does not authenticate basic
	 *     auth, it just produces an anonymous context, and an anonymous
	 *     context reads this endpoint as zero rows for reasons that have
	 *     nothing to do with the schema. `/ocs/v2.php/cloud/user` is asked on
	 *     THE CONTEXT THAT MAKES THE READ, not on a browser page that happens
	 *     to share a name with it.
	 *  3. THE ADMIN'S OWN SESSION is excluded by the same question, because an
	 *     omitted `storageState` silently becomes the admin's — `use`
	 *     in playwright.config.ts sets it — and an admin bypasses OpenRegister
	 *     RBAC outright, so the denial would never be exercised.
	 *
	 * The OCS call carries `OCS-APIRequest: true` because without that header
	 * Nextcloud answers 412 and the identity check would fail for a reason
	 * that is not the identity.
	 */
	// @e2e admin-settings::a-regular-user-is-not-answered-the-rows-either
	test('answers an ordinary account no integration rows over the API', async ({
		browser,
		playwright,
		baseURL,
	}) => {
		// CONTROL FIRST. Everything below reads a denial out of an empty list,
		// so the list has to be non-empty for someone before that means
		// anything. `api` is the admin context this file's other tests use.
		const adminRows = await listConnections(api)
		expect(
			adminRows.length,
			'the control failed, not the guard: the admin sees no integration '
				+ 'rows either, so this instance has an empty register or a broken '
				+ 'route and the denial below would prove nothing',
		).toBeGreaterThan(0)

		const plainState = storageStatePath(PLAIN_USER)
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: PLAIN_USER,
			password: PLAIN_PASS,
			statePath: plainState,
		})

		// A REQUEST context, not a page: the read under test is an API call,
		// and a write made in a page is not visible to a read made through a
		// request context. Ask the context that does the work.
		const plainApi = await playwright.request.newContext({
			baseURL,
			storageState: plainState,
		})

		try {
			const whoRes = await plainApi.get('/ocs/v2.php/cloud/user?format=json', {
				headers: { 'OCS-APIRequest': 'true' },
			})
			expect(
				whoRes.status(),
				'the identity probe itself failed; without it a zero-row result '
					+ 'below cannot be told apart from an anonymous session',
			).toBe(200)
			const uid = (await whoRes.json())?.ocs?.data?.id

			// ASSERT THE IDENTITY BEFORE THE PERMISSION. A denial measured on
			// the wrong account is not a measurement.
			expect(
				uid,
				`this read must be made as the ordinary account ${PLAIN_USER}; `
					+ 'anonymous or admin both produce a passing row count for '
					+ 'reasons that have nothing to do with the schema',
			).toBe(PLAIN_USER)

			// THE DENIED CASE. Not `listObjects()` — that helper asserts `ok()`
			// and unwraps, and the shape of the refusal is part of what is
			// being asserted: OpenRegister narrows a list in SQL, so a denial
			// here is HTTP 200 with an empty result set, not a 403.
			const res = await plainApi.get(
				`${CONNECTIONS_API}?app=dossiq&_limit=200`,
			)
			expect(res.status()).toBe(200)
			const body = await res.json()

			expect(
				body.results ?? [],
				`${PLAIN_USER} holds no group and must see no integration rows; `
					+ `the admin sees ${adminRows.length}. Rows here mean the `
					+ "`authorization` block on integriq's app_connection schema is "
					+ 'absent or was not imported — OpenRegister treats an absent '
					+ 'block as open, so this is exactly how it read before the fix',
			).toHaveLength(0)
			expect(
				body.total ?? 0,
				'the row list is empty but the total is not, so the count is '
					+ 'answering from outside the RBAC filter',
			).toBe(0)
		} finally {
			await plainApi.dispose()
		}
	})

	// @e2e admin-settings::a-mock-adapter-reads-simulated-and-says-the-word
	// @e2e admin-settings::a-mock-adapter-still-reads-simulated
	test('says plainly that a mock adapter is running', async ({ page }) => {
		const byKey = await integrationsByKey(api)

		for (const key of SIMULATED_KEYS) {
			const row = byKey[key]
			expect(row, `no declared row for ${key}`).toBeTruthy()
			// The claim, not the rendering. A Simulated row whose message says
			// nothing would render perfectly and tell the reader nothing, which
			// is the failure mode this whole page exists to catch.
			expect(row.status).toBe('simulated')
			expect(String(row.statusMessage || '')).toMatch(/mock/i)
		}

		await openIntegrations(page)
		for (const key of SIMULATED_KEYS) {
			const row = page.getByRole('row', {
				name: titlePattern(byKey[key].title),
			})
			await expect(row).toBeVisible({ timeout: 30_000 })
			await expect(row, `${key} reads Simulated`).toContainText(
				STATUS_LABEL.simulated,
			)
			// The reader must be able to see it WITHOUT opening a settings
			// page: the row itself carries the sentence.
			await expect(row).toContainText(/mock/i)
			await expect(row).not.toContainText(STATUS_LABEL.configured)
		}

		// Berichtenbox has no mock by default any more: integriq sends the
		// letters, and with no source named the row says so instead of
		// simulating a delivery.
		const berichtenbox = connectionRow(page, byKey.berichtenbox.title)
		await expect(berichtenbox).toContainText(STATUS_LABEL.unconfigured)
		await expect(berichtenbox).not.toContainText(STATUS_LABEL.simulated)
	})

	// @e2e admin-settings::a-missing-dependency-is-listed
	test('lists a missing required app', async ({ page }) => {
		// REQ-ADMIN-021 (dossiq#2452): the Required apps section sits in the
		// page's footer slot under the connections, through the registry's
		// RequiredAppsSection over the library's CnLeafDependencySettings. It
		// lists a declared app only when this instance does not have it
		// enabled, so the expectation is read from the instance itself: the
		// enabled apps from the provisioning API, the declared ones from the
		// manifest's widget props. On an instance without integriq (a local
		// rig that skipped it; CI installs it) the page's own gate answers.
		const manifest = JSON.parse(
			readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
		)
		const integrations = manifest.pages.find((p: any) => p.id === 'Integrations')
		const widget = (integrations.widgets || []).find(
			(w: any) => w.widgetKey === 'RequiredAppsSection',
		)
		const declared: string[] = widget.props.dependencies.map((d: any) => d.id)

		const res = await api.get(
			'/ocs/v1.php/cloud/apps?filter=enabled&format=json',
			{
				headers: { 'OCS-APIRequest': 'true' },
			},
		)
		expect(res.ok(), `enabled apps -> ${res.status()}`).toBeTruthy()
		const enabled: string[] = (await res.json()).ocs.data.apps
		const missing = declared.filter((id) => !enabled.includes(id))
		const present = declared.filter((id) => enabled.includes(id))

		if (missing.includes('integriq')) {
			// The page itself requires integriq (`requiresApp`): without it the
			// page renders the missing-dependency screen INSTEAD of its body,
			// footer included, and that screen is what names integriq.
			await page.goto('/apps/dossiq/settings/integrations?app=dossiq')
			await dismissSupportDialog(page)
			const gate = page.getByTestId(/^cn-(page-)?dependency-missing$/)
			await expect(gate).toBeVisible({ timeout: 30_000 })
			await expect(gate).toContainText(/integriq/i)
			await expect(page.getByTestId('required-apps-section')).toHaveCount(0)
			return
		}

		await openIntegrations(page)
		const section = page.getByTestId('required-apps-section')
		await expect(section).toBeVisible({ timeout: 30_000 })
		// Wait for the app checks to settle before counting rows.
		await expect(
			section.locator('.cn-leaf-dependency-settings__loading'),
		).toHaveCount(0, { timeout: 30_000 })

		for (const id of missing) {
			await expect(
				section.getByTestId(`cn-leaf-dependency-${id}`),
			).toBeVisible()
		}
		for (const id of present) {
			await expect(
				section.getByTestId(`cn-leaf-dependency-${id}`),
			).toHaveCount(0)
		}
		if (missing.length === 0) {
			// Nothing missing reads as an explicit all-clear, never as an empty section.
			await expect(
				section.getByTestId('cn-leaf-dependency-settings-resolved'),
			).toBeVisible()
		}
	})
})
