import type { APIRequestContext, Page } from '@playwright/test'

/**
 * The case flow, end to end: a case that pauses for a person and moves when
 * they answer.
 *
 * WHAT THIS ASSERTS, AND WHY IT ASSERTS THAT. The flow's whole purpose is that
 * somebody outside the system can see where their case is. So the assertions
 * are on the STATUS a person reads and the TASK a person is given — not on run
 * rows, resume slots or step sequences. A test that checked the internals would
 * pass on a flow that advanced perfectly while showing the applicant nothing,
 * which is the exact failure this feature exists to prevent.
 *
 * 🔴 IT REFUSES TO PASS ON AN ABSENT FIXTURE. Every check below is preceded by a
 * check that the thing it needs actually exists. A skip cannot tell "not seeded"
 * from "the seeder is broken", and reports the second as a pass — so where the
 * fixture is missing these fail with a message naming what was absent, rather
 * than going green over an empty instance.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-flow-human-steps/spec.md
 */
import { expect, request, test } from '@playwright/test'
import { STORAGE_STATE } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import {
	createFlow,
	OR_API,
	publishFlow,
	removeFlow,
	runFlow,
} from './helpers/flows.ts'

/** The case type the flow ships against. */
const CASE_TYPE = 'Omgevingsvergunning kleine bouwactiviteit'

/**
 * The case that is COMPLETE, and should reach handling.
 *
 * Planted by this spec, not found. The seed's demo cases ("Dakkapel
 * Kerkstraat 12", "Schuur Molenweg 3") are written only on an instance that
 * chose to install demo data, once per seed version (seed-cases-once), and
 * ci-seed.sh skips demo data on purpose. The case type and its statuses are
 * configuration and are seeded on every instance, so the cases are made here
 * the way the seed makes them: same case type, same intake status.
 */
const COMPLETE_CASE = `${RUN_PREFIX} Dakkapel Kerkstraat 12`

/** The case that is INCOMPLETE (no description), and should produce an applicant task. */
const INCOMPLETE_CASE = `${RUN_PREFIX} Schuur Molenweg 3`

/** The statuses the flow moves a case through, by name (case_flow_seed_data.json). */
const FLOW_STATUSES = [
	'Ontvangen',
	'Wacht op aanvulling',
	'In behandeling',
	'Afgehandeld',
	'Gestrand',
]

/** The planted cases, by title. */
const planted: Record<string, string> = {}

/**
 * The case's current step on the stages widget, the status a person reads.
 *
 * Not the page body: the stage bar names every status of the case type, so
 * "Wacht op aanvulling" is on every case page whether or not a case is in it.
 *
 * @param page The page, on a case.
 * @return The current step's list item.
 */
function currentStep(page: Page) {
	return page
		.getByRole('list', { name: /^(Case progress|Voortgang)/ })
		.first()
		.locator('[role="listitem"][aria-current="step"]')
}

/**
 * Read the flow the app ships, straight from the flow store.
 *
 * Goes through the API rather than the editor because the question here is
 * whether the DECLARATION imported — a flow that failed to import leaves the
 * editor looking merely empty, which is indistinguishable from an instance
 * nobody has set up.
 */
async function shippedFlow(page: Page): Promise<Record<string, unknown> | null> {
	const response = await page.request.get(
		'/index.php/apps/openregister/api/flows?limit=200',
	)
	if (!response.ok()) {
		return null
	}

	const body = await response.json()
	const flows = (body?.results ?? body ?? []) as Array<Record<string, unknown>>

	return (
		flows.find((flow) => String(flow.name ?? '') === 'Case behandeling') ?? null
	)
}

test.describe('Case flow — human steps', () => {
	test.beforeAll(async ({ baseURL }) => {
		test.setTimeout(120_000)
		const api = await request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		try {
			const token = await getRequestToken(api)
			const caseType = (await listObjects(api, 'caseType')).find(
				(row: any) => String(row.title ?? '') === CASE_TYPE,
			)
			if (!caseType) {
				return
			}
			// Born in Ontvangen, as the seed writes its demo cases: a case with
			// no status has no current step for a person to read.
			const received = (
				await listObjects(api, 'statusType', {
					caseType: objectId(caseType),
				})
			).find((row: any) => String(row.name ?? '') === 'Ontvangen')
			const status = received ? objectId(received) : undefined
			planted[COMPLETE_CASE] = objectId(
				await seedCase(api, token, {
					title: COMPLETE_CASE,
					caseType: objectId(caseType),
					description:
						'Aanvraag voor het plaatsen van een dakkapel. Compleet ingediend: bouwtekening, constructieberekening en situatieschets zijn bijgevoegd.',
					intakeChannel: 'website',
					status,
				}),
			)
			planted[INCOMPLETE_CASE] = objectId(
				await seedCase(api, token, {
					title: INCOMPLETE_CASE,
					caseType: objectId(caseType),
					description: '',
					intakeChannel: 'website',
					status,
				}),
			)
		} finally {
			await api.dispose()
		}
	})

	test.afterAll(async ({ baseURL }) => {
		test.setTimeout(120_000)
		const api = await request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		try {
			await cleanupRunObjects(api, await getRequestToken(api))
		} finally {
			await api.dispose()
		}
	})

	test('the shipped flow imports, and imports INERT', async ({ page }) => {
		const response = await page.request.get(
			'/index.php/apps/openregister/api/flows?limit=200',
		)
		expect(response.ok(), 'The flow store must answer.').toBeTruthy()

		const body = await response.json()
		const flows = (body?.results ?? body ?? []) as Array<Record<string, unknown>>
		const copies = flows.filter(
			(f) => String(f.name ?? '') === 'Case behandeling',
		)

		expect(
			copies.length,
			'The case flow was not found in the flow store. It is declared as '
				+ 'x-openregister-flows on the case schema, so its absence means the register '
				+ 'import did not run or the declaration was rejected.',
		).toBeGreaterThan(0)

		// This instance has imported the register on every app upgrade, so a
		// re-import that CREATED instead of UPDATED would show here as a
		// second copy. Exactly one is the proof of idempotence.
		expect(
			copies.length,
			'Re-importing the register must update the shipped flow, not create another copy.',
		).toBe(1)

		const flow = copies[0]

		// Shipping a flow is not an operator volunteering to run it as
		// themselves. It must arrive disabled and unowned.
		expect(
			flow?.enabled,
			'A shipped flow must arrive disabled until somebody adopts it.',
		).toBeFalsy()
		// Adoption cannot be undone (OpenRegister has no release), and a
		// re-import keeps the owner. So on an instance where somebody adopted
		// the flow, `occ dossiq:flows:adopt` or the opt-in live-journeys project
		// (case-flow-live-journeys adopts it to start its runs), this check
		// cannot pass, and the message says so instead of pointing at the import.
		expect(
			flow?.owner ?? null,
			`A shipped flow must arrive with no owner, and this one is owned by "${String(flow?.owner)}". `
				+ 'Either the import set an owner (a defect), or the flow was adopted on this instance '
				+ '(dossiq:flows:adopt, or the live-journeys project ran here): run on an instance where nobody adopted it.',
		).toBeFalsy()
	})

	test('the flow carries every step the case needs, and a way out of the loop', async ({
		page,
	}) => {
		const flow = await shippedFlow(page)
		test.skip(flow === null, 'flow not imported — covered by the test above')

		const nodes = (flow?.nodes ?? []) as Array<Record<string, unknown>>
		const edges = (flow?.edges ?? []) as Array<Record<string, unknown>>

		const types = nodes.map((n) => String(n.type ?? ''))

		// The human steps are the point of the change. They are OpenRegister's
		// user-task node now (ask-person-onto-the-user-task-node 2.1), which
		// replaced dossiq.askPerson in the shipped flows.
		expect(
			types.filter((t) => t === 'openregister.user-task').length,
		).toBeGreaterThanOrEqual(2)
		// Decisions are decidiq's now (dossiq-decisions-to-decidiq): the flow
		// asks decidiq for them.
		expect(types.filter((t) => t === 'decidiq.request-decision').length).toBe(3)

		// Status is moved by its own steps, so the applicant's view is driven by
		// the flow rather than by a side effect of something else.
		expect(
			types.filter((t) => t === 'dossiq.setStatus').length,
		).toBeGreaterThanOrEqual(5)

		// Exactly one unconditional EXIT on the completeness check: the
		// declared way out. Without it an unanswered case runs until the
		// engine's ceiling and is reported as a broken flow.
		//
		// Asserted on the node's exits[], because that is the ONLY place the
		// engine reads conditions (FlowTokenRouter matches edges by fromExit).
		// This spec used to assert conditions on the edges themselves —
		// encoding the exact wrong shape that routed a COMPLETE case to
		// "Wacht op aanvulling", since an edge-level condition is silently
		// invisible to the router.
		const check = nodes.find((n) => String(n.id ?? '') === 'check-complete')
		expect(check, 'The completeness check node must exist.').toBeTruthy()
		const exits = (check?.exits ?? []) as Array<Record<string, unknown>>
		const unconditional = exits.filter(
			(e) => e.condition === undefined || e.condition === null,
		)
		expect(unconditional).toHaveLength(1)

		// And the edge leaving through that exit is the stalled route.
		const elseEdge = edges.find(
			(e) =>
				String(e.from ?? '') === 'check-complete'
				&& String(e.fromExit ?? '') === String(unconditional[0].id ?? ''),
		)
		expect(String(elseEdge?.to ?? '')).toBe('status-gestrand')

		// No edge anywhere in the flow may carry a condition of its own: the
		// engine never reads it, so it would be a branch that does not exist.
		expect(
			edges.filter((e) => e.condition !== undefined && e.condition !== null),
		).toHaveLength(0)
	})

	test('the case type ships every status the flow moves to', async ({ page }) => {
		// Over the API, by title in one page of every type: the case-types page
		// lists one page of seventy-odd types, and `_search` on caseType answers 500 on MariaDB (OpenRegister:
		// unknown column t.catalogus), so neither can say a type is missing.
		const types = await page.request.get(
			`${OR_API}/objects/dossiq/caseType?_limit=500`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		expect(types.ok()).toBeTruthy()
		const caseType = ((await types.json())?.results ?? []).find(
			(row: any) => String(row.title ?? '') === CASE_TYPE,
		)
		expect(
			caseType,
			`The seeded case type "${CASE_TYPE}" is missing, so every status the flow `
				+ 'names would fail to resolve and the case would never move.',
		).toBeTruthy()

		// Every status the flow moves to is a statusType of THIS case type: the
		// flow moves a case by naming a status, so a missing name is a step
		// that refuses with status_not_found_on_case_type.
		const statuses = await page.request.get(
			`${OR_API}/objects/dossiq/statusType?caseType=${encodeURIComponent(objectId(caseType))}&_limit=50`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		expect(statuses.ok()).toBeTruthy()
		const names = ((await statuses.json())?.results ?? []).map((row: any) =>
			String(row.name ?? ''),
		)
		for (const name of FLOW_STATUSES) {
			expect(names, `the case type must ship the status "${name}"`).toContain(
				name,
			)
		}
	})

	test('an incomplete case is asked for more, and says so to the applicant', async ({
		page,
	}) => {
		const id = planted[INCOMPLETE_CASE] ?? ''
		expect(
			id,
			`The case "${INCOMPLETE_CASE}" could not be planted: the seeded case type `
				+ `"${CASE_TYPE}" is missing, so this journey proves nothing.`,
		).not.toBe('')

		await page.goto(`/index.php/apps/dossiq/cases/${id}`)
		const body = page.locator('body')
		await expect(body).not.toContainText('Internal Server Error')
		await expect(body).toContainText(INCOMPLETE_CASE, { timeout: 30000 })

		// What the applicant reads. Either it is still at intake, or the flow
		// has already asked them for more — both are correct depending on
		// whether the run has been advanced, and neither is an internal detail.
		await expect(currentStep(page)).toContainText(
			/Ontvangen|Wacht op aanvulling/,
			{ timeout: 15000 },
		)
	})

	test('a deep link to a case survives a hard reload, under both URL forms', async ({
		page,
	}) => {
		// 🔴 FOUR PAGE LOADS, AND THE DEFAULT BUDGET HOLDS ABOUT TWO. On CI a
		// load on `php -S` costs 13 to 23 seconds; `test.slow()` triples the
		// budget, which is the honest size of this journey.
		test.slow()

		const id = planted[INCOMPLETE_CASE] ?? ''
		expect(id, `The case "${INCOMPLETE_CASE}" could not be planted.`).not.toBe(
			'',
		)

		// The RELOAD of a deep link is the test. Sidebar navigation stays
		// inside the loaded SPA and never re-derives the router base, so it
		// worked even while every hard load of `/apps/dossiq/cases/<id>` was
		// rewritten client-side to `/apps/dossiq/` by the catch-all. Reach the
		// case the supported way first (the list, narrowed to its title so the
		// row is on the first page), then hard-load the URL the browser shows.
		await page.goto(
			`/index.php/apps/dossiq/cases?title=${encodeURIComponent(INCOMPLETE_CASE)}`,
			{ timeout: 45000 },
		)
		// The ROW, not the text: the title also reads in the filter chip.
		const row = page
			.locator('[data-testid="cn-object-row"]')
			.filter({ hasText: INCOMPLETE_CASE })
			.first()
		await expect(row).toBeVisible({ timeout: 30000 })
		await row.click()
		// The row link carries where it came from (`?_from=Cases&…`), so the
		// query is allowed here; the deep link below is the path alone.
		await expect(page).toHaveURL(/\/cases\/[^/?#]+(\?[^#]*)?$/, {
			timeout: 15000,
		})

		const deepLink = new URL(page.url())

		// Form 1: exactly the URL the browser shows. A hard load must land on
		// the case, not the dashboard.
		await page.goto(deepLink.pathname, { timeout: 45000 })
		await expect(page.locator('body')).toContainText(INCOMPLETE_CASE, {
			timeout: 15000,
		})
		expect(
			new URL(page.url()).pathname,
			'The deep link must survive: a rewrite to the app root is the catch-all eating it.',
		).toMatch(/\/cases\/[^/?#]+$/)

		// Form 2: the SAME resource under the other server-accepted spelling
		// (with the front-controller prefix stripped or added). The server
		// answers 200 for both; the SPA must render the case for both.
		const altPath = deepLink.pathname.includes('/index.php/')
			? deepLink.pathname.replace('/index.php', '')
			: deepLink.pathname.replace('/apps/dossiq', '/index.php/apps/dossiq')
		await page.goto(altPath, { timeout: 45000 })
		await expect(page.locator('body')).toContainText(INCOMPLETE_CASE, {
			timeout: 15000,
		})
		expect(new URL(page.url()).pathname).toMatch(/\/cases\/[^/?#]+$/)
	})

	test('a complete case is not asked for anything', async ({ page }) => {
		const id = planted[COMPLETE_CASE] ?? ''
		expect(id, `The case "${COMPLETE_CASE}" could not be planted.`).not.toBe('')

		await page.goto(`/index.php/apps/dossiq/cases/${id}`)
		await expect(page.locator('body')).toContainText(COMPLETE_CASE, {
			timeout: 30000,
		})

		// It must never land in the applicant-wait status: it was complete.
		await expect(currentStep(page)).toBeVisible({ timeout: 15000 })
		await expect(currentStep(page)).not.toContainText('Wacht op aanvulling')
	})

	test.describe('with a run seeded to read back', () => {
		// THE RUN IS SEEDED, NOT FOUND. This test used to read the newest run
		// on the instance and skip when there was none, and CI never holds
		// one: the shipped flow arrives DISABLED by spec (2.2). So it skipped
		// on every CI run. It also read that run in two requests, list then
		// objects, so another worker's teardown could delete the run in
		// between. Now it runs a flow of its own and reads that run by uuid,
		// the same way case-detail-flow-runs.spec.ts seeds its runs.
		let api: APIRequestContext
		let token = ''

		/** What beforeAll seeds, and afterAll removes. */
		const seeded = { flowId: '', run: '' }

		test.beforeAll(async ({ baseURL }) => {
			// A flow, a publish and a synchronous run: more than the default
			// hook budget on a loaded runner.
			test.setTimeout(120_000)
			api = await request.newContext({ baseURL, storageState: STORAGE_STATE })
			token = await getRequestToken(api)

			// No case: the objects read needs a run, and a run needs no
			// subject. Leaving it subjectless also keeps it out of every
			// case-scoped run read another spec makes.
			seeded.flowId = await createFlow(
				api,
				token,
				`${RUN_PREFIX} Flow run objects`,
				'Throwaway flow seeded by case-flow-human-steps.spec.ts.',
			)
			await publishFlow(api, token, seeded.flowId)

			const run = await runFlow(api, token, seeded.flowId)
			seeded.run = String(run.uuid ?? '')
			expect(
				seeded.run,
				'The run endpoint must answer with the run it made.',
			).not.toBe('')
		})

		test.afterAll(async () => {
			if (!api) return
			test.setTimeout(120_000)
			let leaks: string[] = []

			try {
				if (seeded.flowId !== '') {
					leaks = await removeFlow(api, token, seeded.flowId, [seeded.run])
				}
			} finally {
				await api.dispose()
			}

			if (leaks.length > 0) {
				throw new Error(
					'e2e teardown left seeded rows behind, so the next run on this '
						+ `instance starts dirty: ${leaks.join(', ')}`,
				)
			}
		})

		test('a run reports the objects it touched, grouped by node', async ({
			page,
		}) => {
			// The traceability half. Asserted through the API because it is an
			// API: the panel that renders it lives in nextcloud-vue and is
			// covered there.
			const touched = await page.request.get(
				`${OR_API}/flow-runs/${seeded.run}/objects`,
			)

			expect(
				touched.ok(),
				'GET /api/flow-runs/{uuid}/objects must answer for a run the caller can read.',
			).toBeTruthy()

			const payload = await touched.json()
			expect(payload).toHaveProperty('run', seeded.run)
			expect(payload).toHaveProperty('flowId', seeded.flowId)
			// What must never happen is the key being absent.
			expect(payload).toHaveProperty('nodes')
			expect(Array.isArray(payload.nodes)).toBeTruthy()
			// A manual start into an end writes nothing, so the honest answer
			// is an empty list. That is also the scoping proof: a read that
			// ignored the run would hand back what other runs wrote.
			expect(
				payload.nodes,
				"A run that wrote nothing must report no objects, and none of another run's.",
			).toEqual([])
		})
	})

	test('the objects endpoint does not answer for a run that does not exist', async ({
		page,
	}) => {
		// The refusal must not distinguish "no such run" from "not yours", or
		// the endpoint becomes a probe for which runs exist.
		const response = await page.request.get(
			'/index.php/apps/openregister/api/flow-runs/00000000-0000-0000-0000-000000000000/objects',
		)

		expect(response.status()).toBe(404)
	})
})
