/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A review case hides Scan result and Visible to by default.
 *
 * The case page's Files tab declares both columns with
 * `hidden: @context.caseType.documentReview.enabled`, so a case whose case type
 * reviews its documents opens without them (the review columns take their
 * place) while keeping both in the Columns menu, and any other case shows
 * them. Each case gets one file through Add files so the table is drawn at
 * all; the admin this suite logs in as never chose columns on these fresh cases.
 *
 * @spec openspec/specs/review-case-columns-hidden/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let reviewCaseId = ''
let plainCaseId = ''

/**
 * Open the case's Files tab and wait for its table.
 *
 * @param page The page.
 * @param id The case.
 */
async function openFiles(page: Page, id: string): Promise<void> {
	await page.goto(`/index.php/apps/dossiq/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await page.getByRole('tab', { name: /^(Files|Bestanden)\b/ }).click()
	const browser = page.getByRole('tabpanel', { name: /^(Files|Bestanden)/ })
	await expect(browser.getByRole('button', { name: /^(Add files|Bestanden toevoegen)$/ })).toBeVisible(PAGE_LOAD)
	// The table is drawn once the case folder holds a file; a fresh case's is empty.
	if (await page.getByTestId('cn-files-browser-row').count() === 0) {
		await browser.locator('input[type="file"]').first().setInputFiles({
			name: `${RUN_PREFIX}-kolommen.pdf`,
			mimeType: 'application/pdf',
			buffer: Buffer.from('%PDF-1.4\n% columns fixture\n%%EOF\n'),
		})
		await expect(page.getByTestId('cn-files-browser-row').first()).toBeVisible(PAGE_LOAD)
	}
	await expect(page.getByTestId('cn-files-browser-header-name')).toBeVisible(PAGE_LOAD)
}

test.describe('Review case hides Scan result and Visible to', () => {
	test.setTimeout(120_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		const reviewing = await createObject(api, token, 'caseType', {
			title: `${RUN_PREFIX} Kolommen beoordeling`,
			identifier: `${RUN_PREFIX.toLowerCase()}-kolommen`,
			description: 'Throwaway case type that reviews its documents.',
			isDraft: false,
			documentReview: { enabled: true },
		})
		reviewCaseId = objectId(await seedCase(api, token, {
			title: `${RUN_PREFIX} Kolommen verzoek`,
			caseType: objectId(reviewing),
		}))

		plainCaseId = objectId(await seedCase(api, token, {
			title: `${RUN_PREFIX} Kolommen gewoon`,
			caseType: (await ensureCaseType(api, token)).id,
		}))
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e review-case-columns-hidden::a-review-case
	test('a review case opens without Scan result and Visible to, both still in Columns', async ({ page }) => {
		await openFiles(page, reviewCaseId)

		await expect(page.getByTestId('cn-files-browser-header-name')).toBeVisible()
		await expect(page.getByTestId('cn-files-browser-header-scanVerdict')).toHaveCount(0)
		await expect(page.getByTestId('cn-files-browser-header-accessExceptionNames')).toHaveCount(0)

		await page.getByTestId('cn-files-browser-columns').getByRole('button').first().click()
		for (const label of ['Scan result', 'Visible to']) {
			const item = page.getByRole('menuitemcheckbox', { name: label })
			await expect(item, `Columns lists ${label}`).toBeVisible()
			await expect(item, `${label} is unticked`).toHaveAttribute('aria-checked', 'false')
		}
	})

	// @e2e review-case-columns-hidden::a-plain-case
	test('a plain case shows Document, Scan result and Visible to', async ({ page }) => {
		await openFiles(page, plainCaseId)

		await expect(page.getByTestId('cn-files-browser-header-name')).toContainText(/Document/)
		await expect(page.getByTestId('cn-files-browser-header-scanVerdict')).toContainText(/Scan result/)
		await expect(page.getByTestId('cn-files-browser-header-accessExceptionNames')).toContainText(/Visible to/)
	})
})
