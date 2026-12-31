/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who may see a case and who may act on it, asked of OpenRegister through the
 * case schema's declared authorization block (case-access-declared-not-guarded).
 *
 * The matrix of design D-1, live: the administrator and the assignee read and
 * handle; a member of the case's assigned group and a member of its case
 * type's handling team read but do not handle; a stranger does neither. Read
 * is GET /api/cases/{id}/links; handle is POST /api/cases/{id}/links/{role},
 * whose gate answers 403 before the body is looked at, so a caller that passes
 * the gate is told the empty body is wrong (400) instead.
 *
 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureUser } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { occRun } from './helpers/occ.ts'

const TEAM = 'behandelaars'
const STAFF = 'dossiq-medewerkers'
const PASSWORD = 'case-access-e2e-Pass-1'
function name(suffix: string): string {
	return `${RUN_PREFIX.toLowerCase()}-${suffix}`.replace(/[^a-z0-9-]/g, '')
}
const PEOPLE = {
	assignee: name('ass'),
	groupMember: name('grp'),
	teamMember: name('team'),
	stranger: name('str'),
}
const GROUP = name('afdeling')

let api: APIRequestContext
let token = ''
let caseId = ''

/**
 * A request context that speaks as one person, with no session.
 *
 * @param playwright The Playwright module.
 * @param baseURL    The instance under test.
 * @param uid        The account.
 * @param password   Its password.
 * @return The context.
 */
async function as(
	playwright: any,
	baseURL: string,
	uid: string,
	password: string,
): Promise<APIRequestContext> {
	return playwright.request.newContext({
		baseURL,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${uid}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
}

/**
 * What a person may do on the seeded case: read, and pass the handle gate.
 *
 * @param who The person's request context.
 * @return Read and handle as booleans, with the raw statuses for the message.
 */
async function rights(
	who: APIRequestContext,
): Promise<{ read: boolean; handle: boolean; statuses: string }> {
	const read = await who.get(
		`/index.php/apps/${REGISTER}/api/cases/${caseId}/links`,
	)
	const handle = await who.post(
		`/index.php/apps/${REGISTER}/api/cases/${caseId}/links/requester`,
		{ data: {} },
	)

	return {
		read: read.status() === 200,
		handle:
			handle.status() !== 403
			&& handle.status() !== 401
			&& handle.status() !== 404,
		statuses: `read ${read.status()}, handle ${handle.status()}`,
	}
}

test.describe('Case access is declared on the case schema and answered by OpenRegister', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const types = await api.get(
			`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?identifier=woo-verzoek&_limit=10`,
		)
		const woo = ((await types.json())?.results ?? []).find(
			(row: any) =>
				row?.handling?.defaultGroup === TEAM && row?.isDraft !== true,
		)
		expect(
			woo,
			'no published Woo request case type handled by behandelaars on this instance',
		).toBeTruthy()

		expect((await occRun(['group:add', GROUP])).code).toBe(0)
		for (const uid of Object.values(PEOPLE)) {
			await ensureUser(api, token, uid, PASSWORD)
			await occRun(['group:adduser', STAFF, uid])
		}
		expect(
			(await occRun(['group:adduser', GROUP, PEOPLE.groupMember])).code,
		).toBe(0)
		expect((await occRun(['group:adduser', TEAM, PEOPLE.teamMember])).code).toBe(
			0,
		)

		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} declared access`,
				caseType: objectId(woo),
				assignee: PEOPLE.assignee,
				assignedGroup: GROUP,
				confidentiality: 'intern',
			}),
		)
	})

	test.afterAll(async () => {
		await cleanupRunObjects(api, token, ['case'])
		for (const uid of Object.values(PEOPLE)) {
			await occRun(['user:delete', uid])
		}
		await occRun(['group:delete', GROUP])
		await api.dispose()
	})

	const matrix: Array<[string, keyof typeof PEOPLE | 'admin', boolean, boolean]> =
		[
			['the administrator reads and handles', 'admin', true, true],
			['the assignee reads and handles', 'assignee', true, true],
			[
				'a member of the assigned group reads but does not handle',
				'groupMember',
				true,
				false,
			],
			[
				'a member of the handling team reads but does not handle',
				'teamMember',
				true,
				false,
			],
			['a stranger neither reads nor handles', 'stranger', false, false],
		]

	for (const [label, who, read, handle] of matrix) {
		test(label, async ({ playwright, baseURL }) => {
			const context =
				who === 'admin'
					? await as(
							playwright,
							baseURL as string,
							process.env.ADMIN_USER ?? 'admin',
							process.env.ADMIN_PASSWORD ?? 'admin',
						)
					: await as(playwright, baseURL as string, PEOPLE[who], PASSWORD)
			const answer = await rights(context)
			expect(
				{ read: answer.read, handle: answer.handle },
				answer.statuses,
			).toEqual({ read, handle })
			await context.dispose()
		})
	}
})
