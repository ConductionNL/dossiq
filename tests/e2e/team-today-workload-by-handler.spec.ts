/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The team's workload, "Team today" on the team queue (REQ-DASH-013a): one bar
 * per handler with the number of open cases, the cases nobody holds listed
 * apart as "Unassigned", and a bar that turns red from 90% of the capacity
 * of 12 cases.
 *
 * Two fresh accounts hold only the cases this spec seeds: one with 11 open
 * cases (92% of 12, so red) and one with 5 (42%, plain). Two more cases have
 * no handler. The administrator reads the panel (an administrator in no team
 * sees every handler).
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-013-workload-distribution-v1
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	captureStorageState,
	ensureUser,
	provisioningContext,
	storageStatePath,
} from './helpers/auth.ts'
import {
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const SUFFIX = RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]/g, '')
const BUSY = `e2e-wl-busy-${SUFFIX}`
const CALM = `e2e-wl-calm-${SUFFIX}`
const PASSWORD = 'e2e-Workload-by-handler-2026!'

/** "Team today" bars are measured against this many cases (manifest queue-team-today). */
const CAPACITY = 12
const BUSY_CASES = 11
const CALM_CASES = 5
const UNASSIGNED_CASES = 2

const CALM_STATE = storageStatePath(CALM)

let api: APIRequestContext
let token: string

test.describe('Team today shows the workload per handler', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', BUSY, PASSWORD)
		await ensureUser(provisioning, '', CALM, PASSWORD)
		await provisioning.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Werkvoorraad per behandelaar`,
			identifier: `${RUN_PREFIX.toLowerCase()}-werkvoorraad`,
			description: 'Case type seeded by the Team today workload e2e spec.',
			isDraft: false,
		})
		const caseTypeId = objectId(caseType)
		const status = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Open`,
			caseType: caseTypeId,
			order: 1,
			isFinal: false,
		})
		await updateObject(api, token, 'caseType', caseTypeId, {
			initialStatus: objectId(status),
		})
		const seed = async (
			count: number,
			label: string,
			assignee?: string,
		): Promise<void> => {
			for (let i = 0; i < count; i++) {
				await seedCase(api, token, {
					title: `${RUN_PREFIX} ${label} ${i + 1}`,
					caseType: caseTypeId,
					deadline: '2099-01-01',
					...(assignee === undefined ? {} : { assignee }),
				})
			}
		}
		await seed(BUSY_CASES, 'Drukke voorraad', BUSY)
		await seed(CALM_CASES, 'Rustige voorraad', CALM)
		await seed(UNASSIGNED_CASES, 'Niemands voorraad')
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-013a-workload-by-handler
	test('each handler reads their open cases, the unassigned cases come last, and a bar from 90% of capacity turns red', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 1000 })
		await page.goto(
			`/apps/${REGISTER}/cases?savedView=default:team-queue`,
			PAGE_LOAD,
		)
		await dismissSupportDialog(page)

		const panel = page.getByTestId('cn-team-workload')
		await expect(panel).toBeVisible({ timeout: 60_000 })
		const members = panel.getByTestId('cn-team-workload-member')
		const busy = members.filter({ hasText: BUSY })
		const calm = members.filter({ hasText: CALM })
		await expect(busy).toHaveCount(1, { timeout: 30_000 })
		await expect(calm).toHaveCount(1)

		// A count per handler.
		await expect(busy.getByTestId('cn-team-workload-row')).toContainText(
			`${BUSY_CASES} cases`,
		)
		await expect(calm.getByTestId('cn-team-workload-row')).toContainText(
			`${CALM_CASES} cases`,
		)

		// The cases nobody holds are one more row, named Unassigned, listed last.
		const unassigned = members.last()
		await expect(unassigned.getByTestId('cn-team-workload-row')).toContainText(
			'Unassigned',
		)
		await expect(unassigned.getByTestId('cn-team-workload-row')).toContainText(
			/\d+ cases?/,
		)
		const unassignedCount = Number(
			/(\d+) cases?/.exec(
				await unassigned.getByTestId('cn-team-workload-row').innerText(),
			)?.[1],
		)
		expect(
			unassignedCount,
			'the two cases this spec left without a handler are counted',
		).toBeGreaterThanOrEqual(UNASSIGNED_CASES)
		await expect(
			members.filter({ hasText: 'Unassigned' }),
			'Unassigned is one row, not one per case',
		).toHaveCount(1)

		// The bar: 11 of 12 is 92%, from 90% it is red; 5 of 12 is 42%, plain.
		const busyFill = busy.locator('.cn-team-workload__bar-fill').first()
		const calmFill = calm.locator('.cn-team-workload__bar-fill').first()
		await expect(busyFill).toHaveAttribute(
			'style',
			new RegExp(`width:\\s*${Math.round((BUSY_CASES / CAPACITY) * 100)}%`),
		)
		await expect(calmFill).toHaveAttribute(
			'style',
			new RegExp(`width:\\s*${Math.round((CALM_CASES / CAPACITY) * 100)}%`),
		)
		await expect(busyFill).toHaveClass(/cn-team-workload__bar-fill--hot/)
		await expect(calmFill).not.toHaveClass(/cn-team-workload__bar-fill--hot/)

		// Drawn: the busy bar has another colour than the calm one.
		const colours = await Promise.all(
			[busyFill, calmFill].map((fill) =>
				fill.evaluate((el) => getComputedStyle(el).backgroundColor),
			),
		)
		expect(
			colours[0],
			'a bar from 90% of the capacity is drawn in another colour',
		).not.toBe(colours[1])
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-013c-workload-widget-admin-only
	test("a handler who is not an administrator reads no colleague's workload on Team today", async ({
		browser,
		baseURL,
	}) => {
		await captureStorageState(browser, {
			baseURL: String(baseURL),
			user: CALM,
			password: PASSWORD,
			statePath: CALM_STATE,
		})
		const context = await browser.newContext({
			baseURL: String(baseURL),
			storageState: CALM_STATE,
		})
		try {
			const page = await context.newPage()
			await page.setViewportSize({ width: 1440, height: 1000 })
			await page.goto(
				`/apps/${REGISTER}/cases?savedView=default:team-queue`,
				PAGE_LOAD,
			)
			await dismissSupportDialog(page)

			// The panel is drawn, and the account's own 5 cases show on the page,
			// so the page has loaded for this reader before the absence is read.
			const panel = page.getByTestId('cn-team-workload')
			await expect(panel).toBeVisible({ timeout: 60_000 })
			await expect(
				page
					.getByRole('row')
					.filter({ hasText: /Werkvoorraad per behandelaar/ })
					.first(),
			).toBeVisible({ timeout: 30_000 })
			await expect(panel).toContainText('No one in the team')
			await expect(panel.getByTestId('cn-team-workload-member')).toHaveCount(0)
			await expect(panel).not.toContainText(BUSY)
		} finally {
			await context.close()
		}
	})
})
