/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case page's lifecycle dialog (`case-lifecycle-menu`,
 * CaseLifecycleMenuDialog), drawn and used as the case-management spec says:
 *
 * - its title stays clear of the dialog's close button (REQ-CM-78): the
 *   default small dialog ran "What you can do with this case" under the X;
 * - Finish offers the case type's results in a picker, not a free text field
 *   (REQ-CM-80).
 *
 * Every case is a fresh state machine of this run, so the results the picker
 * offers are exactly the ones seeded here.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { clickHeaderAction, dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let sm: StateMachine
let caseId = ''

const GRANTED = `${RUN_PREFIX} Toegewezen`
const PARTLY = `${RUN_PREFIX} Deels toegewezen`

/**
 * Open the case page and its lifecycle dialog, and wait until the dialog has
 * read the case and drawn its acts.
 *
 * @param page The page.
 * @return The open dialog.
 */
async function openLifecycleDialog(page: Page): Promise<Locator> {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 60_000 })
	await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
	const dialog = page.getByTestId('case-acts-dialog')
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await expect(page.getByTestId('case-acts-loading')).toHaveCount(0, {
		timeout: 30_000,
	})
	await expect(page.getByTestId('case-acts-list')).toBeVisible({ timeout: 30_000 })
	return dialog
}

/**
 * The modal container that holds the dialog (title, close button, footer).
 *
 * @param page The page.
 */
function modal(page: Page): Locator {
	return page.getByRole('dialog', { name: 'What you can do with this case' })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)
	for (const name of [GRANTED, PARTLY]) {
		await createObject(api, token, 'resultType', {
			name,
			caseType: sm.caseTypeId,
			archivalAction: 'blijvend_bewaren',
			archivalPeriod: 'P20Y',
		})
	}
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Levensloop`,
			caseType: sm.caseTypeId,
			status: sm.statusInProgress,
			description: 'Verbouwing woonhuis',
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('the lifecycle dialog on the case page', () => {
	test.setTimeout(180_000)
	test.use({ viewport: { width: 1440, height: 900 } })

	// @e2e case-management::the-title-clears-the-close-button
	test('the dialog title does not run under the close button', async ({
		page,
	}) => {
		await openLifecycleDialog(page)
		const container = modal(page)
		const title = container.getByRole('heading', {
			name: 'What you can do with this case',
		})
		const close = container.getByRole('button', { name: 'Close' }).first()
		await expect(title).toBeVisible()
		await expect(close).toBeVisible()

		const t = await title.boundingBox()
		const c = await close.boundingBox()
		expect(t, 'the title is drawn').not.toBeNull()
		expect(c, 'the close button is drawn').not.toBeNull()
		// The title's text must end left of the close button, or sit wholly
		// above or below it. Measured on the text itself: a block heading
		// spans the full width whatever its words do.
		const textRight = await title.evaluate((el) => {
			const range = document.createRange()
			range.selectNodeContents(el)
			const rects = Array.from(range.getClientRects())
			return Math.max(...rects.map((r) => r.right))
		})
		const overlapsVertically = t!.y < c!.y + c!.height && c!.y < t!.y + t!.height
		if (overlapsVertically) {
			expect(
				textRight,
				'the title ends before the close button starts',
			).toBeLessThanOrEqual(c!.x)
		}
	})

	// @e2e case-management::finish-offers-the-case-types-results
	test("Finish offers the case type's results in a picker, not a free text field", async ({
		page,
	}) => {
		const dialog = await openLifecycleDialog(page)
		await dialog
			.getByTestId('case-acts-list')
			.getByText('Finish', { exact: true })
			.click()

		const fields = dialog.locator('[data-testid^="case-act-fields-"]')
		await expect(fields).toBeVisible({ timeout: 15_000 })
		const picker = fields.getByRole('combobox', { name: /Result/ })
		await expect(picker).toBeVisible()
		await picker.click()
		const options = page.locator('[role="option"]')
		await expect(options.filter({ hasText: GRANTED })).toHaveCount(1, {
			timeout: 15_000,
		})
		await expect(options.filter({ hasText: PARTLY })).toHaveCount(1)
		await page.keyboard.press('Escape')

		// No free text field for the result.
		await expect(fields.getByRole('textbox', { name: /Result/ })).toHaveCount(0)
	})
})
