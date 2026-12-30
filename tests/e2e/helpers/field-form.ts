/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case type's field form, as the manifest declares it.
 *
 * The Fields tab of a case type is the `case-type-fields-editor` object-list
 * widget. Its Add button opens the library's CnFormDialog over the
 * `propertyDefinition` schema, with the fields and overrides the manifest
 * lists. Every field renders inside `[data-cn-field="<key>"]`, which is the
 * one handle that survives a label change or a translation.
 */

import type { Locator, Page } from '@playwright/test'

import { expect } from '@playwright/test'
import { openCaseTypeTab } from './nav.ts'

/**
 * Open the Fields tab of a case type and return the field list on it.
 *
 * @param page  The Playwright page.
 * @param title The case type's title.
 * @return The Fields card.
 */
export async function openFieldsTab(page: Page, title: string): Promise<Locator> {
	await openCaseTypeTab(page, title, /^(Fields|Velden)/)
	// The card, not the list inside it: the Add field button sits in the
	// card's header, beside the list rather than in it.
	const panel = page.locator('.cn-widget-wrapper').filter({
		has: page.getByRole('button', { name: /^(Add field|Veld toevoegen)$/ }),
	})
	await expect(panel.last()).toBeVisible({ timeout: 30_000 })
	return panel.last()
}

/**
 * Open the Add field form from the Fields tab.
 *
 * @param page  The Playwright page.
 * @param panel The field list widget.
 * @return The open form dialog.
 */
export async function openAddField(page: Page, panel: Locator): Promise<Locator> {
	await panel
		.getByRole('button', { name: /^(Add field|Veld toevoegen)$/ })
		.first()
		.click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-cn-field="name"]') })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	return dialog
}

/**
 * One field of the form, by its schema key.
 *
 * @param dialog The form dialog.
 * @param key    The property key.
 * @return The field's container.
 */
export function field(dialog: Locator, key: string): Locator {
	return dialog.locator(`[data-cn-field="${key}"]`)
}

/**
 * Pick an option in a select field.
 *
 * By TEXT, not accessible name: NcSelect splits a long label into two spans
 * for the ellipsis and the accessible name joins them with a space.
 *
 * @param page   The Playwright page.
 * @param dialog The form dialog.
 * @param key    The property key.
 * @param option The option's text.
 */
export async function pick(
	page: Page,
	dialog: Locator,
	key: string,
	option: RegExp,
): Promise<void> {
	await field(dialog, key).getByRole('combobox').click()
	// An option may carry its group before the value ("composite · array",
	// as the property type picker draws OpenRegister's vocabulary), or an
	// empty group as leading space (" markdown", the format picker). An
	// anchored pattern then matches the value after either.
	const body = option.source.replace(/^\^/, '').replace(/\$$/, '')
	const grouped = new RegExp(`(?:^\\s*|·\\s*)(?:${body})\\s*$`, option.flags)
	// Visible only: a picker closed earlier in the same form keeps its options
	// in the DOM, and the first match can be one of those.
	await page
		.getByRole('option')
		.filter({ hasText: grouped, visible: true })
		.first()
		.click()
}

/**
 * Open a folded section of the form (for example "More options").
 *
 * @param dialog  The form dialog.
 * @param section The section heading.
 */
export async function unfold(dialog: Locator, section: RegExp): Promise<void> {
	// The form can fold several groups under the same heading (each field
	// group has its own "More options"); open every one that is folded, so
	// the field the caller wants is shown whichever group holds it.
	const toggles = dialog
		.getByTestId('cn-form-dialog-section-toggle')
		.filter({ hasText: section })
	const count = await toggles.count()
	for (let i = 0; i < count; i++) {
		const toggle = toggles.nth(i)
		if ((await toggle.getAttribute('aria-expanded')) === 'false') {
			await toggle.click()
		}
	}
}

/**
 * Turn the Choice list switch on.
 *
 * @param dialog The form dialog.
 */
export async function choiceListOn(dialog: Locator): Promise<void> {
	await field(dialog, 'choiceList')
		.getByText(/^(Choice list|Keuzelijst)/)
		.click()
	await expect(field(dialog, 'enumValues')).toBeVisible()
}

/**
 * Fill the choices, one per line. The textarea commits on change, so the
 * field is left with Tab.
 *
 * @param dialog The form dialog.
 * @param lines  The choices.
 */
export async function fillChoices(dialog: Locator, lines: string[]): Promise<void> {
	const box = dialog.getByTestId('cn-form-lines-enumValues')
	await box.fill(lines.join('\n'))
	await box.press('Tab')
}

/**
 * Submit the create form and wait for the result phase to report success.
 *
 * @param dialog The form dialog.
 */
export async function create(dialog: Locator): Promise<void> {
	await dialog.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
	const result = dialog.locator('[data-testid-phase="result"]')
	await expect(result).toBeVisible({ timeout: 30_000 })
	await expect(
		result.locator('.notecard--error'),
		'the server refused the field',
	).toHaveCount(0)
	await expect(result.locator('.notecard--success')).toBeVisible()
}
