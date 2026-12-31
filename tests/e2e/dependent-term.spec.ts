/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case that waits on another, and a term that moved behind it.
 *
 * What only a live instance can show here is the reverse index: `waitsOn` is
 * written once, on the case that declares it, and the offer is made from the
 * OTHER side. A unit test can stub the rows that come back; only OpenRegister
 * can show that the link written on the vergunning is the one the bezwaar
 * reads, under the other half of its name.
 *
 * THE OFFER IS ASSERTED ON THE TASK, NOT ON A TOAST. The task's text is Dutch
 * prose and the instance's language is not pinned, so what is asserted is the
 * metadata dossiq wrote and the case the task sits on.
 *
 * NOTHING MOVES UNTIL SOMEONE ACCEPTS, and that is the assertion that matters
 * most: the vergunning's own end date is read again after the bezwaar's term
 * is extended, and it has to be unchanged.
 */

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	adoptableCaseTypes,
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listFlowTasks,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

/**
 * The days an ISO 8601 period of days or weeks spans (`P14D`, `P6W`).
 *
 * @param period The period.
 * @return The days, 0 for anything else.
 */
function isoDays(period: string): number {
	const match = /^P(\d+)([DW])$/.exec(period)
	if (match === null) {
		return 0
	}
	return Number(match[1]) * (match[2] === 'W' ? 7 : 1)
}

let caseTypeId = ''

/** The bezwaar that moves, and the vergunning that waits on it. */
const cases: Record<string, string> = {}

/** The term instances of both, so their end dates can be read back. */
const terms: Record<string, string> = {}

test.describe('A dependent term follows its predecessor', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		// A published type that lets a term move by the 14 days this spec
		// moves it. The first adoptable type is whatever the instance lists
		// first, and on a rig where that one declares no extension every
		// extend answered 400 extension_not_allowed (live, 30 Nov).
		const extendable = (await adoptableCaseTypes(api)).find(
			(row: any) =>
				row.extensionAllowed === true
				&& isoDays(String(row.extensionPeriod ?? '')) >= 14,
		)
		expect(
			extendable,
			'the instance must ship a published case type that allows a 14-day extension',
		).toBeTruthy()
		caseTypeId = objectId(extendable)

		const seed = async (key: string) => {
			const row = await seedCase(api, token, {
				title: `${RUN_PREFIX} ${key}`,
				caseType: caseTypeId,
				description: 'Throwaway case for the dependent-term e2e layer.',
				startDate: new Date().toISOString().slice(0, 10),
			})
			cases[key] = objectId(row)
		}

		await seed('Bezwaar')
		await seed('Vergunning')

		// A running term on each, because an offer is only made to a case that
		// has something to extend.
		for (const key of ['Bezwaar', 'Vergunning']) {
			const instance = await createObject(api, token, 'deadlineInstance', {
				case: cases[key],
				status: 'lopend',
				startDate: new Date().toISOString(),
				endDateCalculated: '2026-12-01',
				endDateCurrent: '2026-12-01',
				countExtensions: 0,
			})
			terms[key] = objectId(instance)
		}

		// The vergunning declares the wait. One write, on the declaring side.
		const linked = await api.post(
			`/index.php/apps/${REGISTER}/api/cases/${cases.Vergunning}/relations`,
			{
				headers: { requesttoken: token },
				data: { targetId: cases.Bezwaar, aardRelatie: 'waitsOn' },
			},
		)
		// Without the link nothing waits, and every offer assertion below would
		// fail as "never offered" rather than naming the refused link.
		expect(
			linked.ok(),
			`waitsOn link -> ${linked.status()} ${await linked.text()}`,
		).toBeTruthy()

		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e openspec/specs/related-case-linking/spec.md#scenario-link-a-vergunning-to-the-bezwaar-it-waits-on
	test('Each side reads the link under its own half of the name', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${cases.Vergunning}`, PAGE_LOAD)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		// Related sits in the case strip's overflow in the full baseline.
		await openCaseTab(page, /^Related$/)
		// The relation name follows the reader's language: Wacht op in Dutch,
		// Waits on in English (the tab regex above already assumes English).
		await expect(page.getByText(/wacht op|waits on/i).first()).toBeVisible({
			timeout: 30_000,
		})

		await page.goto(`/apps/${REGISTER}/cases/${cases.Bezwaar}`, PAGE_LOAD)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		// Related sits in the case strip's overflow in the full baseline.
		await openCaseTab(page, /^Related$/)
		await expect(page.getByText(/blokkeert|blocks/i).first()).toBeVisible({
			timeout: 30_000,
		})
	})

	// @e2e openspec/specs/related-case-linking/spec.md#scenario-the-handler-is-offered-the-extension
	test('The moved term is offered, and moves nothing by itself', async ({
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		const extended = await api.post(
			`/index.php/apps/${REGISTER}/api/deadlines/instances/${terms.Bezwaar}/extend`,
			{
				headers: { requesttoken: token },
				data: {
					rationale: 'Meer tijd nodig voor de hoorzitting.',
					newEinddatum: '2026-12-15',
				},
			},
		)
		expect(extended.ok()).toBeTruthy()

		// The vergunning's handler is offered the same move.
		await expect
			.poll(
				async () =>
					(
						await listFlowTasks(api, {
							objectUuid: cases.Vergunning,
							scope: 'all',
						})
					).filter(
						(row: any) => row?.metadata?.dossiq?.kind === 'term-follow',
					).length,
				{
					timeout: 60_000,
					message: 'The moved term was never offered to the waiting case',
				},
			)
			.toBe(1)

		// And nothing moved on its own. This is the assertion the whole change
		// exists for: Awb 4:14 wants the applicant told first, so a person
		// decides.
		const waiting = await showObject(api, 'deadlineInstance', terms.Vergunning)
		expect(String(waiting.endDateCurrent ?? '')).toBe('2026-12-01')

		await api.dispose()
	})

	// @e2e openspec/specs/related-case-linking/spec.md#scenario-accepting-extends-with-the-reason
	test('Accepting moves the waiting term by the offered days', async ({
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		const offer = (
			await listFlowTasks(api, { objectUuid: cases.Vergunning, scope: 'all' })
		).find((row: any) => row?.metadata?.dossiq?.kind === 'term-follow')
		expect(offer, 'no term-follow offer was written').toBeTruthy()
		expect(String(offer.metadata.dossiq.sourceCase)).toBe(cases.Bezwaar)
		expect(Number(offer.metadata.dossiq.daysImpact)).toBe(14)

		const accepted = await api.post(
			`/index.php/apps/${REGISTER}/api/case/${cases.Vergunning}/term-follow/${offer.uuid ?? offer.id}/accept`,
			{ headers: { requesttoken: token } },
		)
		// The engine task is addressed by its uuid; its numeric `id` is the
		// row id and answers 404 'That offer no longer exists.'
		expect(
			accepted.ok(),
			`accept -> ${accepted.status()} ${await accepted.text()}`,
		).toBeTruthy()

		await expect
			.poll(
				async () =>
					String(
						(await showObject(api, 'deadlineInstance', terms.Vergunning))
							.endDateCurrent ?? '',
					),
				{
					timeout: 30_000,
					message: 'Accepting the offer did not move the waiting term',
				},
			)
			.toBe('2026-12-15')

		await api.dispose()
	})
})
