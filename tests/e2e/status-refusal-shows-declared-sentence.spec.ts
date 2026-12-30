/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-SDC-04, in the browser: a status that declares a field required, with
 * the sentence a refusal shows, is enforced by OpenRegister and not by dossiq.
 * A handler who moves a case without that field into the status from the
 * case page's stages gets the platform's refusal (OpenRegister's transition answers 422),
 * the page shows the sentence the status declared, and the case stays where
 * it was.
 *
 * Seeded names carry RUN_PREFIX and are removed afterwards.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { StateMachine } from './helpers/fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const SENTENCE = 'Write down what this case is about before taking it on.'

let api: APIRequestContext
let token = ''
let sm: StateMachine

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(240_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	sm = await seedStateMachine(api, token)

	await updateObject(api, token, 'statusType', sm.statusInProgress, {
		fieldRules: [{ rule: 'required', field: 'description', message: SENTENCE }],
	})
	// What publishing asks of every case type (PublicationChecks::REQUIRED_FIELDS).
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
			data: { changeNote: 'declared refusal sentence e2e' },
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

test.describe("REQ-SDC-04: the platform refuses, the page shows the status's own sentence", () => {
	test.setTimeout(180_000)

	// @e2e status-transition-engine::saving-without-the-field-is-refused-by-the-platform
	test('moving a case without the required field into the status is refused, and the case page shows the declared sentence', async ({
		page,
	}) => {
		const id = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Zonder omschrijving`,
				caseType: sm.caseTypeId,
				status: sm.statusReceived,
				description: '',
			}),
		)

		await page.goto(`/apps/dossiq/cases/${id}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const stages = page
			.getByRole('list', { name: 'Case progress' })
			.getByRole('listitem')
		await expect(stages).toHaveCount(3, { timeout: 30_000 })
		await expect(stages.nth(0)).toHaveAttribute('aria-current', 'step')
		// Nothing is said before the handler tries.
		await expect(page.getByText(SENTENCE)).toHaveCount(0)

		const refusal = page.waitForResponse(
			(res) =>
				res.request().method() !== 'GET'
				&& res.url().includes(id)
				&& res.status() === 422,
		)
		await stages.nth(1).click()

		// OpenRegister's transition refused it, with the status's sentence.
		// (The `state-field-required` code of the same rule on a plain save is
		// asserted over the API in case-types-declare-field-rules.spec.ts.)
		const refused = await refusal
		expect(refused.url()).toMatch(
			/\/apps\/openregister\/api\/(v1\/)?objects\/[^/]+\/transition/,
		)
		const body = await refused.json()
		expect(String(body.detail ?? body.error ?? '')).toBe(SENTENCE)

		// The page shows the sentence the status declared, as an error.
		await expect(page.getByTestId('cn-stages-widget-error')).toContainText(
			SENTENCE,
			{ timeout: 20_000 },
		)

		// And the case stays where it was.
		expect((await showObject(api, 'case', id)).status).toBe(sm.statusReceived)
		await expect(stages.nth(0)).toHaveAttribute('aria-current', 'step')
	})
})
