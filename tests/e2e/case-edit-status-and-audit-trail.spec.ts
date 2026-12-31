/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-02, REQ-CM-14 and REQ-CM-22: a handler changes a case on its page,
 * and the case's audit trail says who changed what, when, from what and to
 * what.
 *
 * The audit trail is the case sidebar's `Audit trail` tab (OpenRegister's own
 * log of the object; the History tab holds notes, calls and messages and
 * points here for the full trail). It lists one entry per action; the Action
 * filter narrows it to `create` or `update`, and opening an entry shows the
 * user, the date and a `Changes` list of field, old value, arrow, new value.
 * A case page reads the case several times, so the list is full of `read`
 * entries: every test filters before it reads.
 *
 * The edits are made the way a handler makes them: the inline editors of the
 * Core case data card (Description, Assignee) and a click on the next stage of
 * the Timeline. Every saved value is read back over the API too, so a page
 * that only looked updated cannot pass.
 *
 * Not covered here, on purpose:
 * - CM-02b (priority): the case page draws Priority read-only; it is derived
 *   from Impact and Urgency (`priorityDerived`), so there is no priority edit
 *   for a handler to make.
 * - CM-07b (dates under the stages): the Timeline draws no date under a
 *   passed stage today, so that scenario stays uncovered rather than being
 *   asserted on something else.
 * - CM-14b is an API refusal and belongs in the Newman collection.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import { openCaseSidebar } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

// The case's own fields: 'Core case data' in the full structure profile,
// 'Case details' in the simple profile a fresh instance starts with
// (tests/e2e/helpers/case-panels.ts, CASE_PANELS.data).
const CASE_DATA_CARD = /^(Core case data|Case details)$/

const ADMIN = process.env.ADMIN_USER ?? 'admin'
/** The non-admin account ci-seed.sh creates; the handler a case is handed to. */
const OTHER_HANDLER = process.env.E2E_USER_NAME ?? 'e2euser'

const OLD_DESCRIPTION = 'Verbouwing'
const NEW_DESCRIPTION = 'Verbouwing woonhuis, 3 bouwlagen, 180 m2'

let api: APIRequestContext
let token = ''
let sm: StateMachine

/**
 * Open a case page and wait for its core data.
 *
 * @param page The page.
 * @param id   The case.
 */
async function openCase(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/dossiq/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByText(CASE_DATA_CARD).first()).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * Open the case sidebar's audit trail, narrowed to one action, and return its
 * entries.
 *
 * @param page   The page, on a case.
 * @param action `create` or `update`.
 */
async function auditEntries(
	page: Page,
	action: 'create' | 'update',
): Promise<Locator> {
	const sidebar = await openCaseSidebar(page)
	await expect(sidebar.getByRole('tab', { name: 'Audit trail' })).toHaveAttribute(
		'aria-selected',
		'true',
	)
	await sidebar.getByRole('combobox', { name: 'Action' }).click()
	await page.getByRole('option', { name: action, exact: true }).click()
	await page.keyboard.press('Escape')
	const entries = sidebar
		.getByRole('listitem')
		.filter({ has: page.getByRole('link') })
	// Only the chosen action is left once the filter applies.
	await expect(entries.first()).toContainText(action, PAGE_LOAD)
	await expect(entries.filter({ hasText: /\bread\b/ })).toHaveCount(0)
	return entries
}

/**
 * Open one audit entry and return the sidebar text, whitespace collapsed, so a
 * change reads `field old → new`.
 *
 * @param page  The page.
 * @param entry The entry to open.
 */
async function entryDetail(
	page: Page,
	entry: Locator,
): Promise<() => Promise<string>> {
	await entry.getByRole('link').click()
	const sidebar = page.locator('.app-sidebar')
	await expect(sidebar.getByText('Changes', { exact: true })).toBeVisible(
		PAGE_LOAD,
	)
	return async () => (await sidebar.innerText()).replace(/\s+/g, ' ')
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
	// A processing term, so a new case carries a calculated deadline.
	await updateObject(api, token, 'caseType', sm.caseTypeId, {
		processingDeadline: 'P56D',
	})
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-02 / REQ-CM-22: changing a case is recorded in its audit trail', () => {
	test.setTimeout(180_000)

	// @e2e case-management::cm-02a-update-case-description
	// @e2e case-management::cm-22b-property-change-audit-entry
	test('a new description is saved and the trail names the field, both values, the user and the time', async ({
		page,
	}) => {
		const id = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Omschrijving wijzigen`,
				caseType: sm.caseTypeId,
				description: OLD_DESCRIPTION,
			}),
		)
		await openCase(page, id)
		await page.getByRole('button', { name: 'Edit Description' }).click()
		await page
			.getByRole('textbox', { name: /^Description/ })
			.last()
			.fill(NEW_DESCRIPTION)
		await page.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(page.getByText(NEW_DESCRIPTION).first()).toBeVisible({
			timeout: 20_000,
		})

		// THEN the object is updated.
		await expect
			.poll(async () => (await showObject(api, 'case', id)).description, {
				timeout: 20_000,
			})
			.toBe(NEW_DESCRIPTION)

		// AND the trail records user, timestamp, field, old and new value.
		await openCase(page, id)
		const entries = await auditEntries(page, 'update')
		const entry = entries.filter({ hasText: ADMIN }).first()
		await expect(entry).toContainText(/\b\d{4}\b.*\d{1,2}:\d{2}/)
		const detail = await entryDetail(page, entry)
		await expect
			.poll(detail, PAGE_LOAD)
			.toContain(`description ${OLD_DESCRIPTION} → ${NEW_DESCRIPTION}`)
		await expect.poll(detail).toMatch(new RegExp(`User ${ADMIN} Date \\S`))
	})

	// @e2e case-management::cm-02c-reassign-case-handler
	test('a handler reassigned on the page is stored and the trail records the old and the new handler', async ({
		page,
	}) => {
		const id = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Behandelaar wijzigen`,
				caseType: sm.caseTypeId,
				assignee: ADMIN,
			}),
		)
		await openCase(page, id)
		await page.getByRole('button', { name: 'Edit Assignee' }).click()
		// The inline user picker carries no accessible name of its own (NOTE in
		// the PR), so it is found inside the Assignee cell it edits.
		const cell = page.locator('.cn-object-data-widget__cell').filter({
			has: page.locator('.cn-object-data-widget__label', {
				hasText: /^Assignee$/,
			}),
		})
		const picker = cell.getByRole('combobox')
		await picker.click()
		await picker.pressSequentially(OTHER_HANDLER, { delay: 30 })
		// The picker lists people by display name, the store keeps the user id.
		const who = await api.get(
			`/ocs/v2.php/cloud/users/${OTHER_HANDLER}?format=json`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		expect(
			who.ok(),
			`the ${OTHER_HANDLER} account ci-seed.sh creates`,
		).toBeTruthy()
		const displayName = String(
			(await who.json()).ocs.data.displayname || OTHER_HANDLER,
		)
		await page
			.getByRole('option')
			.filter({ hasText: displayName })
			.first()
			.click()
		// Picking a person saves it; there is no separate Save.
		await expect(cell.getByRole('combobox')).toHaveCount(0, { timeout: 20_000 })
		await expect(cell).toContainText(
			new RegExp(`${displayName}|${OTHER_HANDLER}`),
			{ timeout: 20_000 },
		)

		// THEN the assignee field holds the new handler.
		await expect
			.poll(async () => (await showObject(api, 'case', id)).assignee, {
				timeout: 20_000,
			})
			.toBe(OTHER_HANDLER)

		// AND the trail records the change from one handler to the other.
		await openCase(page, id)
		const entries = await auditEntries(page, 'update')
		const detail = await entryDetail(page, entries.first())
		await expect
			.poll(detail, PAGE_LOAD)
			.toContain(`assignee ${ADMIN} → ${OTHER_HANDLER}`)
	})

	// @e2e case-management::cm-02b-update-case-priority
	test('raising the urgency on the page raises the priority from normal to high, and the trail records it', async ({
		page,
	}) => {
		// Priority is not typed: the case type's matrix derives it from impact
		// and urgency (case-priority), so the handler's change is the urgency.
		const id = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Prioriteit wijzigen`,
				caseType: sm.caseTypeId,
				impact: 'medium',
				urgency: 'medium',
			}),
		)
		expect(
			(await showObject(api, 'case', id)).priority,
			'medium and medium derive normal',
		).toBe('normal')

		await openCase(page, id)
		await page.getByRole('button', { name: 'Edit Urgency' }).click()
		const cell = page.locator('.cn-object-data-widget__cell').filter({
			has: page.locator('.cn-object-data-widget__label', {
				hasText: /^Urgency$/,
			}),
		})
		await cell.getByRole('combobox').click()
		await page
			.getByRole('option', { name: /^High$/i })
			.first()
			.click()
		// Picking a value saves it; there is no separate Save.
		await expect(cell.getByRole('combobox')).toHaveCount(0, { timeout: 20_000 })

		// THEN the priority field is updated, in the store and on the page.
		await expect
			.poll(async () => (await showObject(api, 'case', id)).priority, {
				timeout: 20_000,
			})
			.toBe('high')
		await openCase(page, id)
		const priority = page.locator('.cn-object-data-widget__cell').filter({
			has: page.locator('.cn-object-data-widget__label', {
				hasText: /^Priority$/,
			}),
		})
		await expect(priority).toContainText(/high/i, { timeout: 20_000 })

		// AND the trail records the change.
		const entries = await auditEntries(page, 'update')
		const detail = await entryDetail(page, entries.first())
		await expect.poll(detail, PAGE_LOAD).toContain('priority normal → high')
	})

	// @e2e case-management::cm-14a-valid-status-change
	// @e2e case-management::cm-22a-status-change-audit-entry
	test('a click on the next stage moves the case and the trail records who moved it from which status to which', async ({
		page,
	}) => {
		const id = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Status wijzigen`,
				caseType: sm.caseTypeId,
			}),
		)
		await openCase(page, id)
		const stages = page
			.getByRole('list', { name: 'Case progress' })
			.getByRole('listitem')
		await expect(stages.nth(0)).toHaveAttribute('aria-current', 'step')
		await stages.nth(1).click()

		// THEN the status is updated, on the page and in the store.
		await expect
			.poll(async () => (await showObject(api, 'case', id)).status, {
				timeout: 20_000,
			})
			.toBe(sm.statusInProgress)
		await openCase(page, id)
		await expect(stages.nth(1)).toHaveAttribute(
			'aria-current',
			'step',
			PAGE_LOAD,
		)
		await expect(stages.nth(0)).toHaveClass(/stage--completed/)

		// AND the trail records who, when, from "Ontvangen" to "In behandeling".
		const entries = await auditEntries(page, 'update')
		const entry = entries.first()
		await expect(entry).toContainText(ADMIN)
		await expect(entry).toContainText(/\b\d{4}\b.*\d{1,2}:\d{2}/)
		const detail = await entryDetail(page, entry)
		await expect
			.poll(detail, PAGE_LOAD)
			.toContain(`status ${sm.statusReceived} → ${sm.statusInProgress}`)
		await expect
			.poll(detail)
			.toContain(
				`statusPublicLabel ${RUN_PREFIX} Ontvangen → ${RUN_PREFIX} In behandeling`,
			)
		await expect.poll(detail).toMatch(new RegExp(`User ${ADMIN} Date \\S`))
	})

	// @e2e case-management::cm-22d-case-creation-audit-entry
	test('a new case has a create entry with its user, case type, first status and calculated deadline', async ({
		page,
	}) => {
		const id = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Aangemaakt`,
				caseType: sm.caseTypeId,
			}),
		)
		const stored = await showObject(api, 'case', id)
		expect(stored.deadline, 'the P56D term gives the case a deadline').toMatch(
			/^\d{4}-\d{2}-\d{2}/,
		)

		await openCase(page, id)
		const entries = await auditEntries(page, 'create')
		await expect(entries).toHaveCount(1)
		await expect(entries.first()).toContainText(ADMIN)
		const detail = await entryDetail(page, entries.first())
		await expect
			.poll(detail, PAGE_LOAD)
			.toMatch(new RegExp(`User ${ADMIN} Date \\S`))
		await expect.poll(detail).toContain(`caseType ${sm.caseTypeId}`)
		await expect.poll(detail).toContain(`status ${sm.statusReceived}`)
		await expect.poll(detail).toContain(`deadline ${stored.deadline}`)
	})
})
