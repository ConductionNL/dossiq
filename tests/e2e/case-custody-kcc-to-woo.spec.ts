/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case the KCC held for eight minutes before Team Woo en informatie took it
 * over, read on the case's custody card in Dutch, as DqCaseArchiving draws it.
 *
 * The chain is written by the move, never by the browser, so the fixture moves
 * the case the way a handler does (the handover act) and then dates the two
 * holdings to the board's 3 okt 14:10 and 14:18 over OpenRegister: the panel
 * renders whatever moments the chain carries, and a run at 08:34 would
 * otherwise read "Van 13 dec 08:34 tot 13 dec 08:34", which proves the words
 * and not the period. A colleague's pending request carries the button pair.
 */

import type { APIRequestContext, Locator } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	ensureCaseType,
	getRequestToken,
	objectId,
	patchObject,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const ADMIN = process.env.ADMIN_USER ?? 'admin'

/** Two groups this run owns, named as the board names the units. */
const KCC = `${RUN_PREFIX}-kcc`.replace(/[^a-zA-Z0-9-]/g, '-')
const WOO = `${RUN_PREFIX}-woo`.replace(/[^a-zA-Z0-9-]/g, '-')
const UNIT_NAMES: Record<string, string> = {
	[KCC]: 'KCC',
	[WOO]: 'Team Woo en informatie',
}

test.use({ locale: 'nl-NL', timezoneId: 'Europe/Amsterdam' })

let api: APIRequestContext
let token = ''
let languageBefore = ''
let caseId = ''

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

/**
 * A dossiq case API route.
 *
 * @param verb The route after the case id.
 * @return The path.
 */
function caseApi(verb: string): string {
	return `/index.php/apps/${REGISTER}/api/case/${caseId}/${verb}`
}

/**
 * The colour a CSS value resolves to on this page, so a token can be compared
 * with what an element actually paints.
 *
 * @param scope An element inside the panel, whose cascade the token reads in.
 * @param value A CSS colour value, a var() included.
 * @return The computed rgb() string.
 */
async function resolvedColour(scope: Locator, value: string): Promise<string> {
	return scope.evaluate((element, colour) => {
		const probe = document.createElement('span')
		probe.style.color = colour
		element.appendChild(probe)
		const painted = getComputedStyle(probe).color
		probe.remove()
		return painted
	}, value)
}

test.describe('the custody card of a case the KCC handed to the Woo team', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		test.setTimeout(240_000)
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		for (const group of [KCC, WOO]) {
			const created = await api.post('/ocs/v2.php/cloud/groups?format=json', {
				headers: { ...OCS, requesttoken: token },
				form: { groupid: group, displayname: UNIT_NAMES[group] },
			})
			expect(
				created.ok(),
				`create group ${group} -> ${created.status()}`,
			).toBeTruthy()
		}

		const me = await api.get(`/ocs/v2.php/cloud/users/${ADMIN}?format=json`, {
			headers: OCS,
		})
		languageBefore = (await me.json())?.ocs?.data?.language ?? ''
		await setLanguage('nl')

		const caseType = await ensureCaseType(api, token)
		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Woo-verzoek via het KCC`,
				caseType: caseType.id,
				assignedGroup: KCC,
			}),
		)

		// The move, as the Hand over dialog sends it.
		const handed = await api.post(caseApi('handover'), {
			headers: { requesttoken: token },
			data: { team: WOO, reason: 'Woo-verzoek, hoort bij het Woo-team' },
		})
		expect(
			handed.ok(),
			`handover -> ${handed.status()} ${await handed.text()}`,
		).toBeTruthy()
		trackCreatedObject('caseTransfer', objectId(await handed.json()))

		// Date the two holdings to the board's moments, end of one = start of the next.
		const chain = await (
			await api.get(caseApi('custody'), {
				headers: { ...OCS, requesttoken: token },
			})
		).json()
		expect(chain.holdings, JSON.stringify(chain)).toHaveLength(2)
		const year = new Date().getFullYear() - 1
		const received = `${year}-10-03T14:10:00+02:00`
		const moved = `${year}-10-03T14:18:00+02:00`
		await patchObject(api, token, 'caseCustody', objectId(chain.holdings[0]), {
			from: received,
			until: moved,
		})
		await patchObject(api, token, 'caseCustody', objectId(chain.holdings[1]), {
			from: moved,
		})

		// A colleague asks the Woo team for it: the request carries the two answers.
		const asked = await api.post(caseApi('takeover'), {
			headers: { requesttoken: token },
			data: { reason: 'Dit verzoek raakt mijn dossier' },
		})
		expect(
			asked.ok(),
			`takeover -> ${asked.status()} ${await asked.text()}`,
		).toBeTruthy()
	})

	test.afterAll(async () => {
		await setLanguage(languageBefore)
		await cleanupRunObjects(api, token, ['case', 'caseTransfer'])
		for (const group of [KCC, WOO]) {
			await api.delete(
				`/ocs/v2.php/cloud/groups/${encodeURIComponent(group)}?format=json`,
				{
					headers: { ...OCS, requesttoken: token },
				},
			)
		}
		await api.dispose()
	})

	// @e2e case-management::a-case-handed-from-the-kcc-to-the-woo-team
	test('the KCC row is closed and handed over, the Woo row holds it now', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await openCaseTab(page, /^(Custody|Bewaring|Beheer|Archivering|Archiving)\b/)
		const pane = page.getByTestId('case-custody')
		await expect(pane).toBeVisible({ timeout: 60_000 })

		const holdings = pane.getByTestId('case-custody-holding')
		await expect(holdings).toHaveCount(2, { timeout: 30_000 })
		const kcc = holdings.nth(0)
		const woo = holdings.nth(1)

		// The KCC row: both ends of the period, and the pill that says it moved on.
		await expect(kcc.locator('.case-custody__unit')).toHaveText('KCC')
		await expect(kcc.locator('.case-custody__meta')).toContainText(
			'Van 3 okt 14:10 tot 3 okt 14:18',
		)
		await expect(kcc.locator('.case-custody__pill')).toHaveText('Overgedragen')

		// The Woo row: the open holding, since the day it arrived.
		await expect(woo.locator('.case-custody__unit')).toHaveText(
			'Team Woo en informatie',
		)
		await expect(woo.locator('.case-custody__meta')).toContainText(
			'In handen sinds 3 okt',
		)
		await expect(woo.locator('.case-custody__meta')).not.toContainText(' tot ')
		await expect(woo.locator('.case-custody__pill')).toHaveText('Houder nu')
		await expect(woo.locator('.case-custody__mark')).toHaveText('WI')

		// The soft ink: the Overgedragen pill and the initials, not the body text.
		const soft = await resolvedColour(pane, 'var(--cn-board-text-soft)')
		const body = await resolvedColour(pane, 'var(--color-main-text)')
		expect(
			soft,
			'the board soft ink is defined and differs from the body text',
		).not.toBe(body)
		await expect(kcc.locator('.case-custody__pill')).toHaveCSS('color', soft)
		await expect(kcc.locator('.case-custody__mark')).toHaveCSS('color', soft)
		await expect(woo.locator('.case-custody__mark')).toHaveCSS('color', soft)

		// The request: Overdragen is a secondary button, beside Houden, met reden.
		const request = pane.getByTestId('case-custody-request')
		await expect(request).toHaveCount(1, { timeout: 30_000 })
		const answer = request.locator('.case-custody__answer')
		const buttons = answer.getByRole('button')
		await expect(buttons).toHaveCount(2)
		await expect(buttons.nth(0)).toHaveText('Overdragen')
		await expect(buttons.nth(1)).toHaveText('Houden, met reden')
		await expect(buttons.nth(0)).toHaveClass(/button-vue--secondary/)
		await expect(buttons.nth(1)).toHaveClass(/button-vue--secondary/)

		const [left, right] = await Promise.all([
			buttons.nth(0).boundingBox(),
			buttons.nth(1).boundingBox(),
		])
		expect(left && right, 'both buttons are laid out').toBeTruthy()
		// Next to each other on one line, Overdragen first.
		expect(Math.abs(left!.y - right!.y)).toBeLessThan(2)
		expect(right!.x).toBeGreaterThan(left!.x + left!.width)
	})
})
