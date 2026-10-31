/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Advice from the decision table on the case: a case whose case type names a
 * stored decision table offers the action, asks the table for a
 * recommendation, and stores the handler's choice on the case. A case type
 * without a table offers no action.
 *
 * The test case type is its own throwaway row pointing at the
 * dossiq.lhs-intervention table the lhs-intervention package seeds, so the
 * shared case types stay as they are.
 *
 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import {
	clickHeaderAction,
	dismissSupportDialog,
	openHeaderActionsMenu,
	PAGE_LOAD,
} from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`

let api: APIRequestContext
let token: string

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

/**
 * A case of a throwaway case type, with or without an advice decision table.
 *
 * @param label A word for the titles.
 * @param table The decision table key, or '' for none.
 * @return The case id.
 */
async function caseOfType(label: string, table: string): Promise<string> {
	const caseType = await createObject(api, token, 'caseType', {
		title: `${RUN_PREFIX} advice ${label}`,
		identifier: `${RUN_PREFIX.toLowerCase()}-advice-${label.toLowerCase()}`,
		isDraft: false,
		...(table === '' ? {} : { adviceDecisionTable: table }),
	})
	return objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} advice ${label}`,
			caseType: objectId(caseType),
		}),
	)
}

/**
 * Open the advice dialog on a case and ask for advice for behaviour B, consequence 3.
 *
 * @param page The page.
 * @param caseId The case.
 */
async function askForAdvice(page: any, caseId: string) {
	await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await clickHeaderAction(page, 'cn-action-advice-from-decision-table')

	const dialog = page.getByTestId('decision-table-advice-dialog')
	await expect(dialog).toBeVisible()
	for (const [input, value] of [
		['behaviour', 'B'],
		['consequence', '3'],
	]) {
		await dialog.getByTestId(`decision-table-advice-input-${input}`).click()
		await page.getByRole('option', { name: value, exact: true }).click()
	}
	await dialog.getByTestId('decision-table-advice-ask').click()
	await expect(
		dialog.getByTestId('decision-table-advice-recommendation'),
	).toBeVisible()

	return dialog
}

test.describe('advice from the decision table', () => {
	test('the handler accepts the recommended outcome', async ({ page }) => {
		const caseId = await caseOfType('Accept', 'dossiq.lhs-intervention')
		const dialog = await askForAdvice(page, caseId)

		await dialog.getByTestId('decision-table-advice-save').click()
		await expect(dialog.getByTestId('decision-table-advice-done')).toBeVisible()

		const stored = await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/decisionTableAdvice?case=${caseId}`,
		)
		const rows = (await stored.json()).results ?? []
		expect(rows).toHaveLength(1)
		expect(rows[0].outcome).toBe(rows[0].recommendation)
	})

	test('another outcome needs a reason', async ({ page }) => {
		const caseId = await caseOfType('Override', 'dossiq.lhs-intervention')
		const dialog = await askForAdvice(page, caseId)
		const recommended = await dialog
			.getByTestId('decision-table-advice-recommendation')
			.textContent()

		await dialog.getByTestId('decision-table-advice-outcome').click()
		await page
			.getByRole('option')
			.filter({ hasNotText: String(recommended).split(': ').pop() ?? '' })
			.first()
			.click()
		await dialog.getByTestId('decision-table-advice-save').click()

		await expect(
			dialog.getByTestId('decision-table-advice-error'),
		).toContainText(
			/Give a reason for choosing another outcome|Geef een reden voor de afwijking/,
		)
	})

	test('a case type without a decision table shows no action', async ({
		page,
	}) => {
		const caseId = await caseOfType('None', '')
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await openHeaderActionsMenu(page)

		await expect(
			page.getByTestId('cn-action-advice-from-decision-table'),
		).toHaveCount(0)
	})
})
