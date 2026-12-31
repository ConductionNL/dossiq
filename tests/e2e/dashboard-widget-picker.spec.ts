/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dossiq's widgets are offered in Nextcloud's dashboard widget picker
 * (dashboard REQ-DASH-018 "All three workflow widgets SHALL be registered at
 * app boot via Application").
 *
 * WHAT IS ASSERTED, AND WHY THIS WAY
 * ----------------------------------
 * - A signed-in user opens Nextcloud's own Dashboard and its Customize
 *   dialog, whose "Choose widgets" list is the picker.
 * - The three workflow widgets (Cases overview, My work, Start case) and the
 *   signalering widgets (Deadline signals, Task reminders) are each listed.
 * - The picker is read after the user's layout is left as it is, so the check
 *   does not depend on which widgets happen to be on the board.
 *
 * Controls are found by role and accessible name in English.
 *
 * @spec openspec/specs/dashboard/spec.md#req-dash-018-all-three-workflow-widgets-shall-be-registered-at-app-boot-via-application
 */

import { expect, test } from '@playwright/test'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const NC_DASHBOARD_URL = '/index.php/apps/dashboard/'

const WORKFLOW_WIDGETS = ['Cases overview', 'My work', 'Start case']
const SIGNALERING_WIDGETS = ['Deadline signals', 'Task reminders']

test.describe('The Nextcloud dashboard widget picker', () => {
	test.setTimeout(120_000)

	// @e2e dashboard::widgets-appear-in-the-dashboard-picker
	test('lists the workflow widgets alongside the signalering widgets', async ({
		page,
	}) => {
		await page.goto(NC_DASHBOARD_URL, PAGE_LOAD)
		await dismissSupportDialog(page)

		await page.getByRole('button', { name: /^Customize/ }).click()
		const picker = page.getByRole('dialog')
		await expect(picker).toBeVisible({ timeout: 30_000 })

		for (const title of [...WORKFLOW_WIDGETS, ...SIGNALERING_WIDGETS]) {
			await expect(
				picker.getByText(title, { exact: true }),
				`${title} is offered in the picker`,
			).toBeVisible()
		}
	})
})
