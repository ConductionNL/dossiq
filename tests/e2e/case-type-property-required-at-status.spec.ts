/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CT-09 (CT-09d): a property the case type requires from a status blocks
 * the move into that status while the case has not filled it in.
 *
 * The property definition names the case field `description` and sets
 * `requiredAtStatus` to the last status. Publishing the case type folds that
 * into the lifecycle (CaseStateFieldRuleProjector), so the case page's
 * Timeline ("Case progress") draws that stage disabled and blocked with the
 * missing field named under it, and clicking it leaves the case where it was.
 * Once the field is filled in, the same stage is offered again.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

// 'Core case data' in the full structure profile, 'Case details' in the
// simple profile a fresh instance starts with (tests/e2e/helpers/case-panels.ts).
const CASE_DATA_CARD = /^(Core case data|Case details)$/

let api: APIRequestContext
let token = ''
let sm: StateMachine

/**
 * Open a case page and wait for its core data.
 *
 * @param page The page.
 * @param id   The case.
 */
async function openCase(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/dossiq/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByText(CASE_DATA_CARD).first()).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * The stages of the case's Timeline, in order.
 *
 * @param page The page.
 */
function stages(page: Page): Locator {
	return page.getByRole('list', { name: 'Case progress' }).getByRole('listitem')
}

/**
 * A case of the seeded type, moved into the middle status over the API.
 *
 * @param title       The case title.
 * @param description The case description ('' for none).
 */
async function caseInProgress(title: string, description: string): Promise<string> {
	const c = await seedCase(api, token, {
		title,
		caseType: sm.caseTypeId,
		description,
	})
	const id = objectId(c)
	const received = await showObject(api, 'case', id)
	const moved = await api.put(
		`/index.php/apps/openregister/api/objects/dossiq/case/${id}`,
		{
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { ...received, status: sm.statusInProgress },
		},
	)
	expect(
		moved.ok(),
		`received -> in progress: ${moved.status()} ${await moved.text()}`,
	).toBeTruthy()
	return id
}

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(180_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)

	await createObject(api, token, 'propertyDefinition', {
		name: 'description',
		caseType: sm.caseTypeId,
		propertyType: 'string',
		requiredAtStatus: sm.statusDone,
	})

	// What publishing asks of every case type (PublicationChecks::REQUIRED_FIELDS),
	// as in case-types-declare-field-rules.spec.ts.
	await updateObject(api, token, 'caseType', sm.caseTypeId, {
		purpose: 'Een vergunning beoordelen.',
		trigger: 'Aanvraag van een inwoner.',
		subject: 'Vergunning',
		processingDeadline: 'P56D',
		origin: 'aanvragen',
		confidentiality: 'openbaar',
		responsibleUnit: 'Team Vergunningen',
	})
	const published = await api.post(
		`/index.php/apps/dossiq/api/case-types/${sm.caseTypeId}/publish`,
		{
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { changeNote: 'CT-09d e2e' },
		},
	)
	expect(
		published.ok(),
		`publish -> ${published.status()} ${await published.text()}`,
	).toBeTruthy()
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('REQ-CT-09: a property required at a status blocks the status change', () => {
	test.setTimeout(180_000)

	// @e2e case-types::ct-09d-property-required-at-status-blocks-status-change
	test('the stage that requires an unfilled property is refused and names it; clicking it leaves the case where it is', async ({
		page,
	}) => {
		const id = await caseInProgress(`${RUN_PREFIX} Zonder omschrijving`, '')

		await openCase(page, id)
		const s = stages(page)
		await expect(s).toHaveCount(3)
		await expect(s.nth(1)).toHaveAttribute('aria-current', 'step')

		const last = s.nth(2)
		await expect(last).toHaveAttribute('aria-disabled', 'true', {
			timeout: 20_000,
		})
		await expect(last).toHaveClass(/stage--blocked/)
		await expect(last).toContainText('description')

		await last.click({ force: true })
		await page.waitForTimeout(1_500)
		expect((await showObject(api, 'case', id)).status).toBe(sm.statusInProgress)
		await openCase(page, id)
		await expect(stages(page).nth(1)).toHaveAttribute('aria-current', 'step')
		await expect(stages(page).nth(2)).toHaveClass(/stage--blocked/)
	})

	// @e2e case-types::ct-09d-property-required-at-status-blocks-status-change
	test('with the property filled in, the same stage is offered', async ({
		page,
	}) => {
		const id = await caseInProgress(
			`${RUN_PREFIX} Met omschrijving`,
			'Wat deze zaak inhoudt.',
		)

		await openCase(page, id)
		const last = stages(page).nth(2)
		await expect(stages(page).nth(1)).toHaveAttribute('aria-current', 'step')
		await expect(last).not.toHaveClass(/stage--blocked/, { timeout: 20_000 })
		await expect(last).not.toHaveAttribute('aria-disabled', 'true')
	})
})
