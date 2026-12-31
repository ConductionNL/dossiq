/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Terms that are not one number on one case type.
 *
 * Three ordinary situations did not fit the old shape, and each one needs a
 * live register to show: a first response whose overrun is stored as a number,
 * one case type carrying two municipalities' agreed norms, and a clock that
 * stops while the case is not ours to move.
 *
 * WHAT IS ASSERTED IS WHAT WAS STORED, not what a page says. The overrun, the
 * resolution and the suspension are all numbers and words on objects, and they
 * are read back through the API in the language nobody has to translate.
 */

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'

let caseTypeId = ''
let caseTypeSlug = ''

/** The definitions seeded for this run, by the rule they declare. */
const definitions: Record<string, string> = {}

/** The cases seeded for this run. */
const cases: Record<string, string> = {}

test.describe('A term is more than one number on one case type', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		const caseType = await ensureCaseType(api, token)
		caseTypeId = caseType.id
		// The slug, not the uuid: `deadlineDefinition.caseType` is declared a
		// plain string naming the zaaktype, unlike `case.caseType`. This used
		// to read `caseType.slug ?? caseType.identifier ?? ''` off a helper
		// that returned neither, so every definition here was written with an
		// empty binding and refused with "The required property (caseType) is
		// missing".
		caseTypeSlug = caseType.identifier

		const define = async (key: string, fields: Record<string, unknown>) => {
			const row = await createObject(api, token, 'deadlineDefinition', {
				caseType: caseTypeSlug,
				legalBasis: 'AWB 4:13',
				validFrom: '2026-01-01',
				...fields,
			})
			definitions[key] = objectId(row)
		}

		// The case type's own term, and two municipalities that agreed their own.
		await define('general', { standardDurationDays: 56 })
		await define('alkmaar', {
			organisation: `${RUN_PREFIX}-alkmaar`,
			standardDurationDays: 42,
		})
		await define('bergen', {
			organisation: `${RUN_PREFIX}-bergen`,
			standardDurationDays: 28,
		})
		// The first-response promise: five calendar days from the start.
		await define('firstResponse', {
			kind: 'firstResponse',
			standardDurationDays: 5,
			countingMode: 'calendarDays',
		})

		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e openspec/specs/termijnbewaking-schemas/spec.md#a-missed-first-response-stores-how-late-it-was
	// @e2e openspec/specs/termijnbewaking-schemas/spec.md#a-met-first-response-is-recorded-too
	test('A missed first response stores how late it was, and a met one is recorded too', async ({
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		// The outcome is a SYSTEM write (readOnly fields, REQ-TCF-01): the
		// first mail a worker sends the requester records it. So the test
		// does the act, it does not write the outcome.
		const dayOffset = (days: number): string => {
			const at = new Date()
			at.setUTCDate(at.getUTCDate() + days)
			return at.toISOString().slice(0, 10)
		}
		const requester = (key: string): string =>
			`${RUN_PREFIX.toLowerCase()}-${key}@example.org`
		const seed = async (key: string, startDate: string) => {
			const row = await seedCase(api, token, {
				title: `${RUN_PREFIX} eerste reactie ${key}`,
				caseType: caseTypeId,
				startDate,
				email: requester(key),
			})
			cases[key] = objectId(row)
		}
		const reply = async (key: string) => {
			const res = await api.post(
				`/index.php/apps/${REGISTER}/api/email/${cases[key]}/send`,
				{
					headers: {
						requesttoken: token,
						'OCS-APIRequest': 'true',
						'Content-Type': 'application/json',
					},
					data: {
						to: requester(key),
						subject: `${RUN_PREFIX} reactie`,
						body: 'Wij hebben uw verzoek in behandeling.',
					},
				},
			)
			// Case mail leaves through a Nextcloud Mail account (503
			// mail-account-unavailable without one). A rig without one cannot
			// send, and an unsent mail is no response: that is the rig, not
			// the term.
			test.skip(
				!res.ok(),
				`the case mail was not sent (${res.status()}: ${(await res.text()).slice(0, 160)}); this rig has no Nextcloud Mail account for case mail`,
			)
		}

		// Started 20 days ago against a 5-day promise: due 15 days ago at
		// 23:59:59, so a reply today is 14 whole days late.
		await seed('late', dayOffset(-20))
		await seed('ontime', dayOffset(0))
		await reply('late')
		await reply('ontime')

		const late = await showObject(api, 'case', cases.late)
		expect(String(late.firstResponseStatus)).toBe('missed')
		// 🔴 THE SIZE, NOT THE FACT. A pass rate cannot tell a day from three
		// weeks, and those are different problems with different fixes.
		expect(Number(late.firstResponseOverrunDays)).toBe(14)

		const ontime = await showObject(api, 'case', cases.ontime)
		expect(String(ontime.firstResponseStatus)).toBe('met')
		expect(Number(ontime.firstResponseOverrunDays ?? 0)).toBe(0)

		// And both are reportable from what was stored.
		const report = await api.get(
			`/index.php/apps/${REGISTER}/api/deadlines/reports/first-response`,
		)
		expect(report.ok()).toBeTruthy()
		const body = await report.json()
		expect(Number(body.missed)).toBeGreaterThanOrEqual(1)
		expect(Number(body.met)).toBeGreaterThanOrEqual(1)

		await api.dispose()
	})

	// @e2e openspec/specs/termijnbewaking-schemas/spec.md#one-case-type-two-municipal-norms
	// @e2e openspec/specs/termijnbewaking-schemas/spec.md#a-disputed-date-can-be-explained
	test('One case type carries two municipal norms, and each case says which it got', async ({
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		const open = async (key: string, organisation: string) => {
			const row = await seedCase(api, token, {
				title: `${RUN_PREFIX} norm ${key}`,
				caseType: caseTypeId,
				competentAuthority: organisation,
				startDate: new Date().toISOString().slice(0, 10),
			})
			cases[key] = objectId(row)
		}

		await open('alkmaar', `${RUN_PREFIX}-alkmaar`)
		await open('bergen', `${RUN_PREFIX}-bergen`)

		const termOf = async (caseId: string) => {
			const rows = await api.get(
				`/index.php/apps/openregister/api/objects/${REGISTER}/deadlineInstance?case=${caseId}&_limit=5`,
			)
			expect(rows.ok()).toBeTruthy()
			return ((await rows.json())?.results ?? [])[0]
		}

		await expect
			.poll(async () => (await termOf(cases.alkmaar))?.resolvedFrom ?? '', {
				timeout: 60_000,
				message: 'The term of the Alkmaar case never resolved',
			})
			.toBe('organisation')

		const alkmaar = await termOf(cases.alkmaar)
		const bergen = await termOf(cases.bergen)

		// Two norms, two end dates, one case type and no duplication.
		expect(String(alkmaar.endDateCurrent)).not.toBe(
			String(bergen.endDateCurrent),
		)

		// 🔴 THE EXPLANATION IS A COPY, NOT A POINTER. A term somebody disputes
		// has to be explainable a year later, and the configuration will have
		// changed by then, so the snapshot carries the numbers it was made from.
		expect(String(alkmaar.resolutionSnapshot?.organisation)).toBe(
			`${RUN_PREFIX}-alkmaar`,
		)
		expect(Number(alkmaar.resolutionSnapshot?.durationDays)).toBe(42)
		expect(Number(bergen.resolutionSnapshot?.durationDays)).toBe(28)

		await api.dispose()
	})

	// @e2e openspec/specs/termijnbewaking-schemas/spec.md#the-clock-stops-while-the-case-sits-with-an-adviser
	test('The clock stops while the case sits outside the statuses its term runs in', async ({
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		// `case.status` is a statusType uuid and TermStatusClock compares it to
		// `runsInStatuses` as given, so both name real statuses by uuid (the
		// names this test used were never statuses at all).
		//
		// A THROWAWAY CASE TYPE, not the adopted one: the adopted type ships
		// its own statutory definition (omgevingsvergunning: Ow 16.64), which
		// declares no running statuses and is the one the clock reads, so a
		// declaration made on this run's definition never reached it.
		const suffix = Math.floor(Math.random() * 1e6)
		const slug = `${RUN_PREFIX.toLowerCase()}-klok-${suffix}`
		const clockType = objectId(
			await createObject(api, token, 'caseType', {
				title: `${RUN_PREFIX} Klok ${suffix}`,
				identifier: slug,
				description: 'Throwaway caseType for the status-clock e2e.',
				processingDeadline: 'P56D',
				isDraft: false,
			}),
		)
		const status = async (name: string, order: number) =>
			objectId(
				await createObject(api, token, 'statusType', {
					name: `${RUN_PREFIX} ${name}`,
					caseType: clockType,
					order,
					isFinal: false,
				}),
			)
		const received = await status('Ontvangen', 1)
		const running = await status('In behandeling', 2)
		const outside = await status('Bij adviseur', 3)

		// A case's status moves on OpenRegister's edges (dossiq#8543): a case
		// type with no active workflow template has no moves at all, so the
		// type starts its cases in Ontvangen and its template draws the way in,
		// out to the adviser and back.
		await updateObject(api, token, 'caseType', clockType, {
			initialStatus: received,
		})
		await createObject(api, token, 'workflowTemplate', {
			title: `${RUN_PREFIX} Klok workflow ${suffix}`,
			caseType: clockType,
			isActive: true,
			isDraft: false,
			version: 1,
			transitions: JSON.stringify([
				{
					id: 't1',
					label: 'In behandeling nemen',
					fromStatus: received,
					toStatus: running,
					guards: [],
				},
				{
					id: 't2',
					label: 'Naar adviseur',
					fromStatus: running,
					toStatus: outside,
					guards: [],
				},
				{
					id: 't3',
					label: 'Terug van adviseur',
					fromStatus: outside,
					toStatus: running,
					guards: [],
				},
			]),
		})

		// The term declares where its clock runs. Only that declaration turns a
		// status move into a suspension; without it the clock ran everywhere.
		await createObject(api, token, 'deadlineDefinition', {
			caseType: slug,
			legalBasis: 'Awb 4:13',
			validFrom: '2026-01-01',
			standardDurationDays: 56,
			runsInStatuses: [running],
		})

		const row = await seedCase(api, token, {
			title: `${RUN_PREFIX} klok`,
			caseType: clockType,
			status: running,
			startDate: new Date().toISOString().slice(0, 10),
		})
		cases.clock = objectId(row)

		const moveTo = async (status: string) => {
			const moved = await api.patch(
				`/index.php/apps/openregister/api/objects/${REGISTER}/case/${cases.clock}`,
				{
					headers: {
						requesttoken: token,
						'Content-Type': 'application/json',
					},
					data: { status },
				},
			)
			expect(
				moved.ok(),
				`move to ${status} -> ${moved.status()} ${await moved.text()}`,
			).toBeTruthy()
		}

		await moveTo(outside)

		const stopped = async () => {
			const rows = await api.get(
				`/index.php/apps/openregister/api/objects/${REGISTER}/deadlineInstance?case=${cases.clock}&_limit=5`,
			)
			const instance = ((await rows.json())?.results ?? [])[0]
			return instance?.clockStoppedByStatus === true
		}

		await expect
			.poll(stopped, {
				timeout: 60_000,
				message: 'Leaving the running statuses did not stop the clock',
			})
			.toBe(true)

		// And coming back starts it again.
		await moveTo(running)

		await expect
			.poll(stopped, {
				timeout: 60_000,
				message: 'Coming back did not start the clock again',
			})
			.toBe(false)

		await api.dispose()
	})
})
