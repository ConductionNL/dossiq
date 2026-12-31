/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A note a handler writes on the case stays inside unless they say otherwise
 * (REQ-PC-10, feed entries default to internal).
 *
 * timeline-visibility.spec.ts seeds its entries over the API. What it cannot
 * show is the handler's half: that the note form on the History tab starts with
 * "Visible to the requester" (the spec calls the same person the applicant) UNTICKED, that a note typed and saved there is
 * drawn as an internal entry, and that the link the applicant is given then
 * serves everything the handler published and nothing of that note.
 *
 * The applicant is a request context with no session, so the link is read the
 * way an outsider reads it. A control note, written the same way in the browser
 * with the box ticked, must be served: without it the absence of the first
 * passes on a link that serves no handler-written entry at all.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { anonymousContext } from './helpers/principals.ts'

const OR = '/index.php/apps/openregister/api'
const SHARES = '/index.php/apps/dossiq/api/shares'
const PUBLIC_LINKS = `${OR}/public/links`

let api: APIRequestContext
let anonymous: APIRequestContext
let token = ''
let caseId = ''
let anchor = ''
let menuBefore: 'full' | 'simple' = 'simple'

/**
 * Open the case on its History tab, where the note form lives.
 *
 * @param page The page.
 */
async function openHistory(page: Page): Promise<void> {
	await page.goto(
		`/apps/${REGISTER}/cases/${caseId}#case-timeline-panel`,
		PAGE_LOAD,
	)
	await dismissSupportDialog(page)
}

/**
 * Write a note through the note form, as a handler does.
 *
 * @param page     The page.
 * @param text     The note.
 * @param visible  Whether to tick the "Visible to the requester" box.
 */
async function writeNote(page: Page, text: string, visible: boolean): Promise<void> {
	const note = page
		.locator('.cn-widget-wrapper')
		.filter({ has: page.getByTestId('cn-timeline-composer') })
		.last()
	const history = page
		.locator('.cn-widget-wrapper')
		.filter({ has: page.getByText('History of the case', { exact: true }) })
		.first()
	await expect(history).toBeVisible({ timeout: 60_000 })

	await history.getByTestId('cn-timeline-add-note').click()
	await note.getByTestId('cn-timeline-draft').fill(text)

	const box = note.getByRole('checkbox', {
		name: /visible to the (requester|applicant)|zichtbaar voor/i,
	})
	if (visible) {
		// The input sits under its own label, which takes the click.
		await note
			.getByText(/visible to the (requester|applicant)|zichtbaar voor/i)
			.click()
		await expect(box).toBeChecked()
	} else {
		await expect(
			box,
			'the box starts unticked: a note is internal by default',
		).not.toBeChecked()
	}

	await note.getByTestId('cn-timeline-save').click()
	await expect(history.getByTestId('cn-timeline-list')).toContainText(text, {
		timeout: 30_000,
	})
}

test.describe('REQ-PC-10 a note written without the box ticked stays inside', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		anonymous = await anonymousContext(playwright, String(baseURL))
		token = await getRequestToken(api)
		menuBefore = await pinMenuStructure(api, token, 'simple')

		const caseType = await ensureCaseType(api, token)
		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} notitie blijft intern`,
				caseType: objectId(caseType),
				assignee: 'admin',
			}),
		)

		const minted = await api.post(SHARES, {
			headers: { requesttoken: token },
			data: {
				caseId,
				shareType: 'link',
				label: `${RUN_PREFIX} aanvrager`,
				capabilities: ['read'],
				expiresAt: '2030-01-01',
			},
		})
		expect(minted.status(), await minted.text()).toBe(200)
		anchor =
			String((await minted.json()).url ?? '')
				.split('/')
				.filter((part) => part !== '')
				.pop() ?? ''
		expect(anchor, 'the share answered an address').not.toBe('')
	})

	test.afterAll(async () => {
		await saveMenuStructure(api, token, menuBefore)
		await cleanupRunObjects(api, token)
		await anonymous.dispose()
		await api.dispose()
	})

	// @e2e portal-contribution::a-note-stays-inside
	test('the applicant opens the link and the unticked note is not there, the ticked one is', async ({
		page,
	}) => {
		const inside = `${RUN_PREFIX} gebeld over het dossier, blijft binnen`
		const outside = `${RUN_PREFIX} wij hebben uw aanvraag ontvangen`

		await openHistory(page)
		await writeNote(page, inside, false)
		await writeNote(page, outside, true)

		// The handler's own view tells the two apart: only the ticked one
		// wears the "visible" badge.
		const entry = (text: string) =>
			page.getByTestId('cn-timeline-entry').filter({ hasText: text })
		await expect(entry(inside).getByTestId('cn-timeline-public')).toHaveCount(0)
		await expect(entry(outside).getByTestId('cn-timeline-public')).toHaveCount(1)

		const held = await anonymous.get(`${PUBLIC_LINKS}/${anchor}`)
		expect(held.status(), await held.text()).toBe(200)
		const served = await held.json()

		expect(
			Array.isArray(served.timeline),
			'the link serves a timeline; an instance without one fails here rather than passing vacuously',
		).toBe(true)
		const messages = (served.timeline as any[])
			.map((row) => String(row?.message ?? ''))
			.join(' | ')

		// THE CONTROL: a note written the same way, ticked, IS served.
		expect(messages).toContain(outside)
		expect(messages).not.toContain(inside)
	})
})
