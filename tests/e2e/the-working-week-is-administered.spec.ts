/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every working-day answer in this app comes from the administered calendar.
 *
 * WHY THIS IS AN E2E AND NOT ONLY A UNIT TEST. The unit suite proves the
 * decision: handed a calendar reader, `WorkingDayCalculator` asks it. What it
 * cannot prove is that the container ever injects one. The reader is an
 * optional constructor argument, deliberately, so that an instance without
 * OpenRegister still computes dates. That same default means a container that
 * fails to wire it leaves every unit assertion green while every deadline in
 * production goes on being computed from a list nobody administers.
 *
 * 🔑 THE FIXTURE DATE IS THE ONE THE TWO LISTS DISAGREE ABOUT. Both the
 * administered `nl-national` calendar and the built-in Dutch list skip
 * Nieuwjaarsdag and both Kerstdagen, so a term across either proves nothing:
 * the answer is the same whichever list decided. They differ on ONE day.
 * Dossiq's built-in list holds 5 May, Bevrijdingsdag, and the seeded calendar
 * does not, because most Dutch employers do not close on it every year and
 * the organisation that does says so on its own calendar.
 *
 * So a case received on Monday 3 May 2027 on a type whose statutory term
 * counts five working days has that term end on different days per list:
 * Tuesday 11 May from the administered calendar, Wednesday 12 May from the
 * built-in list (Ascension Day, 6 May, is closed on both). One assertion, and
 * it can only pass one way.
 *
 * NOTHING HERE WRITES TO A CALENDAR. The openregister suite seeds its own
 * calendar rather than editing `nl-national`, which every other suite reads,
 * and this spec keeps to that by choosing a date that discriminates without
 * any seeding at all.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
} from './helpers/fixtures.ts'
import { unprivilegedContext } from './helpers/principals.ts'
import { expectRefused, NO_PERMISSION } from './helpers/refusals.ts'

/** The term's length, in working days. */
const WORKING_DAYS = 5

/** Monday, and the Wednesday of that week is 5 May. */
const RECEIVED = '2027-05-03'

/**
 * Five working days on, with 5 May worked: 4, 5, 7, 10 and 11 May. Thursday
 * 6 May 2027 is Ascension Day (Easter is 28 March 2027), a closure on every
 * Dutch calendar, so the fifth working day is Tuesday 11 May.
 */
const ADMINISTERED_DEADLINE = '2027-05-11'

/** Five working days on, with 5 May treated as a closure too: 4, 7, 10, 11 and 12 May. */
const BUILT_IN_DEADLINE = '2027-05-12'

test.describe('The working week is the administered one', () => {
	test.setTimeout(180_000)

	let api: APIRequestContext
	let token = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e openspec/specs/termijnbewaking-schemas/spec.md#every-working-day-answer-reads-the-administered-calendar
	test('a working-day term counts 5 May, because the calendar does', async () => {
		// A complaint is a case of its case type now (complaints-are-a-case-type),
		// and the /api/complaints door this used is gone. The same wiring is
		// reached through the case: a case type whose statutory term counts
		// working days, and a case received on the Monday. The created-case
		// listener starts the term from receipt and counts it on the calendar.
		const machine = await seedStateMachine(api, token)
		const caseType = await showObject(api, 'caseType', machine.caseTypeId)
		await createObject(api, token, 'deadlineDefinition', {
			caseType: String(caseType.identifier),
			legalBasis: 'Awb 6:9',
			validFrom: '2026-01-01',
			standardDurationDays: WORKING_DAYS,
			countingMode: 'workingDays',
		})

		const filed = await seedCase(api, token, {
			title: `${RUN_PREFIX} werkweek`,
			caseType: machine.caseTypeId,
			registrationDate: `${RECEIVED}T10:00:00+02:00`,
		})

		let deadline = ''
		await expect
			.poll(
				async () => {
					const terms = await listObjects(api, 'deadlineInstance', {
						case: objectId(filed),
					})
					deadline = String(terms[0]?.endDateCalculated ?? '').slice(0, 10)
					return deadline
				},
				{ timeout: 30_000, message: 'the case starts its statutory term' },
			)
			.not.toBe('')

		expect(
			deadline,
			`the term landed on ${deadline}. ${BUILT_IN_DEADLINE} means the built-in list `
				+ 'decided and the administered calendar was never asked, which is the wiring '
				+ 'this spec exists to catch',
		).toBe(ADMINISTERED_DEADLINE)
	})

	// @e2e openspec/specs/termijnbewaking-schemas/spec.md#every-working-day-answer-reads-the-administered-calendar
	test('an ordinary user cannot change the calendar everyone is counted against', async ({
		playwright,
		baseURL,
	}) => {
		// The least privileged principal that should be refused. The calendar
		// decides statutory deadlines for every case on the instance, and the
		// working-calendar schema grants create and update to admin alone. A
		// permission asserted only as an admin success is not asserted.
		//
		// 🔴 AND IT HAS TO BE AN ACCOUNT THAT EXISTS. This reached for
		// `NC_USER ?? 'user1'`, and `user1` is nobody: `ci-seed.sh` provisions
		// `E2E_USER_NAME` (default `e2euser`) and then refuses to continue
		// unless that account holds no admin group. So the 4xx asserted below
		// was "no such user", which reads exactly the same as the "this user
		// may not" it was meant to prove, and would have read the same with no
		// permission check at all. `unprivilegedContext` is the seeded
		// ordinary account, and it also brings an EMPTY cookie jar: without
		// one the admin's captured session rides along beside the basic
		// credentials and Nextcloud answers from the session.
		const asUser = await unprivilegedContext(playwright, String(baseURL))

		const refused = await asUser.post(
			'/index.php/apps/openregister/api/objects/flow-timers/working-calendar',
			{
				headers: { 'Content-Type': 'application/json' },
				data: {
					slug: `${RUN_PREFIX.toLowerCase()}-by-a-user`,
					title: 'Written by someone who may not',
					workingWeekdays: [1, 2, 3, 4, 5, 6, 7],
					hoursPerWorkingDay: 8,
				},
			},
		)

		// THE MEASURED ANSWER. OpenRegister refuses this write with
		// `403 {"error":"User '<uid>' does not have permission to 'create'
		// objects in schema 'Working calendar'"}`, and the assertion names
		// both the status and the reason. `>= 400` also passes on the 401 a
		// missing account answers, which is the failure this test was
		// actually reporting.
		await expectRefused(
			refused,
			NO_PERMISSION,
			'an ordinary user writing the working calendar every deadline is counted against',
		)

		await asUser.dispose()
	})
})
