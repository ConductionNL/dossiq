/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A figure a reader may not see never reaches their browser.
 *
 * 🔴 THE ASSERTION IS ON THE PAYLOAD, NOT ON THE PAGE. A tile hidden with a
 * `v-if` passes any test that only looks at the rendered dashboard, and the
 * number is still one network tab away (ADR-004). So the dashboard request is
 * intercepted and the response body is read: the field is absent, not zero,
 * and the tile is absent with it.
 *
 * 🔴 NO PLACEHOLDER. An empty box tells a reader there is a figure they are
 * not allowed to see, which is itself information, and it is the shape a
 * naive fix takes. The rest of the page is asserted intact in the same test,
 * because a page that lost its whole body would also have "no placeholder".
 *
 * 🔴 THE PROBE IS THE LEAST PRIVILEGED PRINCIPAL THAT SHOULD BE REFUSED: an
 * ordinary case handler, signed in, who holds no team lead group. A superuser
 * seeing everything proves almost nothing.
 *
 * Runs against the nightly instance, not in the build loop.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import { expect, test } from '@playwright/test'
import { getRequestToken } from './helpers/addressFixtures.ts'
import {
	captureStorageState,
	ensureUser,
	provisioningContext,
	storageStatePath,
} from './helpers/auth.ts'
import { REGISTER } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

// The app opens on My work; the Dashboard is its own page (nav "Dashboard").
const DASHBOARD_URL = `/apps/${REGISTER}/dashboard`

/**
 * A case handler: signed in, in no dossiq group. The suite's default session
 * is the admin, who is entitled to every tile, so reading the dashboard as
 * the admin proves nothing about a restricted one.
 */
const HANDLER = 'e2e-wrd-handler'
const PASSWORD = 'e2e-Wrd-Handler-2026!'

test.describe('a restricted tile is absent, and so is its figure', () => {
	test.use({ storageState: storageStatePath(HANDLER) })

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const admin = await provisioningContext(playwright, String(baseURL))
		await ensureUser(admin, await getRequestToken(admin), HANDLER, PASSWORD)
		await admin.dispose()
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: HANDLER,
			password: PASSWORD,
			statePath: storageStatePath(HANDLER),
		})
	})

	// @e2e dashboard::a-case-handler-does-not-receive-the-financial-tile
	test('a case handler receives no SLA compliance figure at all', async ({
		page,
	}) => {
		trackDossiqErrors(page)

		const payloads: Array<Record<string, unknown>> = []
		page.on('response', async (response) => {
			if (response.url().includes('/api/dashboard/kpis')) {
				payloads.push(await response.json().catch(() => ({})))
			}
		})

		await page.goto(DASHBOARD_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect
			.poll(() => payloads.length, { timeout: 15_000 })
			.toBeGreaterThan(0)

		// The field is GONE, not zero: a zero is a figure, and a reader shown
		// one has been told something false about the caseload.
		expect(payloads[0]).not.toHaveProperty('slaCompliance')
		await expect(page.getByText(/SLA Compliance/i)).toHaveCount(0)
	})

	// @e2e dashboard::the-rest-of-the-page-still-works
	// @e2e dashboard::no-empty-box
	test('the rest of the dashboard is intact, and nothing stands in the gap', async ({
		page,
	}) => {
		trackDossiqErrors(page)
		await page.goto(DASHBOARD_URL, PAGE_LOAD)
		await dismissSupportDialog(page)

		// The tiles a handler is entitled to are all there.
		await expect(page.getByText(/Open Cases/i).first()).toBeVisible()
		await expect(page.getByText(/Overdue/i).first()).toBeVisible()
		await expect(page.getByText(/My Tasks/i).first()).toBeVisible()
		// And no placeholder where the restricted one was: an empty box says
		// there is a figure you are not allowed to see.
		await expect(
			page.getByText(
				/not available|niet beschikbaar|no permission|geen toegang/i,
			),
		).toHaveCount(0)
	})

	test('the managerial dashboards are not reachable by typing the address', async ({
		page,
	}) => {
		trackDossiqErrors(page)
		// The widgets on these pages all declare the team lead role, so their
		// endpoint answers a handler nothing. The assertion is on the DATA
		// again rather than on the route, because a route guard is not an
		// access check.
		const payloads: Array<Record<string, unknown>> = []
		page.on('response', async (response) => {
			if (response.url().includes('/api/dashboard/kpis')) {
				payloads.push(await response.json().catch(() => ({})))
			}
		})

		await page.goto(`${DASHBOARD_URL}doorlooptijd`, PAGE_LOAD)
		await dismissSupportDialog(page)

		for (const payload of payloads) {
			expect(payload).not.toHaveProperty('slaCompliance')
		}
	})
})

/**
 * A group the SLA Compliance tile declares (`roles` in src/manifest.json). The
 * server resolves a declared role against the groups that exist, so removing
 * this one makes the declaration name a group nobody answers to, which is the
 * state a renamed group leaves behind.
 */
const DECLARED_ROLE = 'beheerders'

test.describe('a role that resolves to nothing hides the widget from everyone', () => {
	// The admin: entitled to the tile through `admin` and `controllers`, so a
	// hidden tile here is the unresolvable role at work, not a missing grant.
	let members: string[] = []
	let existed = false

	test.beforeAll(async ({ playwright, baseURL }) => {
		const admin = await provisioningContext(playwright, String(baseURL))
		const res = await admin.get(
			`/ocs/v2.php/cloud/groups/${DECLARED_ROLE}/users?format=json`,
		)
		existed = res.ok()
		if (existed) {
			members = (await res.json())?.ocs?.data?.users ?? []
			const del = await admin.delete(
				`/ocs/v2.php/cloud/groups/${DECLARED_ROLE}?format=json`,
			)
			expect(
				del.ok(),
				`delete group ${DECLARED_ROLE} -> ${del.status()}`,
			).toBe(true)
		}
		await admin.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		if (!existed) {
			return
		}
		const admin = await provisioningContext(playwright, String(baseURL))
		// Put the group back as it was, so the rest of the suite reads the
		// instance it expects.
		await admin.post('/ocs/v2.php/cloud/groups?format=json', {
			form: { groupid: DECLARED_ROLE },
		})
		for (const uid of members) {
			await admin.post(
				`/ocs/v2.php/cloud/users/${encodeURIComponent(uid)}/groups?format=json`,
				{ form: { groupid: DECLARED_ROLE } },
			)
		}
		await admin.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#requirement-a-role-that-resolves-to-nothing-hides-the-widget-req-wrd-03
	// @e2e dashboard::a-renamed-role-does-not-open-a-figure-to-everyone
	test('a renamed role hides the widget from everyone rather than showing it to everyone', async ({
		page,
	}) => {
		trackDossiqErrors(page)
		// The failure this closes is a configuration mistake becoming a
		// disclosure: a declaration that names a group which no longer exists
		// must NOT fall open. Driven on the server, by removing the group, so
		// the payload is what is asserted and not a page fed a doctored manifest.
		const payloads: Array<Record<string, unknown>> = []
		page.on('response', async (response) => {
			if (response.url().includes('/api/dashboard/kpis')) {
				payloads.push(await response.json().catch(() => ({})))
			}
		})

		await page.goto(DASHBOARD_URL, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect
			.poll(() => payloads.length, { timeout: 15_000 })
			.toBeGreaterThan(0)

		expect(payloads[0]).not.toHaveProperty('slaCompliance')
		// The tile, in either menu profile: a grid item in the full one, a card
		// of the KPI row in the simple one. (The simple page's info line names
		// "Within deadline" in prose, so the text alone is not the tile.)
		await expect(
			page.locator(
				'.grid-stack-item[aria-label="kpi-sla-compliance"], [widgetid="kpi-sla-compliance"]',
			),
		).toHaveCount(0)
		// The rest of the KPI row stays.
		await expect(page.getByText(/Open Cases/i).first()).toBeVisible()
	})
})
