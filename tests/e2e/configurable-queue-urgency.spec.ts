/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * configurable-queue-urgency: the Urgency sort is the server's score, every
 * card carries a deadline tier pill, and the admin settings carry the queue
 * urgency section. The list is the `my-work` default view of the Cases index;
 * opening on Urgency and the tier pill are that view's overrides
 * (`sortOption`, `cardLayout.headPill`).
 *
 * Two cases are seeded on the signed-in user, from the same case type. The
 * high one started a day earlier, so its deadline is no later, and its
 * priority (derived from impact and urgency on every save) is higher: it must
 * rank first under Urgency. The low one started later, so it must come first
 * under Newest. Both are found by title, so neither answer depends on what
 * else the user holds.
 *
 * The admin section is reset to the defaults before it is read and after it
 * is written, because the settings are instance-wide and the rig is shared.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { STORAGE_STATE } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { chooseSort, dismissSupportDialog, expectSort } from './helpers/nav.ts'
import { CasesSavedView, VIEW_OVERRIDES_APPLIED } from './helpers/page-components.ts'

const ME = process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin'
const SETTINGS = '/index.php/settings/admin/dossiq'
/** The tab the Queue urgency section sits on; the admin page keeps its tab in the URL fragment. */
const URGENCY_TAB = /^(Advanced|Geavanceerd)\b/
const HIGH = `${RUN_PREFIX} queue urgency high`
const LOW = `${RUN_PREFIX} queue urgency low`
const DEFAULTS = {
	queue_critical_days: '3',
	queue_warning_days: '7',
	queue_priority_weight: '10',
	queue_idle_weight: '0.5',
}

let api: APIRequestContext
let token: string

/**
 * Write the queue settings through the app's own admin settings write.
 *
 * @param values The keys to write.
 */
async function writeSettings(values: Record<string, string>): Promise<void> {
	const res = await api.post('/index.php/apps/dossiq/api/settings', {
		headers: {
			requesttoken: token,
			'Content-Type': 'application/json',
			'OCS-APIREQUEST': 'true',
		},
		data: values,
	})
	expect(res.ok(), 'the settings write must answer 2xx').toBeTruthy()
}

/**
 * Open the admin settings on the tab that holds the Queue urgency section.
 *
 * The admin page is one tabbed shell (admin-settings-tabs): the section is
 * `#section-queue-urgency` on the Advanced tab, its fields are the library's
 * `cn-settings-field-<key>` and its button `cn-settings-fields-save`.
 *
 * @param page The page.
 * @return The section.
 */
async function openUrgencySection(page: Page): Promise<Locator> {
	await page.goto(`${SETTINGS}#advanced`)
	const tab = page.getByRole('tab', { name: URGENCY_TAB })
	await expect(tab).toBeVisible({ timeout: 60_000 })
	if ((await tab.getAttribute('aria-selected')) !== 'true') {
		await tab.click()
	}
	const section = page.locator('#section-queue-urgency')
	await expect(section).toBeVisible({ timeout: 60_000 })
	return section
}

/**
 * The input of one queue urgency field.
 *
 * @param section The Queue urgency section.
 * @param key The app config key.
 * @return The input.
 */
function urgencyInput(section: Locator, key: string): Locator {
	return section.locator(`[data-testid="cn-settings-field-${key}"] input`)
}

/**
 * Open the Assigned to me view and wait for the two seeded cases.
 *
 * @param page The page.
 */
async function openMyWork(page: Page): Promise<void> {
	await page.goto(`/index.php/apps/dossiq${CasesSavedView('my-work')}`)
	await dismissSupportDialog(page)
	// Narrowed to this run's two cases through the page's own search box (the
	// saved view does not take `_search` from the URL). Assigned to me holds
	// every case the account was ever given, 20 to a page: on a used instance
	// (55 on a live rig, 30 Nov) the low card sorted onto page two.
	const search = page.getByRole('searchbox').first()
	await expect(search).toBeVisible({ timeout: 60_000 })
	await search.fill(`${RUN_PREFIX} queue urgency`)
	await search.press('Enter')
	await expect(page.locator('.cn-object-card', { hasText: HIGH })).toBeVisible({
		timeout: 60_000,
	})
	await expect(page.locator('.cn-object-card', { hasText: LOW })).toBeVisible({
		timeout: 60_000,
	})
}

/**
 * The order of the two seeded cards on the page.
 *
 * @param page The page.
 * @return The two titles, in the order the cards appear.
 */
async function seededOrder(page: Page): Promise<string[]> {
	const titles = await page.locator('.cn-object-card__title').allInnerTexts()
	return titles
		.map((title) => title.trim())
		.filter((title) => title === HIGH || title === LOW)
}

test.describe('configurable-queue-urgency', () => {
	test.setTimeout(300_000)

	test.beforeAll(async ({ baseURL }) => {
		api = await request.newContext({ baseURL, storageState: STORAGE_STATE })
		token = await getRequestToken(api)
		await writeSettings(DEFAULTS)
		const caseType = await ensureCaseType(api, token)
		const today = new Date().toISOString().slice(0, 10)
		const yesterday = new Date(Date.now() - 86_400_000)
			.toISOString()
			.slice(0, 10)
		await seedCase(api, token, {
			title: HIGH,
			caseType: caseType.id,
			assignee: ME,
			impact: 'high',
			urgency: 'high',
			startDate: yesterday,
		})
		await seedCase(api, token, {
			title: LOW,
			caseType: caseType.id,
			assignee: ME,
			impact: 'low',
			urgency: 'low',
			startDate: today,
		})
	})

	test.afterAll(async () => {
		await writeSettings(DEFAULTS)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e openspec/specs/werkvoorraad-intelligent-queue/spec.md#scenario-urgency-is-the-default-sort
	test('Urgency is the default, and it ranks by the score', async ({ page }) => {
		test.fixme(
			!VIEW_OVERRIDES_APPLIED,
			'needs the view to select its sort option: openspec/changes/archive/2026-10-30-lists-are-views/restore.md section 2',
		)
		await openMyWork(page)
		await expectSort(page, 'Urgency')

		await expect(page.locator('[data-testid="urgency-fallback"]')).toHaveCount(0)
		expect(
			await seededOrder(page),
			'the earlier, higher-priority case must rank first',
		).toEqual([HIGH, LOW])
	})

	// @e2e openspec/specs/werkvoorraad-intelligent-queue/spec.md#scenario-toggling-to-newest-re-sorts
	test('Newest re-sorts by start date', async ({ page }) => {
		await openMyWork(page)

		await chooseSort(page, 'Newest')
		await expect(page.locator('.cn-object-card', { hasText: LOW })).toBeVisible({
			timeout: 60_000,
		})
		await expect
			.poll(() => seededOrder(page), { timeout: 30_000 })
			.toEqual([LOW, HIGH])
	})

	// @e2e openspec/specs/werkvoorraad-intelligent-queue/spec.md#scenario-normal-tier-shows-no-chip
	test('every seeded card carries a pill, and the normal tier is no coloured chip', async ({
		page,
	}) => {
		test.fixme(
			!VIEW_OVERRIDES_APPLIED,
			'needs the view card layout: openspec/changes/archive/2026-10-30-lists-are-views/restore.md section 2',
		)
		await openMyWork(page)

		// The seeded type's own term decides the tier, so the pill text is read
		// rather than assumed; what the scenario fixes is that a pill is there,
		// and that a normal-tier pill is the neutral one.
		const pill = page
			.locator('.cn-object-card', { hasText: LOW })
			.getByTestId('cn-object-card-head-pill')
		await expect(pill).toBeVisible({ timeout: 60_000 })
		const text = (await pill.innerText()).trim()
		if (text === 'Normal' || text === 'Normaal') {
			await expect(pill).toHaveClass(/cn-status-badge--default/)
		}
	})

	// @e2e openspec/specs/admin-settings/spec.md#scenario-the-section-shows-the-defaults
	test('the admin section shows the defaults', async ({ page }) => {
		const section = await openUrgencySection(page)

		await expect(urgencyInput(section, 'queue_critical_days')).toHaveValue('3')
		await expect(urgencyInput(section, 'queue_warning_days')).toHaveValue('7')
		await expect(urgencyInput(section, 'queue_priority_weight')).toHaveValue(
			'10',
		)
		await expect(urgencyInput(section, 'queue_idle_weight')).toHaveValue('0.5')
	})

	// @e2e openspec/specs/admin-settings/spec.md#scenario-a-saved-threshold-comes-back-after-a-reload
	test('a saved threshold comes back after a reload', async ({ page }) => {
		const section = await openUrgencySection(page)

		await urgencyInput(section, 'queue_critical_days').fill('5')
		await section.getByTestId('cn-settings-fields-save').click()
		await expect(section.getByText(/^(Saved|Opgeslagen)\.?$/)).toBeVisible({
			timeout: 30_000,
		})

		// Nextcloud's app config is cached per request for a few seconds; the
		// reload reads the initial state the server renders.
		await page.waitForTimeout(4_000)
		const reloaded = await openUrgencySection(page)
		await expect(urgencyInput(reloaded, 'queue_critical_days')).toHaveValue(
			'5',
			{
				timeout: 60_000,
			},
		)
	})
})
