/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * No Talk, no affordance (case-management REQ-LIVE-01, "no Talk, no
 * affordance").
 *
 * `live-conversation-on-the-case.spec.ts` asserts over the API that, without
 * Talk, starting a conversation is refused with `talk_not_available`. That is
 * the server half. This is the half a handler sees: on an instance without the
 * Talk app the case offers no button that cannot work, and says why instead.
 *
 * The scenario's GIVEN is an instance without Talk. On an instance that has
 * Talk the test is skipped with that reason, and the availability endpoint,
 * the same one the panel reads, decides: a missing endpoint fails here rather
 * than reading as "no Talk".
 */

import { expect, test } from '@playwright/test'
import { openCasePanel } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

let caseId = ''
let token = ''
let talk = true

test.describe('A live conversation without Talk', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ request }) => {
		const res = await request.get(
			'/index.php/apps/dossiq/api/conversations/availability',
			{
				headers: { 'OCS-APIRequest': 'true' },
			},
		)
		expect(res.status(), await res.text()).toBe(200)
		talk = (await res.json())?.available === true

		token = await getRequestToken(request)
		const caseType = await ensureCaseType(request, token)
		caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Gesprek zonder Talk`,
				caseType: caseType.id,
			}),
		)
	})

	test.afterAll(async ({ request }) => {
		await cleanupRunObjects(request, token)
	})

	// @e2e case-management::no-talk-no-affordance
	test('the case offers no conversation and says why', async ({ page }) => {
		test.skip(
			talk,
			'Talk is installed here; this scenario is about an instance without it',
		)

		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		const panel = await openCasePanel(page, 'conversations')

		// The case says why.
		await expect(panel.getByText('Talk is not available')).toBeVisible(PAGE_LOAD)
		await expect(
			panel.getByText(
				'A live conversation runs in Nextcloud Talk. Install Talk to start one from this case.',
			),
		).toBeVisible()

		// And offers nothing that cannot work.
		await expect(page.getByTestId('start-conversation')).toHaveCount(0)
		await expect(
			page.getByRole('button', { name: 'Start a conversation' }),
		).toHaveCount(0)
		// Nor in the card's title row, where the simple profile draws the
		// widget's headerActions (gated on appInstalled spreed).
		await expect(
			page.getByRole('button', { name: 'Start conversation', exact: true }),
		).toHaveCount(0)
		await expect(
			page.getByRole('button', { name: 'Report a major incident' }),
		).toHaveCount(0)
	})
})
