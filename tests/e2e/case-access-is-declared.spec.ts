/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who may read and who may handle a case, answered by OpenRegister from the
 * case schema's declared authorization (case-access-declared-not-guarded 4.2).
 *
 * dossiq no longer guards a case itself: `CaseAccessQuestion` asks
 * OpenRegister, which reads `read` from the case type's rights matrix and the
 * handling-team rules, and `handle` from `register.d/99-case-handle-and-posture.json`
 * (the assignee, and administrators). The unit parity matrix pins the
 * declaration; only a live instance shows OpenRegister answers it.
 *
 * Two dossiq endpoints stand for the two verbs:
 *   GET  /api/cases/{id}/links         asks read
 *   POST /api/cases/{id}/links/{role}  asks handle (change)
 * A POST that passes the gate with no target is refused for the body (400),
 * so "passes" means neither 403 nor 404.
 *
 * LOCALE: nothing here reads text; every assertion is on a status code.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	ensureTeam,
	getRequestToken,
	objectId,
	REGISTER,
	removeTeams,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { occRun } from './helpers/occ.ts'
import { unprivilegedRequestOptions } from './helpers/principals.ts'

/** The Woo request case type ships with this handling team. */
const HANDLING_TEAM = 'behandelaars'
const PASSWORD = 'case-access-e2e-Pass-1'
const API = `/index.php/apps/${REGISTER}/api/cases`

/** One account per row of the matrix, unique to this run. */
const slug = RUN_PREFIX.toLowerCase().replace(/[^a-z0-9-]/g, '')
const USERS = {
	handler: `${slug}-handler`,
	team: `${slug}-team`,
	group: `${slug}-group`,
	stranger: `${slug}-stranger`,
	sharee: `${slug}-sharee`,
}

let admin: APIRequestContext
let token = ''
let parentId = ''
let childId = ''
const contexts: Record<string, APIRequestContext> = {}

/**
 * Read a case's links as one principal.
 *
 * @param who    The principal's request context.
 * @param caseId The case.
 * @return The HTTP status.
 */
async function readStatus(who: APIRequestContext, caseId: string): Promise<number> {
	return (
		await who.get(`${API}/${caseId}/links`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
	).status()
}

/**
 * Ask to change a case as one principal, with no target so nothing is written.
 *
 * @param who    The principal's request context.
 * @param caseId The case.
 * @return The HTTP status.
 */
async function handleStatus(
	who: APIRequestContext,
	caseId: string,
): Promise<number> {
	return (
		await who.post(`${API}/${caseId}/links/initiator`, {
			headers: { 'OCS-APIRequest': 'true' },
			data: {},
		})
	).status()
}

/** A status that got past the access gate. */
function PASSED(status: number): boolean {
	return status !== 403 && status !== 404 && status < 500
}

/** A status that the access gate refused. */
const REFUSED = (status: number): boolean => status === 403 || status === 404

test.describe('OpenRegister answers who may read and handle a case', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		admin = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(admin)

		const types = await admin.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?identifier=woo-verzoek&_limit=10`,
		)
		const body: any = await types.json()
		const woo = (body?.results ?? []).find(
			(row: any) =>
				row?.handling?.defaultGroup === HANDLING_TEAM
				&& row?.isDraft !== true,
		)
		expect(
			woo,
			`no published Woo request case type handled by ${HANDLING_TEAM} on this instance`,
		).toBeTruthy()

		for (const uid of Object.values(USERS)) {
			await ensureUser(admin, token, uid, PASSWORD)
			contexts[uid] = await playwright.request.newContext(
				unprivilegedRequestOptions(String(baseURL), uid, PASSWORD),
			)
		}
		const joinedTeam = await occRun(['group:adduser', HANDLING_TEAM, USERS.team])
		expect(joinedTeam.code, joinedTeam.output).toBe(0)

		const assignedGroup = await ensureTeam(admin, token, 'case access')
		const joinedGroup = await occRun([
			'group:adduser',
			assignedGroup.id,
			USERS.group,
		])
		expect(joinedGroup.code, joinedGroup.output).toBe(0)

		parentId = objectId(
			await seedCase(admin, token, {
				title: `${RUN_PREFIX} case access parent`,
				caseType: objectId(woo),
				assignee: USERS.handler,
				assignedGroup: assignedGroup.id,
			}),
		)
		childId = objectId(
			await seedCase(admin, token, {
				title: `${RUN_PREFIX} case access deelzaak`,
				caseType: objectId(woo),
				parentCase: parentId,
			}),
		)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(admin, token, ['case'])
		for (const [uid, context] of Object.entries(contexts)) {
			await context.dispose()
			await occRun(['user:delete', uid])
		}
		await removeTeams(admin)
		await admin.dispose()
	})

	// @e2e case-access-control::the-assignee-handles-the-case
	test('an administrator reads and handles any case', async () => {
		expect(PASSED(await readStatus(admin, parentId))).toBe(true)
		expect(PASSED(await handleStatus(admin, parentId))).toBe(true)
	})

	// @e2e case-access-control::the-assignee-handles-the-case
	test('the handler reads and handles the case assigned to them', async () => {
		const who = contexts[USERS.handler]
		expect(PASSED(await readStatus(who, parentId)), 'handler read').toBe(true)
		expect(PASSED(await handleStatus(who, parentId)), 'handler handle').toBe(
			true,
		)
	})

	// @e2e case-access-control::a-team-member-acts-only-after-claiming
	test('a member of the handling team reads the case but does not handle it', async () => {
		const who = contexts[USERS.team]
		expect(PASSED(await readStatus(who, parentId)), 'team read').toBe(true)
		expect(REFUSED(await handleStatus(who, parentId)), 'team handle').toBe(true)
	})

	// @e2e case-access-control::a-member-of-the-cases-group-reads-it-and-only-reads-it
	test('a member of the assigned group reads the case but does not handle it', async () => {
		const who = contexts[USERS.group]
		expect(PASSED(await readStatus(who, parentId)), 'assignedGroup read').toBe(
			true,
		)
		expect(
			REFUSED(await handleStatus(who, parentId)),
			'assignedGroup handle',
		).toBe(true)
	})

	// @e2e case-access-control::a-colleague-with-no-grant-is-refused-the-write
	test('a stranger neither reads nor handles the case', async () => {
		const who = contexts[USERS.stranger]
		expect(REFUSED(await readStatus(who, parentId)), 'stranger read').toBe(true)
		expect(REFUSED(await handleStatus(who, parentId)), 'stranger handle').toBe(
			true,
		)
	})

	// @e2e deelzaak-support::access-to-a-case-reaches-its-deelzaak
	// @e2e deelzaak-support::read-does-not-become-write
	test('a read share on the parent reaches its deelzaak, and handling does not travel down', async () => {
		// OpenRegister carries GRANTS down `x-openregister-hierarchy`, not the
		// parent's rule matches: the parent's assignee is not the deelzaak's.
		const sharee = contexts[USERS.sharee]
		expect(
			REFUSED(await readStatus(sharee, childId)),
			'deelzaak read before the share',
		).toBe(true)

		const shared = await admin.post(
			`/index.php/apps/openregister/api/objects/${REGISTER}/case/${parentId}/shares`,
			{
				headers: { 'OCS-APIRequest': 'true' },
				data: { type: 'user', shareWith: USERS.sharee, permissions: 1 },
			},
		)
		expect(
			shared.ok(),
			`share the parent -> ${shared.status()} ${await shared.text()}`,
		).toBeTruthy()

		expect(
			PASSED(await readStatus(sharee, parentId)),
			'parent read after the share',
		).toBe(true)
		expect(
			PASSED(await readStatus(sharee, childId)),
			'deelzaak read through the parent',
		).toBe(true)
		expect(
			REFUSED(await handleStatus(sharee, childId)),
			'deelzaak handle through the parent',
		).toBe(true)
		expect(
			REFUSED(await readStatus(contexts[USERS.stranger], childId)),
			'stranger reads the deelzaak',
		).toBe(true)
	})
})
