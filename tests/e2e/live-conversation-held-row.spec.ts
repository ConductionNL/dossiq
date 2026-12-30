/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A conversation the case already holds, read in the Live conversation card
 * the way the board draws it (REQ-LIVE-01, case-management spec).
 *
 * The case is seeded with one conversation record, written exactly as
 * CaseConversationService writes one when a call ends: start, end, the
 * people who joined and the duration. A Dutch handler then opens the case,
 * and the card's row must read "4 okt, 10:30 tot 10:42 · Pieter Jansen en
 * Sanne de Vries · 12 minuten" under the subject, with the pill "Afgelopen",
 * and the card must say under the list what it holds.
 *
 * ⚠️ THE ROW IS ONLY DRAWN WHERE TALK IS INSTALLED. Without Talk the card
 * says "Talk is niet beschikbaar" instead (live-capture-without-recorder and
 * live-conversation-without-talk cover that branch), so this spec skips with
 * that reason rather than passing on an empty card.
 *
 * The moment is pinned to Europe/Amsterdam, both in the stored record
 * (+02:00 in October) and in the browser, so the clock times read 10:30 and
 * 10:42 whatever zone the runner sits in. The day is 4 October of the
 * current year, because the line adds the year only outside it.
 */

import type { APIRequestContext } from '@playwright/test'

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
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const ADMIN = process.env.ADMIN_USER ?? 'admin'
const SUBJECT = `${RUN_PREFIX} Gesprek over de aanvraag`

test.use({ timezoneId: 'Europe/Amsterdam' })

let api: APIRequestContext
let token = ''
let languageBefore = ''
let structureBefore: 'full' | 'simple' = 'simple'
let caseId = ''
let talk = false

/**
 * Set the admin's language through the provisioning API.
 *
 * @param language The language code, '' for the instance default.
 */
async function setLanguage(language: string): Promise<void> {
	const res = await api.put(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
		headers: { ...OCS, requesttoken: token },
		form: { key: 'language', value: language },
	})
	expect(res.ok(), `set language ${language} -> ${res.status()}`).toBeTruthy()
}

test.describe('A held conversation on the case', () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({
			baseURL,
			httpCredentials: {
				username: ADMIN,
				password: process.env.ADMIN_PASSWORD ?? 'admin',
			},
		})
		token = await getRequestToken(api)

		const res = await api.get(
			'/index.php/apps/dossiq/api/conversations/availability',
			{ headers: OCS },
		)
		expect(res.status(), await res.text()).toBe(200)
		talk = (await res.json())?.available === true

		const me = await api.get(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
			headers: OCS,
		})
		languageBefore = (await me.json())?.ocs?.data?.language ?? ''
		await setLanguage('nl')
		structureBefore = await pinMenuStructure(api, token, 'simple')

		const year = new Date().getFullYear()
		const caseType = await ensureCaseType(api, token)
		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Vergunning met een gehouden gesprek`,
				caseType: caseType.id,
				conversations: [
					{
						kind: 'conversation',
						subject: SUBJECT,
						roomId: `${RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]/g, '')}room`,
						roomUrl: '',
						startedAt: `${year}-10-04T10:30:00+02:00`,
						startedBy: ADMIN,
						participants: ['Pieter Jansen', 'Sanne de Vries'],
						durationSeconds: 720,
						endedAt: `${year}-10-04T10:42:00+02:00`,
					},
				],
			}),
		)
	})

	test.afterAll(async () => {
		await setLanguage(languageBefore)
		await saveMenuStructure(api, token, structureBefore)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-management::a-held-conversation-reads-as-the-board-draws-it
	test('the row reads the moment, the people and the minutes', async ({
		page,
	}) => {
		test.skip(
			!talk,
			'Talk is not installed here: the card shows no records without it',
		)

		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		const panel = await openCasePanel(page, 'conversations')

		const list = panel.getByTestId('conversation-records')
		await expect(list).toBeVisible(PAGE_LOAD)
		const row = list.locator('li').filter({ hasText: SUBJECT })
		await expect(row).toHaveCount(1)

		// The subject, with the line under it.
		await expect(row.locator('.case-conversations__subject')).toHaveText(SUBJECT)
		await expect(row.locator('.case-conversations__meta')).toHaveText(
			'4 okt, 10:30 tot 10:42 · Pieter Jansen en Sanne de Vries · 12 minuten',
		)
		const subjectBox = await row
			.locator('.case-conversations__subject')
			.boundingBox()
		const metaBox = await row.locator('.case-conversations__meta').boundingBox()
		expect(
			subjectBox
				&& metaBox
				&& metaBox.y >= subjectBox.y + subjectBox.height - 1,
			'the line sits under the subject',
		).toBeTruthy()

		// The status pill.
		await expect(row.getByText('Afgelopen', { exact: true })).toBeVisible()

		// What the card holds, said under the list.
		const footnote = panel.locator('.case-conversations__footnote')
		await expect(footnote).toHaveText(
			'Elk gesprek dat u vanuit deze zaak start, komt hier: wanneer, wie er bij waren en hoe lang het duurde.',
		)
		const listBox = await list.boundingBox()
		const noteBox = await footnote.boundingBox()
		expect(
			listBox && noteBox && noteBox.y >= listBox.y + listBox.height - 1,
			'the footnote sits under the list',
		).toBeTruthy()
	})
})
