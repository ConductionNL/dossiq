/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * dossiq's dialogs on the nextcloud-vue dialog shell (CnDialog): one form
 * dialog and one confirm dialog, both on the VTH tab's supervision plan card
 * (board DqVthSettings, card Toezichtplan). The shell draws the title in its
 * own header with the close button on that line, labels the dialog by the
 * title alone, and puts Cancel before the primary at the end of the footer.
 * A destructive confirm opens with Cancel focused and the danger fill on its
 * primary.
 *
 * The plan is made for a year far ahead through the form itself, so no
 * example set's plan answers for it, and is removed afterwards.
 *
 * @spec openspec/specs/vth-module/spec.md#requirement-the-supervision-plan-has-a-page-of-its-own
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	deleteObject,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
} from './helpers/fixtures.ts'
import { openAdminTab } from './helpers/nav.ts'

const YEAR = 2047
const PLAN_TITLE = `Dialog shell plan ${YEAR}`
const CATEGORY = 'Dialog shell category'

/**
 * The open dialog, waited for.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openDialog(page: Page): Promise<Locator> {
	const dialog = page.getByRole('dialog').last()
	await expect(dialog).toBeVisible({ timeout: 20_000 })
	return dialog
}

/**
 * Assert the shell's header and footer on an open dialog.
 *
 * @param dialog The dialog.
 * @param title  The title the dialog shows.
 * @return Resolves once checked.
 */
async function expectShell(dialog: Locator, title: string): Promise<void> {
	const heading = dialog.getByTestId('cn-dialog-title')
	await expect(heading).toHaveText(title)
	// Labelled by the title alone (no kicker or close label in its name).
	await expect(dialog).toHaveAccessibleName(title)
	// One header: the shell's, nothing the app hand-rolled beside it.
	await expect(dialog.getByTestId('cn-dialog-header')).toHaveCount(1)

	// The close button sits on the title's line, after it.
	const close = dialog.locator('.cn-dialog-header__close')
	const titleBox = await heading.boundingBox()
	const closeBox = await close.boundingBox()
	expect(titleBox && closeBox).toBeTruthy()
	const titleMiddle = titleBox!.y + titleBox!.height / 2
	expect(closeBox!.y).toBeLessThan(titleMiddle)
	expect(closeBox!.y + closeBox!.height).toBeGreaterThan(titleMiddle)
	expect(closeBox!.x).toBeGreaterThan(titleBox!.x + titleBox!.width)
}

/**
 * The footer's buttons in reading order, by label.
 *
 * @param dialog The dialog.
 * @return The last two labels: the secondary and the primary.
 */
async function footerEnd(dialog: Locator): Promise<string[]> {
	const labels = await dialog.locator('.dialog__actions button').allInnerTexts()
	return labels
		.map((label) => label.trim())
		.filter((label) => label !== '')
		.slice(-2)
}

test.describe('dialog shell: a form dialog and a confirm dialog in dossiq', () => {
	let token = ''

	test.beforeAll(async ({ request }) => {
		token = await getRequestToken(request)
		// The supervision plan card lives on the VTH package's admin tab.
		const res = await request.post(
			`/index.php/apps/${REGISTER}/api/packages/vth/install`,
			{ headers: { requesttoken: token } },
		)
		expect([200, 201, 409]).toContain(res.status())
	})

	test.afterAll(async ({ request }) => {
		for (const schema of ['supervisionPlanCategory', 'supervisionPlan']) {
			const rows = await listObjects(request, schema, {
				_search: schema === 'supervisionPlan' ? PLAN_TITLE : CATEGORY,
			}).catch(() => [])
			for (const row of rows as any[]) {
				if (row.title === PLAN_TITLE || row.name === CATEGORY) {
					await deleteObject(request, token, schema, objectId(row)).catch(
						() => {},
					)
				}
			}
		}
	})

	test('the form dialog and the destructive confirm are drawn by the shell', async ({
		page,
	}) => {
		await openAdminTab(page, /^VTH/)
		const card = page.getByTestId('plan-categories-settings')
		await card.scrollIntoViewIfNeeded()
		await expect(card).toBeVisible({ timeout: 30_000 })

		// Form dialog: a new annual plan.
		await card.getByRole('button', { name: 'New annual plan' }).click()
		let dialog = await openDialog(page)
		await expectShell(dialog, 'New annual plan')
		expect(await footerEnd(dialog)).toEqual(['Cancel', 'Create'])
		await dialog.getByLabel('Title').first().fill(PLAN_TITLE)
		await dialog.getByLabel('Year').first().fill(String(YEAR))
		await dialog.getByLabel('Capacity (hours)').first().fill('120')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })
		await expect(card.getByText('120 hours')).toBeVisible({ timeout: 20_000 })

		// A category to delete.
		await card.getByRole('button', { name: 'Add category' }).click()
		dialog = await openDialog(page)
		await expectShell(dialog, 'Add category')
		await dialog.getByLabel('Name').first().fill(CATEGORY)
		await dialog.getByLabel('Planned inspections').first().fill('3')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })
		const row = card.getByRole('row').filter({ hasText: CATEGORY })
		await expect(row).toBeVisible({ timeout: 20_000 })

		// Confirm dialog: the destructive delete.
		await row
			.getByRole('button', { name: /Actions|More/ })
			.first()
			.click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		dialog = await openDialog(page)
		await expectShell(dialog, 'Delete category')
		await expect(dialog).toContainText(
			`Delete category “${CATEGORY}” from this plan?`,
		)
		expect(await footerEnd(dialog)).toEqual(['Cancel', 'Delete'])
		await expect(dialog.getByTestId('cn-confirm-dialog-cancel')).toBeFocused()
		await expect(dialog.getByTestId('cn-confirm-dialog-confirm')).toHaveClass(
			/button-vue--(error|danger)/,
		)
		await dialog.getByTestId('cn-confirm-dialog-confirm').click()
		await expect(row).toHaveCount(0, { timeout: 20_000 })
	})
})
