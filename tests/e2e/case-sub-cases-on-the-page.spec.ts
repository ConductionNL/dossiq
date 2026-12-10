/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-06 and REQ-CM-18: a parent case lists its sub-cases, and a sub-case
 * leads back to its parent.
 *
 * - The parent: the Related tab's `Sub-cases` section (object-list filtered
 *   on `parentCase = @objectId`) has Title, Status, Assignee and Deadline
 *   columns, one row per sub-case with its status by name, the roll-up
 *   `(completed/total completed)` under the list, and a row click opens the
 *   sub-case.
 * - The sub-case: the line under the title reads `All cases / <parent case
 *   number> / <own number>`, and the parent's number is a link to the parent.
 *   A top-level case has no such middle crumb.
 *
 * Two sub-cases are seeded, one in progress and one closed (final status and
 * an end date), so the roll-up has to count and not just total. The case type
 * has a 56-day processing term, so each case carries a deadline to show.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import { openCasePanel } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const ADMIN = process.env.ADMIN_USER ?? 'admin'
const PARENT = `${RUN_PREFIX} Bouwproject Centrum`
const ACTIVE = `${RUN_PREFIX} Vergunning fundering`
const DONE = `${RUN_PREFIX} Vergunning gevel`

let api: APIRequestContext
let token = ''
let sm: StateMachine
const ids = { parent: '', active: '', done: '' }

/**
 * Open a case page.
 *
 * @param page The page.
 * @param id   The case.
 */
async function openCase(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-breadcrumbs-crumb-0').first()).toBeVisible({ timeout: 30_000 })
}

/**
 * The breadcrumb's links to a case page (not the All cases crumb).
 *
 * @param page The page.
 */
function caseCrumbs(page: Page): Locator {
	return page.locator('a[data-testid^="cn-breadcrumbs-crumb-"][href*="/cases/"]')
}

/**
 * The deadline as the list prints it: the stored day as an English or a
 * Dutch short date, or as stored.
 *
 * @param ymd The stored Y-m-d.
 */
function shownDate(ymd: string): RegExp {
	const day = new Date(`${ymd}T12:00:00Z`)
	const en = day.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' })
	const nl = day.toLocaleDateString('nl-NL', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' })
	const escape = (text: string): string => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
	return new RegExp(`${escape(en)}|${escape(nl)}|${ymd}`)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', sm.caseTypeId, { processingDeadline: 'P56D' })
	ids.parent = objectId(await seedCase(api, token, { title: PARENT, caseType: sm.caseTypeId, status: sm.statusInProgress }))
	ids.active = objectId(await seedCase(api, token, {
		title: ACTIVE,
		caseType: sm.caseTypeId,
		status: sm.statusInProgress,
		parentCase: ids.parent,
		assignee: ADMIN,
	}))
	ids.done = objectId(await seedCase(api, token, {
		title: DONE,
		caseType: sm.caseTypeId,
		status: sm.statusDone,
		parentCase: ids.parent,
		endDate: '2026-12-01',
	}))
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-06 / REQ-CM-18: sub-cases on the case page', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-06g-case-detail-shows-sub-cases-section
	// @e2e case-management::cm-18b-sub-cases-displayed-on-parent
	test('the parent lists both sub-cases with status, assignee and deadline, rolls them up, and opens one on click', async ({ page }) => {
		const active = await showObject(api, 'case', ids.active)
		const deadline = String(active.deadline ?? '').slice(0, 10)
		expect(deadline, 'the sub-case carries a deadline').toMatch(/^\d{4}-\d{2}-\d{2}$/)

		await openCase(page, ids.parent)
		const section = await openCasePanel(page, 'subCases')
		await expect(section.getByText('Sub-cases', { exact: true }).first()).toBeVisible()
		for (const column of ['Title', 'Status', 'Assignee', 'Deadline']) {
			await expect(section.getByRole('columnheader', { name: column })).toBeVisible()
		}

		const rows = section.getByRole('row').filter({ hasText: RUN_PREFIX })
		await expect(rows).toHaveCount(2, PAGE_LOAD)
		const activeRow = rows.filter({ hasText: ACTIVE })
		await expect(activeRow).toContainText(`${RUN_PREFIX} In behandeling`)
		await expect(activeRow).toContainText(ADMIN)
		await expect(activeRow).toContainText(shownDate(deadline))
		await expect(rows.filter({ hasText: DONE })).toContainText(`${RUN_PREFIX} Afgehandeld`)

		// The roll-up: one of the two is completed.
		await expect(section).toContainText('(1/2 completed)')

		// Each row opens its sub-case.
		await activeRow.getByText(ACTIVE).click()
		await expect(page).toHaveURL(new RegExp(`/cases/${ids.active}$`), PAGE_LOAD)
		await expect(page.getByRole('heading', { level: 1, name: ACTIVE })).toBeVisible(PAGE_LOAD)
	})

	// @e2e case-management::cm-06h-sub-case-detail-shows-parent-breadcrumb
	// @e2e case-management::cm-18c-navigate-from-sub-case-to-parent
	test('a sub-case\'s breadcrumb names its parent and leads there; a top-level case has no parent crumb', async ({ page }) => {
		const parent = await showObject(api, 'case', ids.parent)
		const own = await showObject(api, 'case', ids.active)

		await openCase(page, ids.active)
		const crumbs = caseCrumbs(page)
		await expect(crumbs).toHaveCount(1)
		await expect(crumbs).toHaveText(String(parent.identifier))
		await expect(crumbs).toHaveAttribute('href', new RegExp(`/cases/${ids.parent}$`))
		// The sub-case's own number closes the trail.
		await expect(page.getByText(String(own.identifier), { exact: true }).first()).toBeVisible()

		await crumbs.click()
		await expect(page).toHaveURL(new RegExp(`/cases/${ids.parent}$`), PAGE_LOAD)
		await expect(page.getByRole('heading', { level: 1, name: PARENT })).toBeVisible(PAGE_LOAD)

		// The parent itself is top-level: no crumb leads to another case.
		await expect(page.getByTestId('cn-breadcrumbs-crumb-0').first()).toBeVisible()
		await expect(caseCrumbs(page)).toHaveCount(0)
	})
})
