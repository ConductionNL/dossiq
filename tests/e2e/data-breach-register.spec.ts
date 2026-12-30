/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The data breach register (admin-privacy-breaches, board DqDataBreaches), as
 * the live pass of 7 Dec 2026 checked it by hand:
 *
 * - a privacy officer (dossiq-privacy only) records a breach and OpenRegister
 *   numbers it DL-<year>-<seq>;
 * - the privacy officer may export the register ('Export for the AP'); before
 *   register.d/92 named the export grant, a repair run left it admin only and
 *   the export answered 403 EXPORT_REFUSED;
 * - a member of staff may report a breach (and read what they reported) but
 *   neither reads another breach nor exports the register;
 * - the page draws the board's header: the title, both buttons and the count
 *   line.
 *
 * Each run makes its own two accounts and deletes the breaches it recorded.
 *
 * @spec openspec/specs/admin-data-access/spec.md#requirement-the-data-breach-register-shows-the-boards-columns-req-dlk-001
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser, login, provisioningContext } from './helpers/auth.ts'
import { unprivilegedRequestOptions } from './helpers/principals.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects/dossiq/avgIncident'
const EXPORT =
	'/index.php/apps/openregister/api/v1/objects/dossiq/avgIncident/export'
const PRIVACY_GROUP = 'dossiq-privacy'
const STAFF_GROUP = 'dossiq-medewerkers'
const PASSWORD = 'Datalek-e2e-2026!'
const RUN = Date.now().toString(36)
const OFFICER = `e2e-privacy-${RUN}`
const STAFF = `e2e-staff-${RUN}`

test.describe.configure({ mode: 'serial' })

test.describe('data breach register', () => {
	let admin: APIRequestContext
	let officer: APIRequestContext
	let staff: APIRequestContext
	const created: string[] = []

	test.beforeAll(async ({ playwright, baseURL }) => {
		admin = await provisioningContext(playwright, baseURL!)
		for (const group of [PRIVACY_GROUP, STAFF_GROUP]) {
			// 102 (already there) is the answer every run after the first gets.
			await admin.post('/ocs/v2.php/cloud/groups?format=json', {
				form: { groupid: group },
			})
		}
		for (const [uid, group] of [
			[OFFICER, PRIVACY_GROUP],
			[STAFF, STAFF_GROUP],
		]) {
			await ensureUser(admin, '', uid, PASSWORD)
			const joined = await admin.post(
				`/ocs/v2.php/cloud/users/${uid}/groups?format=json`,
				{ form: { groupid: group } },
			)
			expect(
				joined.ok(),
				`adding ${uid} to ${group}: ${await joined.text()}`,
			).toBeTruthy()
		}
		officer = await playwright.request.newContext(
			unprivilegedRequestOptions(baseURL!, OFFICER, PASSWORD),
		)
		staff = await playwright.request.newContext(
			unprivilegedRequestOptions(baseURL!, STAFF, PASSWORD),
		)
	})

	test.afterAll(async () => {
		for (const id of created) {
			await admin.delete(`${OBJECTS}/${id}`)
		}
		for (const uid of [OFFICER, STAFF]) {
			await admin.delete(`/ocs/v2.php/cloud/users/${uid}?format=json`)
		}
		await Promise.all(
			[admin, officer, staff].map((context) => context?.dispose()),
		)
	})

	test('a privacy officer records a breach and it gets its DL number', async () => {
		const res = await officer.post(OBJECTS, {
			data: {
				incidentDate: '2026-12-06T10:30:00Z',
				cause: `Mail met bijlage naar verkeerd adres ${RUN}`,
				affectedCount: 1,
			},
		})
		expect(res.ok(), `recording the breach: ${await res.text()}`).toBeTruthy()
		const breach = await res.json()
		created.push(String(breach.id ?? breach['@self']?.id))

		expect(
			breach.identifier,
			'OpenRegister numbers the breach from its own counter',
		).toMatch(/^DL-\d{4}-\d{3}$/)
		expect(breach.status, 'a new breach is being assessed').toBe('assessing')
	})

	test('the privacy officer exports the register; staff are refused', async () => {
		const exported = await officer.get(`${EXPORT}?format=csv`)
		expect(
			exported.status(),
			"Export for the AP is the privacy officer's to take",
		).toBe(200)
		expect(await exported.text()).toContain(`verkeerd adres ${RUN}`)

		const refused = await staff.get(`${EXPORT}?format=csv`)
		expect(
			refused.status(),
			'a member of staff does not take the register off the instance',
		).toBe(403)
	})

	test('a member of staff reports a breach but does not read another one', async () => {
		const reported = await staff.post(OBJECTS, {
			data: {
				incidentDate: '2026-12-06T11:00:00Z',
				cause: `Laptop vermist ${RUN}`,
			},
		})
		expect(
			reported.ok(),
			`any member of staff can report: ${await reported.text()}`,
		).toBeTruthy()
		const breach = await reported.json()
		created.push(String(breach.id ?? breach['@self']?.id))

		const listed = await staff.get(`${OBJECTS}?_limit=50`)
		const rows: Array<Record<string, unknown>> = listed.ok()
			? ((await listed.json()).results ?? [])
			: []
		// The reporter keeps reading what they reported (OpenRegister's owner read); the
		// privacy officer's breach stays out of their sight.
		expect(
			rows.some(
				(row) =>
					String(row.cause ?? '')
					=== `Mail met bijlage naar verkeerd adres ${RUN}`,
			),
			'a breach record names how personal data escaped, so staff do not read another one',
		).toBe(false)
	})

	test("the page draws the board's header", async ({ browser, baseURL }) => {
		const context = await browser.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		await login(page, OFFICER, PASSWORD)
		await page.goto('/index.php/apps/dossiq/settings/avg-incidents')

		await expect(
			page.getByRole('heading', { name: 'Data breach register' }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByRole('button', { name: 'Export for the AP' }),
		).toBeVisible()
		await expect(
			page.getByRole('button', { name: 'Report a data breach' }),
		).toBeVisible()
		await expect(
			page.getByText(
				/in the register · only visible to whoever holds the privacy role permission/,
			),
		).toBeVisible()
		await context.close()
	})
})
