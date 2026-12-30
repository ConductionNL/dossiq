/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dossiq's widgets on NEXTCLOUD's own Dashboard (`/apps/dashboard/`), not on
 * dossiq's Dashboard page: they are offered in the Dashboard's widget picker,
 * the Cases overview widget draws open cases once it is in the layout, and a
 * case in it opens that case in dossiq rather than a 404.
 *
 * The widgets are registered through OpenRegister's app host
 * (AppHostRegistrar -> DashboardWidgetList), so "registered" is only proved by
 * Nextcloud offering them. The layout is written through the Dashboard's own
 * OCS endpoint and the old one is put back afterwards.
 *
 * The Cases overview lists open cases deadline first, so the seeded case gets
 * the earliest deadline on the instance and is the first row whatever else the
 * instance holds.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-fix-001-applicationphp-widget-registration-fix
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	FIXTURE_SCHEMAS,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const NC_DASHBOARD_URL = '/index.php/apps/dashboard/'
const LAYOUT_API = '/ocs/v2.php/apps/dashboard/api/v3/layout?format=json'
const WIDGET_ID = 'procest_cases_overview_widget'

/** The titles of the dossiq widgets the picker must offer. */
const OFFERED = [
	'Cases overview',
	'Deadline signals',
	'Stalled cases',
	'Task reminders',
]

const CASE_TITLE = `${RUN_PREFIX} Overzicht eerste zaak`

let api: APIRequestContext
let token: string
let previousLayout: string[] = []
let caseId: string

/**
 * The admin's Nextcloud Dashboard layout.
 *
 * @return The widget ids in the layout.
 */
async function readLayout(): Promise<string[]> {
	const res = await api.get(LAYOUT_API, { headers: { 'OCS-APIRequest': 'true' } })
	expect(res.ok(), `read layout -> ${res.status()} ${await res.text()}`).toBe(true)
	return (await res.json())?.ocs?.data?.layout ?? []
}

/**
 * Write the admin's Nextcloud Dashboard layout.
 *
 * @param layout The widget ids.
 */
async function writeLayout(layout: string[]): Promise<void> {
	const res = await api.post(LAYOUT_API, {
		headers: {
			'OCS-APIRequest': 'true',
			requesttoken: token,
			'Content-Type': 'application/json',
		},
		data: { layout },
	})
	expect(res.ok(), `write layout -> ${res.status()} ${await res.text()}`).toBe(
		true,
	)
}

test.describe('dossiq widgets on the Nextcloud Dashboard', () => {
	test.setTimeout(120_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(120_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		previousLayout = await readLayout()

		const caseType = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Overzicht`,
			identifier: `${RUN_PREFIX.toLowerCase()}-overzicht`,
			description:
				'Case type seeded by the Nextcloud Dashboard widget e2e spec.',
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
		caseId = objectId(
			await seedCase(api, token, {
				title: CASE_TITLE,
				caseType: caseTypeId,
				deadline: '2001-01-01',
			}),
		)
	})

	test.afterAll(async () => {
		await writeLayout(previousLayout)
		await cleanupRunObjects(api, token, [
			...FIXTURE_SCHEMAS.filter((schema) => schema !== 'caseType'),
			'statusType',
			'caseType',
		])
		await api.dispose()
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-fix-001a-widgets-appear-in-nextcloud-dashboard
	test("the Dashboard's widget picker offers dossiq's widgets, and Cases overview loads", async ({
		page,
	}) => {
		await writeLayout(previousLayout.filter((id) => id !== WIDGET_ID))
		await page.goto(NC_DASHBOARD_URL, PAGE_LOAD)
		await page.getByRole('button', { name: /^(Customize|Aanpassen)$/ }).click()
		const picker = page.getByRole('dialog')
		await expect(picker).toBeVisible({ timeout: 15_000 })
		for (const title of OFFERED) {
			await expect(
				picker.getByText(title, { exact: true }),
				`the picker should offer ${title}`,
			).toBeVisible()
		}

		// Added from the picker, the panel draws with its cases and no error.
		await picker.getByText('Cases overview', { exact: true }).click()
		await page.keyboard.press('Escape')
		const panel = page
			.locator(`[data-panel-id="${WIDGET_ID}"], #panel-${WIDGET_ID}, .panel`)
			.filter({ hasText: 'Cases overview' })
			.first()
		await expect(panel).toBeVisible({ timeout: 30_000 })
		await expect(panel.getByText(CASE_TITLE)).toBeVisible({ timeout: 30_000 })
		expect(await readLayout()).toContain(WIDGET_ID)
	})

	// @e2e openspec/specs/dashboard/spec.md#scenario-dash-fix-001b-casesoverviewwidget-deep-link-resolves-correctly
	test('a case in Cases overview opens that case in dossiq', async ({ page }) => {
		await writeLayout([
			WIDGET_ID,
			...previousLayout.filter((id) => id !== WIDGET_ID),
		])
		await page.goto(NC_DASHBOARD_URL, PAGE_LOAD)
		const item = page.getByRole('row').filter({ hasText: CASE_TITLE }).first()
		await expect(item).toBeVisible({ timeout: 60_000 })
		await item.click()
		await expect(page).toHaveURL(new RegExp(`/apps/dossiq/cases/${caseId}`), {
			timeout: 30_000,
		})
		await dismissSupportDialog(page)
		await expect(page.getByText(CASE_TITLE).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			page.getByText(/Page not found|Pagina niet gevonden/),
		).toHaveCount(0)
	})
})
