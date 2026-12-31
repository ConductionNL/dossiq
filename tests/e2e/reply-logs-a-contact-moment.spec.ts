/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqCaseContact: the reply box of "Gesprek met de inwoner" says the
 * answer goes to the message box in the portal and offers a switch,
 * "Vastleggen als contactmoment op deze zaak", on by default. The switch's
 * state travels with the reply into the portal message dialog, which then
 * also logs the sent message as an outgoing contact moment on the case.
 *
 * `residentReplyOption.spec.js` and `portalMessageDialog.spec.js` prove the
 * config and the dialog. Only a browser shows the switch is drawn on a real
 * case page and that its state reaches the dialog.
 *
 * SENDING IS A WRITE. It puts a message in a resident's portal inbox and a
 * contact moment on the case, so the send step is tagged @needs-live and
 * fixme by default; DOSSIQ_E2E_LIVE_SEND=1 runs it on a disposable rig.
 *
 * The resident thread (`case-resident-thread`) is declared by the simple
 * structure only (src/menu-layout.simple.json, the product default). The CI
 * seed sets `full`, whose Contact tab draws Communication instead, so this file
 * turns the setting to `simple` for its run and puts back what it found, the
 * way simple-structure-menu.spec.ts does (the suite runs on one worker).
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
} from './helpers/fixtures.ts'
import { PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

const SETTINGS_API = '/index.php/apps/dossiq/api/settings'

let api: APIRequestContext
let token = ''
let caseId = ''
let structureBefore = ''

/**
 * Open the case on its Contact tab and return the conversation's reply area.
 *
 * @param page The page under test.
 */
async function openConversation(page: Page) {
	await page.goto(`/index.php/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
	const strip = page.locator('.cn-tabs-widget')
	await expect(strip).toBeVisible({ timeout: 30_000 })
	await strip
		.getByRole('tab', { name: /^Contact/ })
		.first()
		.click()
	const option = page.getByTestId('cn-conversation-reply-option')
	await expect(
		option,
		'the reply box offers the contact-moment switch',
	).toBeVisible({ timeout: 30_000 })
	return option
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(current.status(), 'GET /api/settings').toBe(200)
	const settings = await current.json()
	structureBefore = String((settings.config ?? settings).menu_structure ?? '')
	const saved = await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: 'simple' },
	})
	expect(saved.status(), 'POST /api/settings menu_structure=simple').toBe(200)
	const machine = await seedStateMachine(api, token)
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Antwoord aan de inwoner`,
			caseType: machine.caseTypeId,
			description: 'Seeded by the reply-logs-a-contact-moment layer.',
			// The dialog writes to the case's portal account and refuses a
			// case without one ("no portal account to write to").
			portalSubject: `${RUN_PREFIX}-inwoner`,
		}),
	)
})

test.afterAll(async () => {
	// An instance that never set the key gets `simple` back, which is what an
	// unset key reads as.
	await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: structureBefore === 'full' ? 'full' : 'simple' },
	})
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('The reply to the resident can be logged as a contact moment', () => {
	test.setTimeout(120_000)

	// @e2e openspec/specs/portal-contribution/spec.md#answer-a-residents-question-from-the-case
	test('the reply box says where the answer goes and the switch is on by default', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		const option = await openConversation(page)

		await expect(page.getByTestId('cn-conversation-reply-hint')).toHaveText(
			/^(Goes to the message box in the portal|Gaat naar de berichtenbox in het portaal)$/,
		)
		await expect(option).toContainText(
			/Log as a contact moment on this case|Vastleggen als contactmoment op deze zaak/,
		)
		const box = option.locator('input[type="checkbox"]')
		await expect(box).toBeChecked()
		await box.uncheck()
		await expect(box).not.toBeChecked()
		await box.check()
		await expect(box).toBeChecked()
		expect(errors).toEqual([])
	})

	// @needs-live: sends a portal message and logs a contact moment.
	// @e2e openspec/specs/portal-contribution/spec.md#answer-a-residents-question-from-the-case
	test('@needs-live sending with the switch on logs an outgoing contact moment', async ({
		page,
	}) => {
		test.fixme(
			process.env.DOSSIQ_E2E_LIVE_SEND !== '1',
			'@needs-live: sending writes a portal message and a contact moment. '
				+ 'Set DOSSIQ_E2E_LIVE_SEND=1 on a disposable rig to run it.',
		)
		await openConversation(page)
		const text = `${RUN_PREFIX} Uw aanvraag is in behandeling.`
		await page.locator('.cn-conversation-thread textarea').first().fill(text)
		await page
			.locator('.cn-conversation-thread')
			.getByRole('button', { name: /^(Send|Versturen|Verstuur)/ })
			.first()
			.click()

		const dialog = page.getByTestId('portal-message-dialog')
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await dialog.getByTestId('portal-message-send').click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		const moments = await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/contactmoment`,
			{
				params: { case: caseId, _limit: '50' },
				headers: { requesttoken: token },
			},
		)
		expect(moments.ok()).toBeTruthy()
		const body = await moments.json()
		const rows = (body?.results ?? body ?? []) as any[]
		const logged = rows.find((row) => String(row.summary ?? '').includes(text))
		expect(
			logged,
			'the sent answer is a contact moment on the case',
		).toBeTruthy()
		expect(logged.direction).toBe('outbound')

		// The answer is in the thread once: as the logged contact moment, not
		// a second time as the portal message it also is (CaseResidentThread).
		await page.reload(PAGE_LOAD)
		await openConversation(page)
		await expect(
			page.getByTestId('cn-conversation-message').filter({ hasText: text }),
		).toHaveCount(1, PAGE_LOAD)
	})

	// REQ-PORTAL-RT-01: a resident's reply is listed on the case's contact
	// tab. The thread (board DqCaseContact) reads the case's portal messages
	// beside its contact moments (decision 29 Nov 2026, option b), so a
	// message the resident wrote through the portal shows there, from them.
	// It proves the scenario's last AND, the reply listed on the contact tab;
	// portal-conversation-on-the-case.spec.ts proves the send and the read.
	// @e2e openspec/specs/portal-contribution/spec.md#scenario-send-read-reply
	test('a resident portal reply shows in the Contact tab thread', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		const question = `${RUN_PREFIX} Wanneer hoor ik iets?`
		await createObject(api, token, 'portaalBericht', {
			caseId,
			senderRef: `${RUN_PREFIX}-inwoner`,
			senderType: 'burger',
			senderName: 'J. Jansen',
			subject: `${RUN_PREFIX} Termijn`,
			content: question,
			direction: 'citizen_to_handler',
			sentAt: new Date().toISOString(),
		})

		await openConversation(page)
		const message = page
			.getByTestId('cn-conversation-message')
			.filter({ hasText: question })
		await expect(message).toHaveCount(1, PAGE_LOAD)
		expect(errors).toEqual([])
	})
})
