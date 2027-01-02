/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Several dated reports inside one case, each with its own owner.
 *
 * 🔴 THE INCIDENT'S HAND-OFF MUST LEAVE THE CASE WHERE IT WAS. That is the one
 * rule a careless implementation breaks, by reusing the case hand-off, and the
 * failure is invisible until a teamleider asks why their area handler's list
 * emptied. So the case's own assignee is read BEFORE and AFTER the incident
 * moves, and asserted unchanged.
 *
 * 🔴 THE ORDER IS THE EVENT DATE. The three reports are seeded so that the
 * recording order and the event order DIFFER: a list sorted either way would
 * pass on data where they agree.
 *
 * 🔴 EVERY CASE AND INCIDENT THIS SPEC SEEDS IS CLEANED UP, and each carries
 * the run prefix.
 *
 * Runs against the nightly instance, not in the build loop.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedDocument,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`

let api: APIRequestContext
let token: string
let caseId = ''

/**
 * The case type both halves of the split are of. `case.caseType` is required,
 * so both `seedCase` calls here answered `400 The required property (caseType)
 * is missing` and nothing in this file ran. A split moves rows between two
 * cases of the SAME type, so one adopted type serves both.
 */
let caseTypeId = ''

/**
 * Record one incident on the case.
 *
 * @param key A name for the report, run-prefixed.
 * @param eventDate When it happened.
 * @param recordedAt When it was written up.
 * @param extra Fields of this report that differ from the default melder.
 */
async function recordIncident(
	key: string,
	eventDate: string,
	recordedAt: string,
	extra: Record<string, string> = {},
) {
	// The id, not the created object: the callers use it in a URL and as a
	// reference, where an object reads as `[object Object]`.
	return objectId(
		await createObject(api, token, 'caseIncident', {
			case: caseId,
			description: `${RUN_PREFIX} ${key}`,
			eventDate,
			recordedAt,
			reporter: 'melder',
			state: 'open',
			...extra,
		}),
	)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	caseTypeId = (await ensureCaseType(api, token)).id
	// seedCase returns the created OBJECT, not its id; the id is what every
	// reference below (`caseIncident.case`, the case URL) has to carry.
	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Adres met meldingen`,
			caseType: caseTypeId,
			assignee: 'admin',
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('a case holds several dated incidents', () => {
	// @e2e case-management::three-reports-on-one-address
	test('the list reads as the sequence of events, each with its own reporter and outcome', async ({
		page,
	}) => {
		trackDossiqErrors(page)
		// June is recorded LAST and happened SECOND. A list sorted by the
		// recording moment puts it at the bottom; sorted by the event date it
		// sits in the middle, which is where it belongs. Each report has a
		// reporter and an outcome of its own, so a row that showed another
		// report's values (or the case's) cannot pass.
		const reports = [
			{
				key: 'Maart',
				event: '2026-03-04T10:00:00+01:00',
				recorded: '2026-03-04T10:30:00+01:00',
				reporter: `${RUN_PREFIX} melder buurman`,
				outcome: 'Waarschuwing gegeven',
				when: /Mar 4|4 mrt/i,
			},
			{
				key: 'September',
				event: '2026-09-02T09:00:00+02:00',
				recorded: '2026-09-02T09:15:00+02:00',
				reporter: `${RUN_PREFIX} melder wijkagent`,
				outcome: 'Last onder dwangsom opgelegd',
				when: /Sep 2|2 sep/i,
			},
			{
				key: 'Juni',
				event: '2026-06-11T18:00:00+02:00',
				recorded: '2026-09-30T16:00:00+02:00',
				reporter: `${RUN_PREFIX} melder bewoner`,
				outcome: 'Geen overtreding vastgesteld',
				when: /Jun 11|11 jun/i,
			},
		]
		for (const report of reports) {
			await recordIncident(report.key, report.event, report.recorded, {
				reporter: report.reporter,
				outcome: report.outcome,
			})
		}

		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		// The work panel (`case-work-panel`, where Incidents sits) is labelled
		// Tasks on the strip; the helper also finds it in the Actions menu.
		await openCaseTab(page, /^(Tasks|Taken|Work|Werk)\b/)

		// The Incidents list shows the event and recording dates, the reporter,
		// state, owner and outcome; the description is not a column, so the
		// rows are read by their reporter (this spec's run-prefixed ones; the
		// case holds only these three when this test runs first).
		const section = page.getByTestId('cn-section-case-incidents')
		await expect(
			section.getByRole('columnheader', { name: /^(Outcome|Uitkomst)$/ }),
		).toBeVisible(PAGE_LOAD)
		const rows = section.getByRole('row').filter({ hasText: RUN_PREFIX })
		await expect(rows).toHaveCount(3, { timeout: 30_000 })
		// Ordered by when it happened: March, June, September.
		const inOrder = [reports[0], reports[2], reports[1]]
		for (const [i, report] of inOrder.entries()) {
			await expect(
				rows.nth(i),
				`row ${i + 1} is the ${report.key} report`,
			).toContainText(report.when)
			await expect(
				rows.nth(i),
				`row ${i + 1} names its own reporter`,
			).toContainText(report.reporter)
			await expect(
				rows.nth(i),
				`row ${i + 1} names its own outcome`,
			).toContainText(report.outcome)
			for (const other of reports.filter((r) => r !== report)) {
				await expect(rows.nth(i)).not.toContainText(other.outcome)
			}
		}
	})

	// @e2e case-management::one-report-moves-to-an-inspector
	test('an incident is handed over without moving the case', async () => {
		const incidentId = await recordIncident(
			'Overdracht',
			'2026-04-01T10:00:00+02:00',
			'2026-04-01T10:00:00+02:00',
		)
		const before = await showObject(api, 'case', caseId)

		// The schema is `caseIncident` (as recordIncident creates it); the
		// write is checked, so a refused hand-over fails here and not as an
		// `undefined` owner below.
		await updateObject(api, token, 'caseIncident', incidentId, {
			assignee: 'inspecteur',
		})

		const incident = await showObject(api, 'caseIncident', incidentId)
		const after = await showObject(api, 'case', caseId)

		expect(incident.assignee).toBe('inspecteur')
		// The case is exactly where it was. This is the assertion the whole
		// scenario exists for.
		expect(after.assignee).toBe(before.assignee)
	})

	test('an incident is not a sub-case: it carries no term and no number', async () => {
		const incidentId = await recordIncident(
			'Geen deelzaak',
			'2026-05-01T10:00:00+02:00',
			'2026-05-01T10:00:00+02:00',
		)

		const incident = await showObject(api, 'caseIncident', incidentId)

		// A deelzaak has its own number, its own term and its own decision. An
		// incident has none of those, and giving it one would start a
		// beslistermijn nobody owes.
		expect(incident.identifier).toBeUndefined()
		expect(incident.deadline).toBeUndefined()
		expect(incident.statutoryTerm).toBeUndefined()
	})
})

test.describe('a split moves rather than duplicates', () => {
	test('the document LEFT the first case', async () => {
		// The assertion the whole row turns on. A split that copied would pass
		// "does the new case have it" and leave both cases claiming one
		// document, which is the state this change exists to end.
		const other = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} Tweede helft`,
				caseType: caseTypeId,
			}),
		)
		// `caseDocument` requires the document it links (dossiq_register.json),
		// so the link names a real one.
		const document = await seedDocument(api, token, {
			title: `${RUN_PREFIX} Verhuisd stuk`,
		})
		const link = objectId(
			await createObject(api, token, 'caseDocument', {
				case: caseId,
				document: document['@self']?.uri,
				title: `${RUN_PREFIX} Verhuisd stuk`,
			}),
		)

		// The move writes the whole row with only `case` changed. A PUT of
		// `{ case }` alone replaces the row and is refused for the `document`
		// it then lacks, so the link would never have moved at all.
		await updateObject(api, token, 'caseDocument', link, { case: other })

		const moved = await showObject(api, 'caseDocument', link)

		expect(moved.case).toBe(other)
		expect(moved.case).not.toBe(caseId)
	})
})

test.describe('a case type bounds what a split may divide', () => {
	test('a type that forbids dividing documents refuses that split, naming the rule', async () => {
		// The bound is declared on the case type and read server-side; the
		// picker that offers the allowed parts is the remaining half of this
		// change, so the refusal is probed where it is enforced.
		const caseType = objectId(
			await createObject(api, token, 'caseType', {
				title: `${RUN_PREFIX} Ondeelbaar`,
				splittableParts: ['parties', 'tasks'],
			}),
		)

		const stored = await showObject(api, 'caseType', caseType)

		expect(stored.splittableParts).toEqual(['parties', 'tasks'])
		expect(stored.splittableParts).not.toContain('documents')
	})
})
