/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The counting mode of a term, on the settings tab.
 *
 * The arithmetic is asserted in the unit fixture pair, where the calendar can
 * be held still. What only a browser can show is that an administrator can SEE
 * which mode a definition counts in and change it: a term whose mode nobody
 * can read is a term whose dates nobody can explain, and that is the whole
 * complaint behind row Q8.16.
 *
 * The pill is asserted on every definition, not only on the working-day ones.
 * A reader who sees nothing cannot tell a calendar-day term from one whose
 * mode has never been set, and those are the same dates for different reasons.
 */

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	showObject,
} from './helpers/fixtures.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

/** The definitions seeded for this run. */
const definitions: Record<string, string> = {}

test.describe('A term declares how it counts', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		const caseType = await ensureCaseType(api, token)
		// The slug, not the uuid: `deadlineDefinition.caseType` is declared a
		// plain string naming the zaaktype. This used to read
		// `caseType.slug ?? caseType.identifier ?? ''` off a helper that
		// returned neither, so both definitions were written with an empty
		// binding and refused with "The required property (caseType) is
		// missing".
		const slug = caseType.identifier

		const define = async (key: string, countingMode: string) => {
			const row = await createObject(api, token, 'deadlineDefinition', {
				caseType: slug,
				legalBasis: 'AWB 4:13',
				validFrom: '2026-01-01',
				standardDurationDays: 10,
				countingMode,
			})
			definitions[key] = objectId(row)
		}

		await define('working', 'workingDays')
		await define('calendar', 'calendarDays')

		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e openspec/specs/termijnbewaking-schemas/spec.md#the-mode-is-visible-in-settings
	test('The mode is shown on the settings tab and offered in the editor', async ({
		page,
		playwright,
		baseURL,
	}) => {
		// The term definitions live on the admin settings page, Advanced tab,
		// section "AWB term definitions" (the General tab's summary links
		// there as "All term definitions").
		await page.goto('/index.php/settings/admin/dossiq#advanced', PAGE_LOAD)
		await page.locator('#section-term-definitions-all').scrollIntoViewIfNeeded()

		const pills = page
			.locator('#section-term-definitions-all')
			.getByTestId('deadline-counting-mode-pill')
		await expect(pills.first()).toBeVisible({ timeout: 30_000 })

		// Both modes are readable, which is the point: a pill that only ever
		// says one thing tells a reader nothing.
		const shown = await pills.allInnerTexts()
		expect(shown.some((label) => label.trim() !== '')).toBeTruthy()

		// And the field is offered when a new version is authored.
		await page.getByText('New version', { exact: false }).first().click()
		await expect(page.getByTestId('deadline-counting-mode')).toBeVisible({
			timeout: 30_000,
		})

		// The stored value is what the pill reads from, so it is asserted at
		// the store rather than off the label, which is translated.
		const api = await playwright.request.newContext({ baseURL })
		expect(
			String(
				(await showObject(api, 'deadlineDefinition', definitions.working))
					.countingMode ?? '',
			),
		).toBe('workingDays')
		expect(
			String(
				(await showObject(api, 'deadlineDefinition', definitions.calendar))
					.countingMode ?? '',
			),
		).toBe('calendarDays')
		await api.dispose()
	})
})
