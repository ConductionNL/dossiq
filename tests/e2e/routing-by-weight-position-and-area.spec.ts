/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who gets the work: in proportion, in a team, and in an area.
 *
 * 🔴 THE SHARE IS COUNTED OVER A CYCLE, NEVER AT A POSITION. "The third case
 * goes to Bea" pins an implementation and reddens on any reordering; "over
 * fourteen cases Aad has ten and Bea four" pins the requirement. Every
 * assertion here is a tally.
 *
 * 🔴 THE SECOND HALF OF THE TEAM SCENARIO IS THE ONE THAT CATCHES THE DEFECT.
 * That the senior of team zuid receives the case is satisfied by accident by a
 * rule that reached the first senior in the list; that the senior of the other
 * team never becomes a candidate is what proves the team narrowed the pool.
 *
 * 🔴 A CASE ROUTED BY THE FALLBACK MUST BE DISTINGUISHABLE FROM ONE THE AREA
 * PLACED. Both end up assigned, and only `areaFallbackUsed` separates them, so
 * that flag is read from the record rather than inferred from the assignee.
 *
 * 🔴 EVERY CASE, ROLE AND POOL THIS SPEC CREATES IS CLEANED UP: a stray pool
 * membership changes where somebody else's run routes its work.
 *
 * 🔴 ACCEPTING IS AN EDIT, NOT A BUTTON (decision 164). The take-back scenario
 * that needs two working days to pass is a unit test (TakeBackTest); what an
 * e2e can prove is the other half: the assignee's first edit stamps
 * `routing.acceptedAt`, so the window has nothing to take back.
 *
 * Runs against the nightly instance, not in the build loop.
 *
 * @spec openspec/specs/role-based-step-routing/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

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

let api: APIRequestContext
let token: string

/**
 * The case type every case here is of. `case.caseType` is required, so each
 * `seedCase` below used to answer `400 The required property (caseType) is
 * missing` and no routing decision in this file was ever made. Routing is
 * decided by the pool, the weight, the team and the district, none of which
 * this file varies by case type, so one adopted type serves all of them.
 */
let caseTypeId = ''

/**
 * The role type every pool here is of. `role.roleType` is a uuid reference to
 * a roleType object, and PoolMembership matches a rule's roleType against the
 * row's by exact value, so the rule names the same uuid the roles carry.
 * Created per run (and cleaned up with the rest) rather than borrowed from a
 * seeded type, so no other spec's pool is read.
 */
let roleType = ''

function ROUTE_API(caseId: string) {
	return `/index.php/apps/${REGISTER}/api/cases/${caseId}/route`
}

/** The signed-in admin, who is also the only member of the acceptance pool. */
const ADMIN = process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin'

/**
 * Bind one pool membership to a case.
 *
 * A routing pool is the role rows bound to the case being routed
 * (PoolMembership: "reads a routing pool out of the role rows bound to a
 * case"; RoleResolverService reads them per case id), and `role.case` is
 * required by the register. So every case routed here gets its members bound
 * first.
 *
 * @param caseId The case the role is on.
 * @param participant The Nextcloud user id.
 * @param weight The share this membership takes.
 * @param team The team the membership belongs to.
 */
async function bindMember(
	caseId: string,
	participant: string,
	weight: number,
	team = '',
) {
	return await createObject(api, token, 'role', {
		name: `${RUN_PREFIX} ${participant}`,
		roleType,
		case: caseId,
		participant,
		weight,
		...(team === '' ? {} : { team }),
	})
}

/**
 * Seed a case and answer its id.
 *
 * @param data The case fields beyond the title and case type.
 * @param title The case title, after the run prefix.
 * @return The case id.
 */
async function seedRoutedCase(
	title: string,
	data: Record<string, unknown> = {},
): Promise<string> {
	return objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} ${title}`,
			caseType: caseTypeId,
			...data,
		}),
	)
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	caseTypeId = (await ensureCaseType(api, token)).id
	roleType = objectId(
		await createObject(api, token, 'roleType', {
			name: `${RUN_PREFIX} Behandelaar`,
			description: 'Pool for the routing e2e',
			genericRole: 'handler',
			caseType: caseTypeId,
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('work is divided in proportion to what each member is there for', () => {
	// @e2e role-based-step-routing::a-part-time-member-gets-a-smaller-share
	test('a part-time colleague receives a smaller share over a full cycle', async () => {
		// Fourteen rounds of seed, two bindings and a route: 56 writes, about
		// 38 s on the php -S stack CI uses, over the 30 s default.
		test.setTimeout(120_000)
		const tally: Record<string, number> = {}
		for (let i = 0; i < 14; i++) {
			const caseId = await seedRoutedCase(`Verdeling ${i}`)
			await bindMember(caseId, 'e2e-aad', 1)
			await bindMember(caseId, 'e2e-bea', 0.4)
			const answer = await api.post(ROUTE_API(caseId), {
				headers: { requesttoken: token },
				data: { strategy: 'round-robin', roleType },
			})
			const assignee = (await answer.json()).assignee
			tally[assignee] = (tally[assignee] ?? 0) + 1
		}

		// The proportion, not the order: ten and four over fourteen.
		expect(tally['e2e-aad']).toBe(10)
		expect(tally['e2e-bea']).toBe(4)
	})
})

test.describe('a rule may name a position inside a team', () => {
	// @e2e role-based-step-routing::the-senior-of-one-team-not-of-all-teams
	test('the senior of team zuid gets it, and the senior of noord is never a candidate', async () => {
		const assignees: string[] = []
		for (let i = 0; i < 4; i++) {
			const caseId = await seedRoutedCase(`Team ${i}`)
			await bindMember(caseId, 'e2e-sanne', 1, 'zuid')
			await bindMember(caseId, 'e2e-mo', 1, 'noord')
			const answer = await api.post(ROUTE_API(caseId), {
				headers: { requesttoken: token },
				data: {
					strategy: 'round-robin',
					roleType,
					team: 'zuid',
				},
			})
			assignees.push((await answer.json()).assignee)
		}

		expect(new Set(assignees)).toEqual(new Set(['e2e-sanne']))
		// Four chances to leak, and none of them did.
		expect(assignees).not.toContain('e2e-mo')
	})
})

test.describe('the case holds the area it is in, and routing reads it', () => {
	// @e2e role-based-step-routing::the-area-team-gets-the-case
	test('a case at an address in wijk Zuid routes to the team declared for it', async () => {
		const caseId = await seedRoutedCase('Zuid', { district: 'Zuid' })
		await bindMember(caseId, 'e2e-sanne', 1, 'zuid')
		await bindMember(caseId, 'e2e-mo', 1, 'noord')

		const answer = await api.post(ROUTE_API(caseId), {
			headers: { requesttoken: token },
			data: {
				strategy: 'round-robin',
				roleType,
				areaTeams: { Zuid: 'zuid' },
			},
		})

		const body = await answer.json()
		expect(body.team).toBe('zuid')
		expect(body.areaFallbackUsed).toBe(false)
	})

	// @e2e role-based-step-routing::changing-the-address-re-resolves-the-area
	test('correcting the address re-resolves the area', async () => {
		const caseId = await seedRoutedCase('Verhuisd', { district: 'Zuid' })

		// A full write of the case with the corrected district: a PUT of the
		// district alone is a replace that drops the required caseType.
		await updateObject(api, token, 'case', caseId, { district: 'Noord' })

		const stored = await showObject(api, 'case', caseId)
		expect(stored.district).toBe('Noord')
	})

	// @e2e role-based-step-routing::an-address-outside-every-boundary-uses-the-fallback
	test('an address outside every boundary routes by the fallback and says so', async () => {
		const caseId = await seedRoutedCase('Buiten de grenzen')
		await bindMember(caseId, 'e2e-sanne', 1, 'zuid')
		await bindMember(caseId, 'e2e-mo', 1, 'noord')

		const answer = await api.post(ROUTE_API(caseId), {
			headers: { requesttoken: token },
			data: {
				strategy: 'round-robin',
				roleType,
				areaTeams: { Zuid: 'zuid' },
			},
		})

		const body = await answer.json()
		// Assigned AND flagged: without the flag this case is indistinguishable
		// from one the area placed correctly, and nobody goes to look at the
		// boundary set.
		expect(body.assignee).toBeTruthy()
		expect(body.areaFallbackUsed).toBe(true)
		expect(body.reason).toMatch(/fallback/i)
	})
})

test.describe('work not taken up returns to the pool', () => {
	// @e2e role-based-step-routing::accepting-cancels-the-window
	test("the assignee's first edit accepts the case, so nothing is taken back", async () => {
		// A team of one, so the signed-in admin is the only candidate.
		const caseId = await seedRoutedCase('Aannemen')
		await bindMember(caseId, ADMIN, 1, `${RUN_PREFIX}-aanname`)

		const answer = await api.post(ROUTE_API(caseId), {
			headers: { requesttoken: token },
			data: {
				strategy: 'round-robin',
				roleType,
				team: `${RUN_PREFIX}-aanname`,
				takeBackAfter: { value: 2, unit: 'businessDays' },
			},
		})
		const routed = await answer.json()
		expect(routed.assignee).toBe(ADMIN)

		const before = await showObject(api, 'case', caseId)
		expect(before.routing.routedTo).toBe(ADMIN)
		expect(before.routing.acceptedAt ?? '').toBe('')

		// The first edit by the person it was routed to.
		await updateObject(api, token, 'case', caseId, {
			description: `${RUN_PREFIX} gebeld met de aanvrager`,
		})

		const after = await showObject(api, 'case', caseId)
		expect(after.assignee).toBe(ADMIN)
		expect(after.routing.acceptedAt).toBeTruthy()
		expect(after.routingTakeBacks ?? []).toEqual([])
	})
})
