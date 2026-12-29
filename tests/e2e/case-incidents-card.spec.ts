/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Incidents card on the case's Tasks tab (board DqCaseTasks Incidenten),
 * on the simple case layout (switched for the run, restored after): an
 * incident reported later than it happened reads its event date and its
 * recording date apart, with the state as a toned pill.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

/** Ten days before the run: the incident happened then, and is recorded now. */
const EVENT_DATE = `${new Date(Date.now() - 10 * 86_400_000).toISOString().slice(0, 10)}T12:00:00Z`

let api: APIRequestContext
let token: string
let caseId: string
let incident: Record<string, any>
let menuBefore = ''

/**
 * Save the app's menu structure.
 *
 * @param value `simple` or `full`.
 */
async function saveMenuStructure(value: string): Promise<void> {
	const saved = await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: value },
	})
	expect(saved.status(), `POST /api/settings menu_structure=${value}`).toBe(200)
}

/**
 * A date as the reader's locale writes it short, for the row's text.
 *
 * @param iso The date.
 * @return Patterns for "Nov 25" / "25 Nov" forms, day without a leading zero.
 */
function dayAndMonth(iso: string): RegExp {
	const date = new Date(iso)
	const month = date.toLocaleString('en', { month: 'short' })
	const day = date.getUTCDate()
	return new RegExp(
		`(${month}\\w*\\.?\\s+0?${day}\\b|\\b0?${day}\\s+${month})`,
		'i',
	)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Incident te laat gemeld`,
			caseType: objectId(await ensureCaseType(api, token)),
			// The handler who records the incident is the one it is assigned to.
			assignee: 'admin',
		}),
	)
	// Recorded through dossiq's own incident endpoint, as the card's form
	// does: it is what stamps `recordedAt` and opens the incident.
	const recorded = await api.post(
		`/index.php/apps/${REGISTER}/api/case/${caseId}/incidents`,
		{
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: {
				eventDate: EVENT_DATE,
				reporter: 'Fatma Kaya',
				description: `${RUN_PREFIX} Klacht over de bejegening`,
			},
		},
	)
	expect(recorded.ok(), `record incident: ${await recorded.text()}`).toBeTruthy()
	const id = trackCreatedObject('caseIncident', objectId(await recorded.json()))
	incident = await showObject(api, 'caseIncident', id)

	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token, ['caseIncident', 'case'])
	await api.dispose()
})

test.describe('the Incidents card', () => {
	test.setTimeout(180_000)

	// @e2e case-page::an-incident-reported-late
	test('reads when it happened, who reported it and when it was recorded', async ({
		page,
	}) => {
		// The recording date is the server's, written on create.
		expect(
			String(incident.recordedAt ?? ''),
			'the incident carries its recording date',
		).not.toBe('')

		await page.goto(`${APP_URL}cases/${caseId}#case-tasks-card`, PAGE_LOAD)
		await dismissSupportDialog(page)

		const card = page
			.locator('section, article, .cn-card, [class*="card"]')
			.filter({
				has: page.getByText(
					'Reports within this case, such as a complaint about how it is handled',
					{ exact: true },
				),
			})
			.last()
		await expect(card).toBeVisible({ timeout: 60_000 })

		const row = card
			.locator('li, [role="listitem"], [role="row"], [class*="row"]')
			.filter({ hasText: `${RUN_PREFIX} Klacht over de bejegening` })
			.last()
		await expect(row).toBeVisible({ timeout: 30_000 })

		const text = (await row.innerText()).replace(/\s+/g, ' ')
		// Description first, then the event date, the reporter and the
		// recording date, each where the board puts it.
		const meta = text.slice(text.indexOf('Klacht over de bejegening'))
		expect(meta).toMatch(
			new RegExp(
				`${dayAndMonth(EVENT_DATE).source}.*·\\s*reported by Fatma Kaya.*·\\s*recorded\\s+.*${dayAndMonth(incident.recordedAt).source}`,
				'i',
			),
		)
		// The state as a toned pill.
		await expect(row.getByText('Open incident', { exact: true })).toBeVisible()
	})
})
