/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case's History tab on the simple layout (board DqCaseHistory): the
 * history card and, under it, the "Add note" card holding the note form. A
 * note written there lands in the history card above it; the history card's
 * own Add note button brings the note card into view. Also the Notes tab in
 * the Actions menu, which draws its declared icon in front of its label.
 *
 * @spec openspec/specs/case-page/spec.md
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
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

let api: APIRequestContext
let token: string
let caseId: string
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

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	const caseTypeId = objectId(await ensureCaseType(api, token))
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Notitie op de zaak`,
			caseType: caseTypeId,
			assignee: 'admin',
		}),
	)
	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	const body = await current.json()
	menuBefore = String((body.config ?? body).menu_structure ?? '')
	await saveMenuStructure('simple')
})

test.afterAll(async () => {
	await saveMenuStructure(menuBefore === 'full' ? 'full' : 'simple')
	await cleanupRunObjects(api, token)
	await api.dispose()
})

/**
 * Open the case on its History tab.
 *
 * @param page The page.
 */
async function openHistory(page: Page): Promise<void> {
	// History sits under the tab strip's More menu at this width; the hash
	// opens it the way a link to the tab does.
	await page.goto(`${APP_URL}cases/${caseId}#case-timeline-panel`, PAGE_LOAD)
	await dismissSupportDialog(page)
}

test.describe('the History tab and its note card', () => {
	test.setTimeout(180_000)

	// @e2e case-page::both-cards-framed-and-titled
	test('the history and the note form each stand in a titled card', async ({
		page,
	}) => {
		await openHistory(page)
		const history = page
			.locator('.cn-widget-wrapper')
			.filter({ has: page.getByText('History of the case', { exact: true }) })
			.first()
		const note = page
			.locator('.cn-widget-wrapper')
			.filter({ has: page.getByTestId('cn-timeline-composer') })
			.last()
		await expect(history).toBeVisible({ timeout: 60_000 })
		await expect(note).toBeVisible()
		await expect(note).toContainText('Add note')
		await expect(note).toContainText(
			'Goes on the timeline above, internal unless you make it visible',
		)
		// Two cards: the history card holds no note form of its own.
		await expect(history.getByTestId('cn-timeline-composer')).toHaveCount(0)
		await expect(note.getByTestId('cn-timeline-list')).toHaveCount(0)
		// The note card stands under the history card.
		const top = await history.boundingBox()
		const below = await note.boundingBox()
		expect(below!.y).toBeGreaterThan(top!.y + top!.height - 1)
	})

	// @e2e case-page::writing-a-note
	test('a note written in the note card is listed in the history card above', async ({
		page,
	}) => {
		await openHistory(page)
		const history = page
			.locator('.cn-widget-wrapper')
			.filter({ has: page.getByText('History of the case', { exact: true }) })
			.first()
		const note = page
			.locator('.cn-widget-wrapper')
			.filter({ has: page.getByTestId('cn-timeline-composer') })
			.last()
		await expect(history).toBeVisible({ timeout: 60_000 })

		await history.getByTestId('cn-timeline-add-note').click()
		await expect(note.getByTestId('cn-timeline-draft')).toBeInViewport()

		const text = `${RUN_PREFIX} gebeld met de aanvrager over de termijn`
		await note.getByTestId('cn-timeline-draft').fill(text)
		await note.getByTestId('cn-timeline-save').click()

		await expect(history.getByTestId('cn-timeline-list')).toContainText(text, {
			timeout: 30_000,
		})
		await expect(note.getByTestId('cn-timeline-draft')).toHaveValue('')
	})

	// @e2e case-management::cm-13b-add-note-to-activity
	test('a note added on the case stands in its history with today and the writer, and stays after a reload', async ({
		page,
	}) => {
		await openHistory(page)
		const history = page
			.locator('.cn-widget-wrapper')
			.filter({ has: page.getByText('History of the case', { exact: true }) })
			.first()
		const note = page
			.locator('.cn-widget-wrapper')
			.filter({ has: page.getByTestId('cn-timeline-composer') })
			.last()
		await expect(history).toBeVisible({ timeout: 60_000 })

		const text = `${RUN_PREFIX} Wachten op welstandsadvies van externe partij`
		await history.getByTestId('cn-timeline-add-note').click()
		await note.getByTestId('cn-timeline-draft').fill(text)
		await note.getByTestId('cn-timeline-save').click()

		// The moment as the timeline writes it, in the browser's own locale:
		// the full local date and time, or the short "10 dec, 13:20" form.
		const today = await page.evaluate(() => {
			const now = new Date()
			return [
				now.toLocaleDateString(),
				now
					.toLocaleDateString(undefined, {
						day: 'numeric',
						month: 'short',
					})
					.replace(/\.$/, ''),
			]
		})
		const entry = history
			.getByTestId('cn-timeline-entry')
			.filter({ hasText: text })
		await expect(entry).toHaveCount(1, { timeout: 30_000 })
		await expect(entry.locator('.cn-timeline-manage__author')).toHaveText(
			/\badmin\b/i,
		)
		await expect(entry.locator('.cn-timeline-manage__moment')).toHaveText(
			new RegExp(
				today.map((d) => d.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|'),
			),
		)

		// Stored, not only drawn: a fresh load of the case lists it again.
		await openHistory(page)
		await expect(
			page
				.locator('.cn-widget-wrapper')
				.filter({
					has: page.getByText('History of the case', { exact: true }),
				})
				.first()
				.getByTestId('cn-timeline-entry')
				.filter({ hasText: text }),
		).toHaveCount(1, { timeout: 60_000 })
	})

	// @e2e case-page::notities-in-the-menu
	test('the Notes tab in the Actions menu draws its icon', async ({ page }) => {
		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await page
			.getByRole('button', { name: /^(Actions|Acties|More tabs)$/ })
			.first()
			.click()
		const notes = page.getByRole('menuitem', { name: 'Notes' })
		await expect(notes).toBeVisible()
		await expect(notes.locator('svg').first()).toBeVisible()
	})
})
