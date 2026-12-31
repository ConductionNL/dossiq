/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The page /settings/case-types/:id/flow, loaded directly in a fresh tab,
 * draws the case type's published workflow and never "No workflow defined"
 * (case-types "The case type flow page loads its workflow when opened
 * directly", scenario "Opening the flow page directly").
 *
 * A run case type with an active, published workflow template (the state
 * machine fixture). The browser goes straight to its flow address: no visit
 * to the case type page first, so the object stores register during this
 * load. An init script watches the document from the first paint and records
 * if the empty-state sentence is ever drawn, so a flash of it before the
 * stores are up fails the test too. The page then shows the case type's
 * title, the active version and the statuses of the case type on the canvas.
 *
 * The case type, its statuses and workflow carry the run prefix and are
 * removed afterwards.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

let api: APIRequestContext
let token = ''
let machine: Awaited<ReturnType<typeof seedStateMachine>>

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(240_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	machine = await seedStateMachine(api, token)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

// @e2e case-types::opening-the-flow-page-directly
test('a direct load draws the published workflow, never "No workflow defined"', async ({
	page,
}) => {
	test.setTimeout(120_000)
	await page.addInitScript(() => {
		const seen = { empty: false }
		;(window as unknown as { __flowSeen: typeof seen }).__flowSeen = seen
		const check = (): void => {
			const text = document.body?.innerText ?? ''
			if (
				/No workflow defined for this case type yet|Nog geen workflow gedefinieerd/.test(
					text,
				)
			) {
				seen.empty = true
			}
		}
		new MutationObserver(check).observe(document, {
			childList: true,
			subtree: true,
			characterData: true,
		})
	})

	await page.goto(
		`/apps/dossiq/settings/case-types/${machine.caseTypeId}/flow`,
		PAGE_LOAD,
	)
	await dismissSupportDialog(page)

	await expect(page.getByTestId('workflow-flow-title')).toHaveText(
		machine.caseTypeTitle,
		{ timeout: 30_000 },
	)
	await expect(page.getByTestId('workflow-flow-state')).toHaveText(
		/^\s*(Active|Actief)\s*$/,
	)
	await expect(
		page.getByRole('option', {
			name: /^v1 \((active|actief)\)$/,
			selected: true,
		}),
	).toHaveCount(1)

	// The canvas draws the case type's statuses.
	for (const status of ['Ontvangen', 'In behandeling', 'Afgehandeld']) {
		await expect(
			page.getByRole('button', { name: new RegExp(`^Status: .*${status}$`) }),
		).toBeVisible({ timeout: 30_000 })
	}

	await expect(
		page.getByText('No workflow defined for this case type yet.'),
	).toHaveCount(0)
	const sawEmpty = await page.evaluate(
		() =>
			(window as unknown as { __flowSeen: { empty: boolean } }).__flowSeen
				.empty,
	)
	expect(
		sawEmpty,
		'the empty state was never drawn, not even before the stores were up',
	).toBe(false)
})
