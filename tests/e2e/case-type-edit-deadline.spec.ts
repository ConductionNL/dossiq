/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Changing a case type's processing deadline from its page (case-types
 * CT-01b, CT-05a, CT-05c). The Edit dialog draws the stored ISO 8601 duration
 * as a number and a unit ("56" "days"), stores what is typed back as a
 * duration, and a case that already runs keeps the deadline it was given.
 *
 * 🔴 THE EXISTING CASE IS READ BACK, not assumed: CT-01b's second THEN is that
 * the change does not reach running cases, and a listener recomputing every
 * case's planned end on a type save would pass every other assertion here.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	showObject,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let seq = 0

/**
 * A case type with a received and a closing status.
 *
 * @param label  What the title ends in.
 * @param fields Extra fields to store.
 * @return Its id and title.
 */
async function seedType(
	label: string,
	fields: Record<string, unknown>,
): Promise<{ id: string; title: string }> {
	seq += 1
	const title = `${RUN_PREFIX} ${label}`
	const row = await createObject(api, token, 'caseType', {
		title,
		identifier: `${RUN_PREFIX.toLowerCase()}-term-${seq}`,
		isDraft: false,
		...fields,
	})
	const id = trackCreatedObject('caseType', objectId(row))
	let first = ''
	for (const [index, name] of ['Ontvangen', 'Afgehandeld'].entries()) {
		const made = await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} ${name}`,
			caseType: id,
			order: index + 1,
			isFinal: index === 1,
		})
		const statusId = trackCreatedObject('statusType', objectId(made))
		first = first === '' ? statusId : first
	}
	await updateObject(api, token, 'caseType', id, { initialStatus: first })

	return { id, title }
}

/**
 * Open a case type's Edit dialog.
 *
 * @param page The Playwright page.
 * @param id   The case type id.
 * @return The dialog.
 */
async function openEdit(page: Page, id: string) {
	await page.goto(`/apps/dossiq/settings/case-types/${id}`, { timeout: 60_000 })
	await dismissSupportDialog(page)
	await page
		.getByRole('button', { name: /^\s*(Edit|Bewerken)\s*$/ })
		.first()
		.click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-cn-field="processingDeadline"]') })
	await expect(dialog).toBeVisible({ timeout: 20_000 })

	return dialog
}

test.describe("A case type's processing deadline, edited on its page", () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::ct-05a-set-processing-deadline
	// @e2e case-types::ct-01b-update-a-case-type
	test('P56D reads as 56 days; changing it to 42 stores P42D and a running case keeps its deadline', async ({
		page,
	}) => {
		const type = await seedType('Omgevingsvergunning', {
			processingDeadline: 'P56D',
		})
		const running = await seedCase(api, token, {
			title: `${RUN_PREFIX} Lopende zaak`,
			caseType: type.id,
		})
		const before = await showObject(api, 'case', objectId(running))
		expect(
			before.plannedEndDate,
			'the running case was given a deadline',
		).toBeTruthy()

		const dialog = await openEdit(page, type.id)
		const field = dialog.locator('[data-cn-field="processingDeadline"]')
		// CT-05a: stored as an ISO 8601 duration, shown as 56 days.
		await expect(field.locator('input[type="number"]')).toHaveValue('56')
		await expect(field.locator('.vs__selected')).toHaveText(
			/^\s*(days|dagen)\s*$/,
		)

		await field.locator('input[type="number"]').fill('42')
		await dialog.getByRole('button', { name: /^\s*(Save|Opslaan)\s*$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(
				async () =>
					(await showObject(api, 'caseType', type.id)).processingDeadline,
				{ timeout: 30_000 },
			)
			.toBe('P42D')
		// Only new cases use the new term.
		const after = await showObject(api, 'case', objectId(running))
		expect(after.plannedEndDate).toBe(before.plannedEndDate)

		// The dialog reads the stored value back as 42 days.
		const again = await openEdit(page, type.id)
		await expect(
			again.locator(
				'[data-cn-field="processingDeadline"] input[type="number"]',
			),
		).toHaveValue('42')
	})

	// The deadline is a number and a unit (days, weeks, months), never free
	// text, and the unit chosen is what ends up in the stored ISO 8601 duration.
	// @e2e openspec/specs/admin-settings/spec.md#scenario-processing-deadline-format-validation-on-the-general-tab
	test('the deadline takes a number and a unit, and 8 weeks is stored as P8W', async ({
		page,
	}) => {
		const type = await seedType('Weekstermijn', { processingDeadline: 'P56D' })
		const dialog = await openEdit(page, type.id)
		const field = dialog.locator('[data-cn-field="processingDeadline"]')
		await expect(
			field.locator('input[type="text"]:not(.vs__search)'),
		).toHaveCount(0)

		await field.locator('.vs__dropdown-toggle').click()
		const options = page.getByRole('option')
		await expect(
			options.filter({ hasText: /^\s*(days|dagen)\s*$/ }),
		).toHaveCount(1)
		await expect(
			options.filter({ hasText: /^\s*(months|maanden)\s*$/ }),
		).toHaveCount(1)
		await options.filter({ hasText: /^\s*(weeks|weken)\s*$/ }).click()
		await field.locator('input[type="number"]').fill('8')
		await dialog.getByRole('button', { name: /^\s*(Save|Opslaan)\s*$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(
				async () =>
					(await showObject(api, 'caseType', type.id)).processingDeadline,
				{ timeout: 30_000 },
			)
			.toBe('P8W')
	})

	// @e2e case-types::ct-05c-service-target-optional
	test('a service target is stored apart from the processing deadline', async ({
		page,
	}) => {
		const type = await seedType('Servicenorm', { processingDeadline: 'P56D' })
		const dialog = await openEdit(page, type.id)
		const target = dialog.locator('[data-cn-field="serviceTarget"]')
		await expect(target.locator('input[type="number"]')).toHaveValue('')

		await target.locator('input[type="number"]').fill('42')
		await expect(target.locator('.vs__selected')).toHaveText(
			/^\s*(days|dagen)\s*$/,
		)
		await dialog.getByRole('button', { name: /^\s*(Save|Opslaan)\s*$/ }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(
				async () => {
					const row = await showObject(api, 'caseType', type.id)
					return `${row.processingDeadline}|${row.serviceTarget}`
				},
				{ timeout: 30_000 },
			)
			.toBe('P56D|P42D')
	})
})
