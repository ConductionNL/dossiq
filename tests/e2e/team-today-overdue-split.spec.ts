/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The team's workload, "Team today" on the team queue (REQ-DASH-013, relocated
 * from the Dashboard): a handler with eight open cases, three of them past
 * their deadline, reads "8 cases · 3 overdue", and the bar draws the overdue
 * part as its own stretch in another colour beside the rest: 3 of the
 * capacity of 12 overdue, 5 of 12 not.
 *
 * The handler is a fresh account that holds only the cases this spec seeds,
 * so their row counts exactly those whatever else the instance holds. The
 * administrator reads the panel (an administrator in no team sees every
 * handler).
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-013-workload-distribution-v1
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser, provisioningContext } from './helpers/auth.ts'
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

const HANDLER = `e2e-workload-jan-${RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]/g, '')}`
const PASSWORD = 'e2e-Workload-jan-2026!'

/** "Team today" bars are measured against this many cases (manifest queue-team-today). */
const CAPACITY = 12
const OPEN = 8
const OVERDUE = 3

let api: APIRequestContext
let token: string

/**
 * A day `offset` days from today, in UTC.
 *
 * @param offset Whole days from today; negative is past.
 * @return The date as YYYY-MM-DD.
 */
function day(offset: number): string {
	const date = new Date()
	date.setUTCDate(date.getUTCDate() + offset)
	return date.toISOString().slice(0, 10)
}

test.describe("Team today splits a handler's bar into overdue and the rest", () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(180_000)
		const provisioning = await provisioningContext(playwright, String(baseURL))
		await ensureUser(provisioning, '', HANDLER, PASSWORD)
		await provisioning.dispose()

		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Werkverdeling`,
			identifier: `${RUN_PREFIX.toLowerCase()}-werkverdeling`,
			description:
				'Case type seeded by the Team today overdue split e2e spec.',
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
		for (let i = 0; i < OPEN; i++) {
			// The first three are late, the rest are due in a month.
			const late = i < OVERDUE
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Werkvoorraad ${i + 1}`,
				caseType: caseTypeId,
				deadline: day(late ? -(i + 2) : 30),
				assignee: HANDLER,
			})
		}
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-013b-workload-with-overdue-breakdown
	test('a handler with 8 open cases, 3 late, reads "8 cases · 3 overdue" and a bar of 5 plain and 3 overdue', async ({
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
		const member = panel
			.getByTestId('cn-team-workload-member')
			.filter({ hasText: HANDLER })
		await expect(member).toHaveCount(1, { timeout: 30_000 })

		await expect(member.getByTestId('cn-team-workload-row')).toContainText(
			`${OPEN} cases`,
		)
		await expect(member.getByTestId('cn-team-workload-overdue')).toHaveText(
			`· ${OVERDUE} overdue`,
		)

		// The bar: the overdue stretch and the rest, each its share of the capacity.
		const overdue = member.getByTestId('cn-team-workload-bar-overdue')
		const plain = member.locator(
			'.cn-team-workload__bar-fill:not(.cn-team-workload__bar-fill--overdue)',
		)
		await expect(overdue).toBeVisible()
		await expect(plain).toBeVisible()
		const whole = Math.round((OPEN / CAPACITY) * 100)
		const late = Math.round((OVERDUE / CAPACITY) * 100)
		await expect(overdue).toHaveAttribute(
			'style',
			new RegExp(`width:\\s*${late}%`),
		)
		await expect(plain).toHaveAttribute(
			'style',
			new RegExp(`width:\\s*${whole - late}%`),
		)

		// Drawn: the two stretches are side by side, in two colours.
		const [overdueBox, plainBox] = [
			await overdue.boundingBox(),
			await plain.boundingBox(),
		]
		expect(overdueBox && plainBox, 'both stretches are drawn').toBeTruthy()
		expect(
			Math.round((overdueBox!.width / plainBox!.width) * 100) / 100,
		).toBeCloseTo(late / (whole - late), 1)
		const colours = await Promise.all(
			[overdue, plain].map((fill) =>
				fill.evaluate((el) => getComputedStyle(el).backgroundColor),
			),
		)
		expect(colours[0], 'the overdue stretch has its own colour').not.toBe(
			colours[1],
		)
	})
})
