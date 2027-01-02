/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * "View as flow" on a case type's Phases and tasks tab opens the workflow
 * canvas of that case type (case-types "The canvas is one click away").
 *
 * The reader starts on the case type page, not on the flow address: the
 * Phases and tasks card's actions menu carries View as flow, and following it
 * lands on /settings/case-types/{id}/flow with that case type's title, its
 * active version and its statuses drawn on the canvas.
 *
 * The tab lives in the simple menu structure, which the spec pins and puts
 * back afterwards. The run case type and its workflow are removed afterwards.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let structureBefore: 'full' | 'simple' = 'simple'
let machine: Awaited<ReturnType<typeof seedStateMachine>>

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(240_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	structureBefore = await pinMenuStructure(api, token, 'simple')
	machine = await seedStateMachine(api, token)
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	await saveMenuStructure(api, token, structureBefore)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

// @e2e case-types::the-canvas-is-one-click-away
test("View as flow on the Phases and tasks tab opens that case type's canvas", async ({
	page,
}) => {
	test.setTimeout(150_000)
	await page.goto(
		`/apps/dossiq/settings/case-types/${machine.caseTypeId}`,
		PAGE_LOAD,
	)
	await dismissSupportDialog(page)

	// The tab sits in the tab row, or in its More menu at a narrow width.
	await expect(page.getByRole('tab').first()).toBeVisible({ timeout: 30_000 })
	const tab = page.getByRole('tab', {
		name: /^(Phases and tasks|Fasen en taken)\b/,
	})
	if ((await tab.count()) > 0) {
		await tab.first().click()
	} else {
		await page
			.getByRole('tab', { name: /^\s*(More|Meer)\s*$/ })
			.first()
			.click()
		await page
			.getByRole('menuitem', { name: /^(Phases and tasks|Fasen en taken)\b/ })
			.click()
	}

	const card = page
		.locator('.cn-widget-wrapper')
		.filter({
			has: page.locator('.cn-widget-wrapper__title', {
				hasText: /^\s*(Phases and tasks|Fasen en taken)\s*$/,
			}),
		})
		.first()
	await expect(card).toBeVisible({ timeout: 30_000 })
	await expect(page).not.toHaveURL(/\/flow$/)

	// One click on the card's View as flow, in the card's own action row.
	const viewAsFlow = card
		.locator('button, a, [role=button]')
		.filter({ hasText: /^\s*(View as flow|Bekijk als flow)\s*$/ })
	await expect(viewAsFlow).toHaveCount(1)
	await viewAsFlow.click()

	await expect(page).toHaveURL(
		new RegExp(`/settings/case-types/${machine.caseTypeId}/flow$`),
		{ timeout: 30_000 },
	)
	await expect(page.getByTestId('workflow-flow-title')).toHaveText(
		machine.caseTypeTitle,
		{ timeout: 30_000 },
	)
	await expect(page.getByTestId('workflow-flow-state')).toHaveText(
		/^\s*(Active|Actief)\s*$/,
	)
	for (const status of ['Ontvangen', 'In behandeling', 'Afgehandeld']) {
		await expect(
			page.getByRole('button', { name: new RegExp(`^Status: .*${status}$`) }),
		).toBeVisible({ timeout: 30_000 })
	}
})
