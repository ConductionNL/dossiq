/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard's header (REQ-DASH-007, board DqDashboard): New case is its
 * primary action, the Actions menu offers Refresh and Refresh reads every
 * section again, and nothing on the Dashboard creates a task, because a task is
 * created on its case.
 *
 * The page needs no seeded data: the header and its menu are the same on an
 * empty instance, and Refresh is judged by the requests it sends, not by
 * figures that may not change.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-007-quick-actions-mvp
 */

import type { Page, Request } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { REGISTER } from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const DASHBOARD_URL = `/apps/${REGISTER}/dashboard`

/**
 * Reads the app shell makes once per page load, not a Dashboard section: the
 * manifest, the app settings, the setup status and which widgets the reader may
 * see. Refresh reads the sections again, not the shell.
 */
const SHELL_READS = [
	/\/apps\/dossiq\/api\/manifest$/,
	/\/apps\/dossiq\/api\/settings$/,
	/\/apps\/dossiq\/api\/setup\//,
	/\/apps\/dossiq\/api\/dashboard\/widget-visibility$/,
]

/** A data read one of the Dashboard's sections makes. */
function isSectionRead(req: Request): boolean {
	const path = new URL(req.url()).pathname
	return (
		req.method() === 'GET'
		&& /\/apps\/(dossiq|openregister)\/api\//.test(path)
		&& SHELL_READS.every((shell) => !shell.test(path))
	)
}

/**
 * Open the Dashboard and wait until its sections have read their data.
 *
 * @param page The page.
 * @return The paths the first load read, without their query.
 */
async function openDashboard(page: Page): Promise<Set<string>> {
	const reads = new Set<string>()
	const listener = (req: Request) => {
		if (isSectionRead(req)) {
			reads.add(new URL(req.url()).pathname)
		}
	}
	page.on('request', listener)
	await page.goto(DASHBOARD_URL, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(
		page
			.getByRole('heading', { name: 'Dashboard', level: 2 })
			.or(page.getByRole('heading', { name: 'Dashboard' }))
			.first(),
	).toBeVisible({ timeout: 30_000 })
	await page.waitForLoadState('networkidle')
	page.off('request', listener)

	return reads
}

test.describe('the Dashboard header', () => {
	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-007b-no-task-button-on-the-dashboard
	test('offers no way to create a task: not in the header, not in its Actions menu', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await openDashboard(page)
		const header = page
			.getByRole('button', { name: /^(New case|Nieuwe zaak)$/i })
			.first()
		await expect(header, 'the header is drawn').toBeVisible()

		await expect(
			page.getByRole('button', { name: /(New|Nieuwe) (task|taak)/i }),
		).toHaveCount(0)
		await expect(
			page.getByRole('link', { name: /(New|Nieuwe) (task|taak)/i }),
		).toHaveCount(0)

		await page.getByRole('button', { name: 'Actions' }).first().click()
		const items = page.getByRole('menuitem')
		await expect(items.first()).toBeVisible()
		const labels = (await items.allInnerTexts()).map((label) => label.trim())
		expect(
			labels.some((label) => /task|taak/i.test(label)),
			`the page menu reads ${JSON.stringify(labels)}`,
		).toBe(false)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-007c-quick-action-visibility
	test('New case is the primary action, and Refresh in Actions reads every section again', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const first = await openDashboard(page)
		expect(
			first.size,
			'the sections read their data on the first load',
		).toBeGreaterThan(1)

		// New case: the one primary button, in the header beside Actions.
		const newCase = page.getByRole('button', {
			name: /^(New case|Nieuwe zaak)$/i,
		})
		await expect(newCase).toHaveCount(1)
		await expect(newCase).toBeVisible()
		await expect(newCase).toHaveClass(/button-vue--primary/)
		const actions = page.getByRole('button', { name: 'Actions' }).first()
		const [newBox, actionsBox] = [
			await newCase.boundingBox(),
			await actions.boundingBox(),
		]
		expect(
			newBox && actionsBox,
			'both header controls are on screen',
		).toBeTruthy()
		expect(
			Math.abs(newBox!.y - actionsBox!.y),
			'New case sits in the header row beside Actions',
		).toBeLessThan(10)

		// Refresh: every path the first load read is read again, without a reload.
		await page.evaluate(() => {
			;(window as any).__dashboardNotReloaded = true
		})
		const again = new Set<string>()
		page.on('request', (req) => {
			if (isSectionRead(req)) {
				again.add(new URL(req.url()).pathname)
			}
		})
		await actions.click()
		await page.getByRole('menuitem', { name: /^(Refresh|Vernieuwen)$/i }).click()
		await expect
			.poll(() => [...first].filter((path) => !again.has(path)), {
				message: 'every section the first load read is read again',
				timeout: 30_000,
			})
			.toEqual([])
		expect(
			await page.evaluate(
				() => (window as any).__dashboardNotReloaded === true,
			),
			'the page was not reloaded',
		).toBe(true)
	})
})
