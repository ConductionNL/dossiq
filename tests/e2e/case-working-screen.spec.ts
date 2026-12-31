/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case page as one working screen (REQ-CDV-01, -03, -10): it opens from
 * a bookmarkable address, says so when a case does not exist, takes a note,
 * hands the case to another handler and saves an edited title, all without
 * leaving the page.
 *
 * Every assertion reads the outcome twice where it can: once on screen and
 * once from the register, so a page that only LOOKS saved fails.
 *
 * Labels are matched in English or Dutch, the two languages the test user
 * may have. Values this spec seeds (titles, the handler's uid) are matched
 * literally.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser, provisioningContext } from './helpers/auth.ts'
import { openCaseSidebar } from './helpers/case-panels.ts'
import {
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`

/** A second handler the case is handed to; its uid is also its display name. */
const HANDLER = 'e2ebehandelaar'

/** The Data tab's value cell for one field, by its label. */
function dataValue(page: Page, label: string) {
	return page
		.locator('.cn-object-data-widget__cell')
		.filter({
			has: page.locator('.cn-object-data-widget__label', {
				hasText: new RegExp(`^${label}$`),
			}),
		})
		.first()
		.locator('.cn-object-data-widget__value')
}

/**
 * Open a case page and wait for its data panel.
 *
 * @param page   The page under test.
 * @param caseId The case to open.
 */
async function openCase(page: Page, caseId: string): Promise<void> {
	await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(dataValue(page, 'Title|Titel')).toBeVisible({ timeout: 60_000 })
}

test.describe('Case working screen', () => {
	// One case, edited in order: the rename test and the refusal test read it.
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	let api: APIRequestContext
	let token = ''
	let machine: any
	let caseTitle = ''
	let caseId = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const admin = await provisioningContext(playwright, baseURL!)
		await ensureUser(admin, '', HANDLER, 'Behandelaar-e2e-2026!')
		await admin.dispose()

		machine = await seedStateMachine(api, token)
		caseTitle = `${RUN_PREFIX} Dakkapel Vondelstraat 12`
		const seeded = await seedCase(api, token, {
			title: caseTitle,
			caseType: machine.caseTypeId,
			assignee: 'admin',
		})
		caseId = objectId(seeded)
	})

	test.afterAll(async () => {
		// No delete: the case schema is archival, a user DELETE is refused by
		// design. The run prefix keeps the residue recognisable for the sweep.
		await api?.dispose()
	})

	// @e2e case-dashboard-view::cdv-01a-load-case-dashboard
	test('a case opens on one page from its own address, and the address reopens it', async ({
		page,
	}) => {
		await openCase(page, caseId)

		// The address is the case's own, so it can be bookmarked.
		expect(new URL(page.url()).pathname).toMatch(
			new RegExp(`/apps/${REGISTER}/cases/${caseId}$`),
		)

		// One page holds the case's title, its data, its lifecycle and its tabs.
		await expect(
			page.getByRole('heading', { name: caseTitle, exact: true }).first(),
		).toBeVisible()
		await expect(dataValue(page, 'Title|Titel')).toHaveText(caseTitle)
		await expect(dataValue(page, 'Status')).toContainText('Ontvangen')
		// The lifecycle beside the data lists every status of the type.
		for (const status of ['Ontvangen', 'In behandeling', 'Afgehandeld']) {
			await expect(
				page.getByText(`${RUN_PREFIX} ${status}`, { exact: true }).first(),
			).toBeVisible()
		}
		for (const tab of [
			/^(Overview|Overzicht)\b/,
			/^(Files|Bestanden)\b/,
			/^(Tasks|Taken)\b/,
			/^(History|Historie)\b/,
		]) {
			await expect(page.getByRole('tab', { name: tab }).first()).toBeVisible()
		}

		// Reopening the same address in a fresh load shows the same case.
		await page.reload(PAGE_LOAD)
		await expect(dataValue(page, 'Title|Titel')).toBeVisible({ timeout: 60_000 })
		await expect(dataValue(page, 'Title|Titel')).toHaveText(caseTitle)
	})

	// @e2e case-dashboard-view::cdv-01c-case-not-found
	test('an address with no case behind it says so and offers the way back', async ({
		page,
	}) => {
		await page.goto(
			`${APP_URL}cases/00000000-0000-4000-8000-000000000000`,
			PAGE_LOAD,
		)
		await dismissSupportDialog(page)

		await expect(
			page.getByText(/^(Not found|Niet gevonden|Zaak niet gevonden)$/).first(),
		).toBeVisible({ timeout: 60_000 })
		const back = page.getByRole('link', {
			name: /^(Back to Cases|Terug naar (Zaken|overzicht))$/i,
		})
		await expect(back).toBeVisible()
		// No case data is drawn for a case that does not exist.
		await expect(page.locator('.cn-object-data-widget__cell')).toHaveCount(0)

		await back.click()
		await expect(page).toHaveURL(new RegExp(`/apps/${REGISTER}/cases/?$`), {
			timeout: 30_000,
		})
	})

	// @e2e case-dashboard-view::cdv-03b-quick-note-addition
	test('a note is added from the History tab, lands on top with its author, and the field clears', async ({
		page,
	}) => {
		await openCase(page, caseId)
		await page
			.getByRole('tab', { name: /^(History|Historie)\b/ })
			.first()
			.click()

		const composer = page.getByTestId('cn-timeline-composer').last()
		const draft = composer.getByTestId('cn-timeline-draft')
		await expect(draft).toBeVisible({ timeout: 60_000 })
		const entries = page
			.getByTestId('cn-timeline-list')
			.first()
			.getByTestId('cn-timeline-entry')

		const first = `${RUN_PREFIX} eerste notitie: aanvrager gebeld`
		const second = `${RUN_PREFIX} tweede notitie: tekening ontvangen`
		for (const text of [first, second]) {
			await draft.fill(text)
			await composer.getByTestId('cn-timeline-save').click()
			await expect(entries.filter({ hasText: text })).toHaveCount(1, {
				timeout: 30_000,
			})
			// The input is empty again for the next note.
			await expect(draft).toHaveValue('')
		}

		// Newest first, with who wrote it and when.
		await expect(entries.first()).toContainText(second)
		await expect(entries.nth(1)).toContainText(first)
		const newest = entries.first()
		await expect(newest.locator('.cn-timeline-manage__author')).toHaveText(
			/admin/,
		)
		await expect(newest.locator('.cn-timeline-manage__moment')).not.toBeEmpty()

		// And it is stored: a reload shows both notes, still newest first.
		await page.reload(PAGE_LOAD)
		await page
			.getByRole('tab', { name: /^(History|Historie)\b/ })
			.first()
			.click()
		await expect(entries.first()).toContainText(second, { timeout: 60_000 })
		await expect(entries.filter({ hasText: first })).toHaveCount(1)
	})

	// @e2e case-dashboard-view::cdv-03d-quick-handler-assignment
	test('the handler is changed in place, from the instance users, and stored at once', async ({
		page,
	}) => {
		await openCase(page, caseId)
		await page
			.getByRole('button', {
				name: /(Edit Assignee|Bewerk Behandelaar|Behandelaar bewerken)$/,
			})
			.click()

		const cell = page
			.locator('.cn-object-data-widget__cell')
			.filter({
				has: page.locator('.cn-object-data-widget__label', {
					hasText: /^(Assignee|Behandelaar)$/,
				}),
			})
			.first()
		const search = cell.locator('input[type="search"], input').first()
		await search.fill(HANDLER)
		// The choices come from the Nextcloud users, so the seeded account is one.
		const option = page
			.getByRole('option', { name: new RegExp(HANDLER) })
			.first()
		await expect(option).toBeVisible({ timeout: 30_000 })
		await option.click()
		const confirm = cell.getByRole('button', { name: /^(Save|Opslaan)$/ })
		if (await confirm.count()) {
			await confirm.click()
		}

		await expect(dataValue(page, 'Assignee|Behandelaar')).toContainText(
			HANDLER,
			{ timeout: 30_000 },
		)
		await expect
			.poll(async () => (await showObject(api, 'case', caseId)).assignee, {
				timeout: 30_000,
			})
			.toBe(HANDLER)

		// A reload reads it back from the register.
		await page.reload(PAGE_LOAD)
		await expect(dataValue(page, 'Assignee|Behandelaar')).toContainText(
			HANDLER,
			{ timeout: 60_000 },
		)
	})

	// @e2e case-dashboard-view::cdv-10b-successful-save
	test('an edited title is saved in place, retitles the page and is written to the audit trail', async ({
		page,
	}) => {
		const renamed = `${RUN_PREFIX} Dakkapel Vondelstraat 12a`
		await openCase(page, caseId)
		await page
			.getByRole('button', {
				name: /(Edit Title|Bewerk Titel|Titel bewerken)$/,
			})
			.click()
		const input = page.getByRole('textbox', { name: /^(Title|Titel)$/ })
		await input.fill(renamed)
		await input.press('Enter')

		await expect(dataValue(page, 'Title|Titel')).toHaveText(renamed, {
			timeout: 30_000,
		})
		await expect
			.poll(async () => (await showObject(api, 'case', caseId)).title, {
				timeout: 30_000,
			})
			.toBe(renamed)
		// The save leaves nothing pending.
		await expect(
			page.getByRole('button', { name: /^(Discard|Verwerpen|Annuleren)$/ }),
		).toHaveCount(0)

		await page.reload(PAGE_LOAD)
		await expect(
			page.getByRole('heading', { name: renamed, exact: true }).first(),
		).toBeVisible({ timeout: 60_000 })

		// The write is on the case's history, as an update by the user.
		const sidebar = await openCaseSidebar(page)
		await sidebar.locator('#tab-button-audit').click()
		const rows = sidebar.locator('.cn-audit-entry')
		await expect(rows.first()).toBeVisible({ timeout: 20_000 })
		const update = rows.filter({ hasText: /update/i }).first()
		await expect(update).toBeVisible()
		await expect(update).toContainText('admin')
		caseTitle = renamed
	})

	// CDV-10a as amended 11 Dec 2026: the refusal and the kept title, no inline
	// message (the shared data widget shows none for a refused save). Before the
	// schema's minLength an emptied title was STORED, and the case lost its name.
	// @e2e case-dashboard-view::cdv-10a-validate-required-fields
	test('an emptied title is refused and the stored title stays', async ({
		page,
	}) => {
		await openCase(page, caseId)
		const before = String((await showObject(api, 'case', caseId)).title)
		await page
			.getByRole('button', {
				name: /(Edit Title|Bewerk Titel|Titel bewerken)$/,
			})
			.click()
		const input = page.getByRole('textbox', { name: /^(Title|Titel)$/ })
		const refused = page.waitForResponse(
			(r) => r.request().method() === 'PATCH' && r.url().includes(caseId),
		)
		await input.fill('')
		await input.press('Enter')
		expect((await refused).status()).toBe(400)

		expect(String((await showObject(api, 'case', caseId)).title)).toBe(before)
		await page.reload(PAGE_LOAD)
		await expect(dataValue(page, 'Title|Titel')).toHaveText(before, {
			timeout: 60_000,
		})
	})
})
