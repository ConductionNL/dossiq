/*!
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
 * Creating one (CM-18a) goes through the section's `Create sub-case`
 * button: the form offers the parent type's allowed sub-case type, and the
 * stored case points at its parent while carrying its own type, first status
 * and term, so the parent is left as it was.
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
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const ADMIN = process.env.ADMIN_USER ?? 'admin'
const PARENT = `${RUN_PREFIX} Bouwproject Centrum`
const ACTIVE = `${RUN_PREFIX} Vergunning fundering`
const DONE = `${RUN_PREFIX} Vergunning gevel`
const FRESH = `${RUN_PREFIX} Bouwproject Noord`
const CREATED = `${RUN_PREFIX} Vergunning fundering Noord`

let api: APIRequestContext
let token = ''
let sm: StateMachine
/** The case type a sub-case may be created with: its own statuses and term. */
let child: StateMachine
const ids = { parent: '', active: '', done: '', fresh: '' }

/**
 * Open a case page.
 *
 * @param page The page.
 * @param id   The case.
 */
async function openCase(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-breadcrumbs-crumb-0').first()).toBeVisible({
		timeout: 30_000,
	})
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
	const en = day.toLocaleDateString('en-US', {
		month: 'short',
		day: 'numeric',
		year: 'numeric',
		timeZone: 'UTC',
	})
	const nl = day.toLocaleDateString('nl-NL', {
		month: 'short',
		day: 'numeric',
		year: 'numeric',
		timeZone: 'UTC',
	})
	const escape = (text: string): string =>
		text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
	return new RegExp(`${escape(en)}|${escape(nl)}|${ymd}`)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', sm.caseTypeId, {
		processingDeadline: 'P56D',
	})
	// The child type has its own lifecycle and a 28-day term; the parent's
	// type lists it as its one allowed sub-case type. Both carry a Dutch
	// confidentiality, which the create form copies onto the new case.
	child = await seedStateMachine(api, token)
	await updateObject(api, token, 'caseType', child.caseTypeId, {
		processingDeadline: 'P28D',
		confidentiality: 'openbaar',
	})
	await updateObject(api, token, 'caseType', sm.caseTypeId, {
		subCaseTypes: [child.caseTypeId],
		confidentiality: 'openbaar',
	})
	ids.fresh = objectId(
		await seedCase(api, token, {
			title: FRESH,
			caseType: sm.caseTypeId,
			status: sm.statusInProgress,
		}),
	)
	ids.parent = objectId(
		await seedCase(api, token, {
			title: PARENT,
			caseType: sm.caseTypeId,
			status: sm.statusInProgress,
		}),
	)
	ids.active = objectId(
		await seedCase(api, token, {
			title: ACTIVE,
			caseType: sm.caseTypeId,
			status: sm.statusInProgress,
			parentCase: ids.parent,
			assignee: ADMIN,
		}),
	)
	ids.done = objectId(
		await seedCase(api, token, {
			title: DONE,
			caseType: sm.caseTypeId,
			status: sm.statusDone,
			parentCase: ids.parent,
			endDate: '2026-12-01',
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-06 / REQ-CM-18: sub-cases on the case page', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-06g-case-detail-shows-sub-cases-section
	// @e2e case-management::cm-18b-sub-cases-displayed-on-parent
	// @e2e case-dashboard-view::cdv-05a-display-sub-cases
	test('the parent lists both sub-cases with status, assignee and deadline, rolls them up, and opens one on click', async ({
		page,
	}) => {
		const active = await showObject(api, 'case', ids.active)
		const deadline = String(active.deadline ?? '').slice(0, 10)
		expect(deadline, 'the sub-case carries a deadline').toMatch(
			/^\d{4}-\d{2}-\d{2}$/,
		)

		await openCase(page, ids.parent)
		const section = await openCasePanel(page, 'subCases')
		await expect(
			section.getByText('Sub-cases', { exact: true }).first(),
		).toBeVisible()
		for (const column of ['Title', 'Status', 'Assignee', 'Deadline']) {
			await expect(
				section.getByRole('columnheader', { name: column }),
			).toBeVisible()
		}

		const rows = section.getByRole('row').filter({ hasText: RUN_PREFIX })
		await expect(rows).toHaveCount(2, PAGE_LOAD)
		const activeRow = rows.filter({ hasText: ACTIVE })
		await expect(activeRow).toContainText(`${RUN_PREFIX} In behandeling`)
		await expect(activeRow).toContainText(ADMIN)
		await expect(activeRow).toContainText(shownDate(deadline))
		await expect(rows.filter({ hasText: DONE })).toContainText(
			`${RUN_PREFIX} Afgehandeld`,
		)

		// The roll-up: one of the two is completed.
		await expect(section).toContainText('(1/2 completed)')

		// Each row opens its sub-case.
		await activeRow.getByText(ACTIVE).click()
		await expect(page).toHaveURL(new RegExp(`/cases/${ids.active}$`), PAGE_LOAD)
		await expect(
			page.getByRole('heading', { level: 1, name: ACTIVE }),
		).toBeVisible(PAGE_LOAD)
	})

	// @e2e case-management::cm-06h-sub-case-detail-shows-parent-breadcrumb
	// @e2e case-management::cm-18c-navigate-from-sub-case-to-parent
	test("a sub-case's breadcrumb names its parent and leads there; a top-level case has no parent crumb", async ({
		page,
	}) => {
		const parent = await showObject(api, 'case', ids.parent)
		const own = await showObject(api, 'case', ids.active)

		await openCase(page, ids.active)
		const crumbs = caseCrumbs(page)
		await expect(crumbs).toHaveCount(1)
		await expect(crumbs).toHaveText(String(parent.identifier))
		await expect(crumbs).toHaveAttribute(
			'href',
			new RegExp(`/cases/${ids.parent}$`),
		)
		// The sub-case's own number closes the trail.
		await expect(
			page.getByText(String(own.identifier), { exact: true }).first(),
		).toBeVisible()

		await crumbs.click()
		await expect(page).toHaveURL(new RegExp(`/cases/${ids.parent}$`), PAGE_LOAD)
		await expect(
			page.getByRole('heading', { level: 1, name: PARENT }),
		).toBeVisible(PAGE_LOAD)

		// The parent itself is top-level: no crumb leads to another case.
		await expect(
			page.getByTestId('cn-breadcrumbs-crumb-0').first(),
		).toBeVisible()
		await expect(caseCrumbs(page)).toHaveCount(0)
	})

	// @e2e case-management::cm-18a-create-a-sub-case
	// @e2e case-management::cm-01h-create-sub-case-with-parentcase-context
	test('Create sub-case stores a case under the parent with its own type, status and deadline', async ({
		page,
	}) => {
		const parentBefore = await showObject(api, 'case', ids.fresh)

		await openCase(page, ids.fresh)
		const section = await openCasePanel(page, 'subCases')
		await section
			.getByRole('button', { name: /^(Create sub-case|Deelzaak aanmaken)$/ })
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: /Sub-case type|Type deelzaak/ })
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await dialog
			.getByRole('combobox', { name: /Sub-case type|Type deelzaak/i })
			.click()
		await page
			.getByRole('option')
			.filter({ hasText: child.caseTypeTitle })
			.first()
			.click()
		await dialog.getByRole('textbox').first().fill(CREATED)
		await dialog
			.getByRole('button', { name: /^(Create sub-case|Deelzaak aanmaken)$/ })
			.click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		// THEN a new case exists with parentCase referencing the parent ...
		let created: Record<string, unknown> = {}
		await expect(async () => {
			const rows = await listObjects(api, 'case', {
				title: CREATED,
				_limit: '20',
			})
			created =
				rows.find(
					(row: Record<string, unknown>) =>
						String(row.title ?? '') === CREATED,
				) ?? {}
			expect(created.id, `no case titled ${CREATED} was stored`).toBeTruthy()
		}).toPass({ timeout: 30_000 })
		trackCreatedObject('case', String(created.id))
		expect(String(created.parentCase)).toBe(ids.fresh)

		// ... numbered like any new case (CM-01h: the creation rules apply
		// normally): its own identifier, not the parent's, and a start date.
		expect(
			String(created.identifier ?? ''),
			'the sub-case is numbered',
		).not.toBe('')
		expect(String(created.identifier)).not.toBe(
			String(parentBefore.identifier ?? ''),
		)
		expect(
			String(created.startDate ?? ''),
			'the sub-case has a start date',
		).not.toBe('')

		// ... with its own lifecycle: its type's first status and its type's
		// 28-day term, neither of which is the parent's.
		expect(String(created.caseType)).toBe(child.caseTypeId)
		expect(String(created.status)).toBe(child.statusReceived)
		expect(String(created.status)).not.toBe(String(parentBefore.status))
		const start = String(created.startDate ?? '').slice(0, 10)
		const deadline = String(created.deadline ?? '').slice(0, 10)
		expect(
			Math.round((Date.parse(deadline) - Date.parse(start)) / 86_400_000),
		).toBe(28)
		expect(deadline).not.toBe(String(parentBefore.deadline ?? '').slice(0, 10))

		// The parent is unchanged, and lists the new sub-case.
		const parentAfter = await showObject(api, 'case', ids.fresh)
		expect(parentAfter.status).toBe(parentBefore.status)
		expect(parentAfter.deadline).toBe(parentBefore.deadline)
		await openCase(page, ids.fresh)
		const after = await openCasePanel(page, 'subCases')
		await expect(
			after.getByRole('row').filter({ hasText: CREATED }),
		).toContainText(`${RUN_PREFIX} Ontvangen`, PAGE_LOAD)
	})
})
