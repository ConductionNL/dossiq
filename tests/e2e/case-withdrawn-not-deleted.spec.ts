/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CM-90 on the case page: a case is never deleted, it is withdrawn or
 * closed. A handler with a case started by mistake opens the one lifecycle
 * menu and finds Withdraw (abort) and Close (finish) there, and no delete,
 * neither in that menu nor in the page's header Actions. Withdrawing it ends
 * the case with the abort act and the reason given, and the case is still in
 * the register afterwards.
 *
 * The 403 a delete request gets (cases_are_archival) is an API check and
 * lives in case-delete-guard.spec.ts; this file is the browser half.
 */

import type { APIRequestContext } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
} from './helpers/fixtures.ts'
import {
	caseActOption,
	caseActReason,
	clickHeaderAction,
	dismissSupportDialog,
	openHeaderActionsMenu,
	PAGE_LOAD,
} from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let sm: StateMachine

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CM-90: a case started by mistake is withdrawn, never deleted', () => {
	test.setTimeout(240_000)

	/**
	 * A case is never deleted, so there is nothing to keep a bin of: no menu
	 * entry leads to deleted cases and no page the handler walks through asks
	 * for them. The sidebar is read from the DOM (collapsed groups included,
	 * they are present but hidden), and every request the Cases list and a
	 * case page make is watched for the old `/api/cases/deleted` read.
	 */
	// @e2e case-management::there-is-no-deleted-cases-page
	test('no menu entry leads to deleted cases and no page reads them', async ({
		page,
	}) => {
		const deletedReads: string[] = []
		page.on('request', (req) => {
			if (/\/api\/cases\/deleted\b/.test(req.url())) {
				deletedReads.push(req.url())
			}
		})
		const caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} geen prullenbak`,
				caseType: sm.caseTypeId,
			}),
		)

		await page.goto(`/apps/${REGISTER}/cases`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const nav = page.locator('[id^="app-navigation"]').first()
		await expect(nav.locator('a').first()).toBeAttached(PAGE_LOAD)
		const links = await nav.locator('a').evaluateAll((anchors) =>
			anchors.map((a) => ({
				href: a.getAttribute('href') ?? '',
				label: (a.textContent ?? '').trim(),
			})),
		)
		// A control: the menu was read, and it does lead to the cases.
		expect(
			links.some((l) => /\/cases\b/.test(l.href)),
			JSON.stringify(links),
		).toBe(true)
		for (const link of links) {
			expect(link.href, `menu entry "${link.label}"`).not.toMatch(
				/deleted|trash|bin\b/i,
			)
			expect(link.label).not.toMatch(/deleted|verwijderd|prullenbak/i)
		}

		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(
			page.getByText(`${RUN_PREFIX} geen prullenbak`).first(),
		).toBeVisible(PAGE_LOAD)
		expect(deletedReads, 'no page asks for deleted cases').toEqual([])
	})

	// @e2e case-management::a-case-started-by-mistake-is-withdrawn
	test('the lifecycle menu offers withdraw and close and no delete; withdrawing ends the case and keeps it', async ({
		page,
	}) => {
		const id = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Per abuis gestart`,
				caseType: sm.caseTypeId,
				assignee: 'admin',
				description: 'De aanvrager wil deze zaak niet meer.',
			}),
		)

		await page.goto(`/index.php/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})

		// The header Actions menu holds the lifecycle entry and no delete.
		await openHeaderActionsMenu(page)
		await expect(page.getByTestId('cn-action-case-lifecycle-menu')).toBeVisible()
		const headerItems = page
			.locator('.action-item__popper, [role="menu"]')
			.last()
		await expect(headerItems).toBeVisible()
		await expect(
			headerItems.getByText(/^\s*(Delete|Verwijderen)\b/i),
		).toHaveCount(0)
		await expect(
			page.locator('[data-testid*="delete" i]').filter({ visible: true }),
		).toHaveCount(0)

		// The lifecycle menu offers both ways to end it, enabled, and no delete.
		await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
		const list = page.getByTestId('case-acts-list')
		await expect(list).toBeVisible({ timeout: 25_000 })
		await expect(caseActOption(page, 'abort')).toBeEnabled()
		await expect(caseActOption(page, 'finish')).toHaveCount(1)
		await expect(caseActOption(page, 'delete')).toHaveCount(0)
		await expect(list.getByText(/\b(Delete|Verwijder)/i)).toHaveCount(0)

		// Withdraw it with a reason.
		const reason = `${RUN_PREFIX} aanvrager trekt aanvraag in`
		await caseActReason(page, 'abort').click()
		const dialog = page.getByTestId('case-acts-dialog')
		await dialog.getByTestId('case-act-reason-input').fill(reason)
		await page.getByTestId('case-acts-confirm').click()
		await expect(dialog).toHaveCount(0, { timeout: 25_000 })

		// The case is ended by the abort act and is still in the register.
		await expect
			.poll(async () => (await showObject(api, 'case', id)).endingAct, {
				timeout: 30_000,
			})
			.toBe('abort')
		const stored = await showObject(api, 'case', id)
		expect(objectId(stored)).toBe(id)
		expect(String(stored.endDate ?? '')).not.toBe('')

		// After a reload the page still opens the case.
		await page.reload(PAGE_LOAD)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			page.getByText(`${RUN_PREFIX} Per abuis gestart`).first(),
		).toBeVisible()
	})
})
