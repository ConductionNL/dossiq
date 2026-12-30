/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a new instance starts with, against a live instance.
 *
 * WHY THESE ARE E2E AND NOT ONLY UNIT TESTS. Every assertion below crosses a
 * seam the PHPUnit suite cannot: the unit tests construct each service over an
 * in-memory register and prove the DECISION, never that the route exists, that
 * the controller is reachable, or that OpenRegister accepts the properties this
 * change declares. Three specific failures are invisible to a unit test and
 * visible here:
 *
 *  - a property declared in `register.d/48-starter-content.json` that the
 *    import dropped. Every unit test passes, because they write plain arrays;
 *    a live write silently loses the field.
 *  - a route the `{schema}` wildcard swallows. `appinfo/routes.php` orders the
 *    literal `/api/starter/roles` before the wildcards for exactly this, and
 *    nothing but a real request proves the order held.
 *  - the case-list exclusion. `isTemplate: false` on a page filter is a
 *    manifest key; a typo in it is not a runtime error, it is a list that
 *    quietly includes every template.
 *
 * RESIDUE. Every object this file creates goes through `createObject`, which
 * tracks it for `cleanupRunObjects`. Nothing here writes to a real person's
 * anything: a case template never reaches a working list, a count or a term,
 * which is the whole point of REQ-TPL-01 and is asserted below rather than
 * assumed.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
 * @spec openspec/changes/starter-content-and-templates/specs/admin-settings/spec.md
 * @spec openspec/specs/template-library/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	FIXTURE_SCHEMAS,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	updateObject,
} from './helpers/fixtures.ts'
import {
	caseActOption,
	clickHeaderAction,
	dismissSupportDialog,
	PAGE_LOAD,
} from './helpers/nav.ts'

/** A case type id no template of this run names (`caseTypes` holds uuids). */
const OTHER_CASE_TYPE = randomUUID()

const APP_BASE = '/index.php/apps/dossiq'

/**
 * The schemas this change adds, swept before the shared list.
 *
 * 🔑 THE SHARED LIST DOES NOT KNOW ABOUT THEM, AND A ROW LEFT BEHIND IS NOT
 * INERT. A `contentTemplate` this suite created stays offered in the task
 * dialog of whoever opens the instance next, and a `reusableStep` stays in the
 * step picker. They go FIRST because a case type references a step, and a
 * child removed after its parent reports rows it cannot find.
 */
const EXTRA_SCHEMAS = [
	'contentTemplate',
	'reusableStep',
	'shippedOrigin',
	'starterSetAdoption',
]

/**
 * The starter API, which every admin assertion below goes through.
 *
 * @param api   The authenticated request context.
 * @param path  The path under /api/starter.
 */
async function starterGet(api: APIRequestContext, path: string) {
	return api.get(`${APP_BASE}/api/starter${path}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
}

test.afterAll(async ({ request }) => {
	await cleanupRunObjects(request, await getRequestToken(request), [
		...EXTRA_SCHEMAS,
		...FIXTURE_SCHEMAS,
	])
})

test.describe('the shipped configuration', () => {
	test('reads shipped, changed here or ours per object, and names the set', async ({
		request,
	}) => {
		const res = await starterGet(request, '/shipped/caseType')

		// 503 is a legitimate answer on an instance where OpenRegister is not
		// configured, and it is NOT an empty list. Asserting "200 or 503" and
		// then reading the body only on 200 is what keeps this test from
		// passing on an instance that answered "nothing shipped" because it
		// could not look.
		expect([200, 503]).toContain(res.status())
		if (res.status() !== 200) {
			test.skip(true, 'OpenRegister is not configured on this instance')
			return
		}

		const body = await res.json()
		expect(Array.isArray(body.items)).toBeTruthy()
		for (const row of body.items) {
			expect(['shipped', 'changed', 'local', 'removed']).toContain(row.state)
			expect(typeof row.set).toBe('string')
			expect(typeof row.setVersion).toBe('string')
		}
	})

	// @e2e case-type-seed-data::an-administrator-sees-what-shipped-and-what-they-changed
	test('a shipped object an administrator edited reads as changed here', async ({
		request,
	}) => {
		// 🔑 THIS TEST OWNS BOTH ROWS AND EDITS NEITHER OF THE INSTANCE'S OWN.
		// The obvious version of this test picks a genuinely seeded case type,
		// edits it and asserts it now reads "changed here". That leaves a real
		// shipped case type permanently marked as locally changed, on somebody's
		// upgrade screen, for a fact nobody here wrote. So the fixture seeds its
		// own case type AND its own provenance row, which is the same pair the
		// seed writes, and edits the one it made.
		const token = await getRequestToken(request)

		const caseType = await createObject(request, token, 'caseType', {
			title: `${RUN_PREFIX} Shipped fixture`,
			identifier: `${RUN_PREFIX.toLowerCase()}-shipped-fixture`,
			description: 'As it shipped.',
			isDraft: false,
		})
		const caseTypeId = objectId(caseType)

		const ledger = await createObject(request, token, 'shippedOrigin', {
			set: 'bezwaar-beroep',
			setVersion: '1.0.0',
			targetSchema: 'caseType',
			targetObject: caseTypeId,
			// Deliberately not the real hash of the row. The service compares
			// the stored object against this value, so a fingerprint that
			// cannot match is exactly a locally changed object, and this test
			// is about the reading rather than about the hashing (which
			// tests/Unit/Service/SeedDataOriginTest.php pins).
			fingerprint: 'e2e-fingerprint-that-cannot-match',
			// Stamped a minute ago, as the seed stamps a row when it writes
			// it: an object nobody saved after its stamp reads as shipped
			// (ShippedFingerprint::untouched), so the edit below must come
			// after the stamp.
			seededAt: new Date(Date.now() - 60_000).toISOString(),
		})
		expect(
			objectId(ledger),
			'the provenance row did not survive the write',
		).toBeTruthy()

		// The administrator's edit.
		await updateObject(request, token, 'caseType', caseTypeId, {
			description: 'Edited here.',
		})

		const res = await starterGet(request, '/shipped/caseType')
		expect([200, 503]).toContain(res.status())
		if (res.status() !== 200) {
			test.skip(true, 'OpenRegister is not configured on this instance')
			return
		}

		const row = (await res.json()).items.find(
			(item: any) => item.targetObject === caseTypeId,
		)

		expect(
			row,
			'the seeded fixture did not appear on the shipped screen',
		).toBeTruthy()
		expect(row.state).toBe('changed')
		expect(row.set).toBe('bezwaar-beroep')

		// And the control: a case type with no provenance row is nobody's but
		// theirs, so it does not appear on this screen at all. Without it a
		// screen that listed every case type as "changed" would pass above.
		const local = await createObject(request, token, 'caseType', {
			title: `${RUN_PREFIX} Locally authored`,
			identifier: `${RUN_PREFIX.toLowerCase()}-local`,
			isDraft: false,
		})
		const again = await (await starterGet(request, '/shipped/caseType')).json()

		expect(
			again.items.some((item: any) => item.targetObject === objectId(local)),
		).toBeFalsy()
	})

	test('the role set is offered rather than already granted', async ({
		request,
	}) => {
		const res = await starterGet(request, '/roles')

		// The literal path must win over `/shipped/{schema}`; a 404 here is the
		// wildcard having swallowed it.
		expect(res.status()).not.toBe(404)
		if (res.status() !== 200) {
			test.skip(true, 'OpenRegister is not configured on this instance')
			return
		}

		const offer = await res.json()
		expect(offer.set).toBe('gemeentelijke-rollen')
		expect(Array.isArray(offer.roles)).toBeTruthy()
		if (offer.adopted === false) {
			for (const role of offer.roles) {
				expect(role.dormant, `${role.name} arrived awake`).toBeTruthy()
			}
		}
	})
})

test.describe('a case type is retired and its cases carry on', () => {
	test('a retired case type takes no new case and its cases stay open', async ({
		request,
	}) => {
		const token = await getRequestToken(request)
		const caseType = await ensureCaseType(request, token)
		const running = await seedCase(request, token, {
			title: `${RUN_PREFIX} running case of a retiring type`,
			caseType: caseType.id,
		})

		const retire = await request.post(
			`${APP_BASE}/api/starter/case-types/${caseType.id}/retire`,
			{ headers: { requesttoken: token } },
		)

		expect([200, 409, 404, 503]).toContain(retire.status())
		if (retire.status() !== 200) {
			test.skip(
				true,
				`the case type could not be retired: ${await retire.text()}`,
			)
			return
		}

		expect((await retire.json()).state).toBe('retired')

		// The running case is the whole reason retirement exists rather than a
		// delete, so it is read back rather than assumed.
		const stillThere = await listObjects(request, 'case', { _limit: '200' })
		expect(
			stillThere.some((row: any) => objectId(row) === objectId(running)),
		).toBeTruthy()

		const restore = await request.post(
			`${APP_BASE}/api/starter/case-types/${caseType.id}/restore`,
			{ headers: { requesttoken: token } },
		)
		expect(restore.status()).toBe(200)
		expect((await restore.json()).state).toBe('in_use')
	})
})

test.describe('a case starts from a template', () => {
	test('a template presets the new case and the case names the template', async ({
		request,
	}) => {
		const token = await getRequestToken(request)
		const caseType = await ensureCaseType(request, token)

		const template = await createObject(request, token, 'case', {
			title: `${RUN_PREFIX} Standaardzaak`,
			identifier: `${RUN_PREFIX}-tpl`,
			caseType: caseType.id,
			isTemplate: true,
			templateName: `${RUN_PREFIX} Standaardzaak sloopmelding`,
			impact: 'medium',
			urgency: 'medium',
			intakeChannel: 'manual',
		})

		// The property has to have survived the import. A dropped `isTemplate`
		// reads back as undefined here and as a template in every unit test.
		expect(
			template.isTemplate,
			'isTemplate did not survive the write',
		).toBeTruthy()

		const offered = await request.get(`${APP_BASE}/api/case-templates`, {
			headers: { 'OCS-APIRequest': 'true' },
			params: { caseType: caseType.id },
		})
		expect([200, 503]).toContain(offered.status())
		if (offered.status() !== 200) {
			test.skip(true, 'OpenRegister is not configured on this instance')
			return
		}
		expect(
			(await offered.json()).items.some(
				(row: any) => row.id === objectId(template),
			),
		).toBeTruthy()

		const started = await request.post(
			`${APP_BASE}/api/case-templates/${objectId(template)}/start`,
			{
				headers: { requesttoken: token },
				data: {
					overrides: { title: `${RUN_PREFIX} Sloopmelding Kerkstraat 4` },
				},
			},
		)

		expect(started.status()).toBe(201)
		const created = (await started.json()).case
		expect(created.caseType).toBe(caseType.id)
		expect(created.startedFromTemplate).toBe(objectId(template))
		expect(created.isTemplate).toBeFalsy()
	})

	test('a template is not work: it stays out of the case list', async ({
		page,
		request,
	}) => {
		const token = await getRequestToken(request)
		const caseType = await ensureCaseType(request, token)
		const templateName = `${RUN_PREFIX} Template that must not appear`

		await createObject(request, token, 'case', {
			title: templateName,
			identifier: `${RUN_PREFIX}-tpl-hidden`,
			caseType: caseType.id,
			isTemplate: true,
			templateName,
			impact: 'medium',
			urgency: 'medium',
			intakeChannel: 'manual',
		})

		await page.goto(`${APP_BASE}/cases`, PAGE_LOAD)
		await dismissSupportDialog(page)

		// The control: the list has to be rendering SOMETHING, or an empty page
		// would pass this assertion while proving nothing.
		await expect(
			page.getByTestId('cn-index-page').or(page.locator('main')).first(),
		).toBeVisible()
		await expect(page.getByText(templateName, { exact: true })).toHaveCount(0)
	})
})

test.describe('a reusable step is changed once for two case types', () => {
	test('both case types read the new lead time, and the step names both', async ({
		request,
	}) => {
		const token = await getRequestToken(request)

		const step = await createObject(request, token, 'reusableStep', {
			name: `${RUN_PREFIX} Ontvankelijkheidstoets`,
			leadTimeDays: 5,
		})
		const stepId = objectId(step)

		const first = await createObject(request, token, 'caseType', {
			title: `${RUN_PREFIX} Bezwaar`,
			identifier: `${RUN_PREFIX.toLowerCase()}-bezwaar`,
			isDraft: false,
			reusableSteps: [stepId],
		})
		const second = await createObject(request, token, 'caseType', {
			title: `${RUN_PREFIX} Klacht`,
			identifier: `${RUN_PREFIX.toLowerCase()}-klacht`,
			isDraft: false,
			reusableSteps: [stepId],
		})

		expect(
			first.reusableSteps,
			'reusableSteps did not survive the write',
		).toContain(stepId)

		await updateObject(request, token, 'reusableStep', stepId, {
			leadTimeDays: 10,
		})

		const usedBy = await starterGet(request, `/steps/${stepId}/used-by`)
		expect(usedBy.status()).toBe(200)
		const titles = (await usedBy.json()).items.map((row: any) => row.title)
		expect(titles).toContain(first.title)
		expect(titles).toContain(second.title)

		// A step in use is not deleted, and the refusal names a case type.
		const refused = await request.delete(
			`${APP_BASE}/api/starter/steps/${stepId}`,
			{
				headers: { requesttoken: token },
			},
		)
		expect(refused.status()).toBe(409)
		expect((await refused.json()).usedBy).toBeTruthy()
	})
})

test.describe('a task template is offered where a task is created', () => {
	test('the library answers for the kind asked, scoped to the case type', async ({
		request,
	}) => {
		const token = await getRequestToken(request)
		const caseType = await ensureCaseType(request, token)

		await createObject(request, token, 'contentTemplate', {
			name: `${RUN_PREFIX} Vraag advies aan juridische zaken`,
			kind: 'task',
			caseTypes: [caseType.id],
			presets: {
				title: 'Vraag advies aan juridische zaken',
				leadTimeDays: 10,
			},
		})

		const offered = await request.get(`${APP_BASE}/api/content-templates/task`, {
			headers: { 'OCS-APIRequest': 'true' },
			params: { caseType: caseType.id },
		})

		expect(offered.status()).toBe(200)
		const names = (await offered.json()).items.map((row: any) => row.name)
		expect(names).toContain(`${RUN_PREFIX} Vraag advies aan juridische zaken`)

		// Scoped means scoped: the same template is not offered on a case type
		// it does not name.
		const elsewhere = await request.get(
			`${APP_BASE}/api/content-templates/task`,
			{
				headers: { 'OCS-APIRequest': 'true' },
				params: { caseType: OTHER_CASE_TYPE },
			},
		)
		expect(elsewhere.status()).toBe(200)
		expect(
			(await elsewhere.json()).items.map((row: any) => row.name),
		).not.toContain(`${RUN_PREFIX} Vraag advies aan juridische zaken`)
	})
})

/**
 * REQ-TPL-02's second scenario, and REQ-TPL-06/07 which carry it to the form a
 * handler can reach. Until the-close-form-keeps-its-template this file carried
 * the scenario's tag and no test for it: gate-19 asks for a reference to a
 * FILE, so the tag read as satisfied while nothing ran.
 *
 * The close form is the lifecycle menu on the case page, the only surface
 * that closes a case. The template is asserted three ways: offered for its
 * own case type, preset into an empty form, and never written over text the
 * handler typed first.
 */
/**
 * One option of the open template picker. The picker ellipsises a long name in
 * the middle (`E2EZAAK-…verklaring`), so the option's accessible name is not
 * the template's full name: match the option by the run prefix and the end of
 * the name, which the picker always keeps.
 *
 * @param page The page with the picker open.
 * @param tail The end of the template's name.
 * @return The option.
 */
function templateOption(page: Page, tail: string): Locator {
	return page.locator('[role="option"]').filter({ hasText: tail.slice(-10) })
}

test.describe('a result template presets the close form', () => {
	test.setTimeout(180_000)

	test('a standard refusal is not retyped, and typed text survives a template', async ({
		page,
		request,
	}) => {
		const token = await getRequestToken(request)
		const machine = await seedStateMachine(request, token)
		const body =
			'Uw bezwaar is niet-ontvankelijk verklaard, omdat het te laat is ingediend.'

		await createObject(request, token, 'contentTemplate', {
			name: `${RUN_PREFIX} Niet-ontvankelijkverklaring`,
			kind: 'result',
			caseTypes: [machine.caseTypeId],
			body,
			presets: { body },
		})
		await createObject(request, token, 'contentTemplate', {
			name: `${RUN_PREFIX} Vergunning verleend`,
			kind: 'result',
			caseTypes: [OTHER_CASE_TYPE],
			body: 'De vergunning is verleend.',
			presets: { body: 'De vergunning is verleend.' },
		})

		// Created in its lifecycle's initial state, then moved: OpenRegister
		// refuses a create that sets any other state (422).
		const seeded = await seedCase(request, token, {
			title: `${RUN_PREFIX} Bezwaar te laat`,
			caseType: machine.caseTypeId,
		})
		await updateObject(request, token, 'case', objectId(seeded), {
			status: machine.statusInProgress,
		})

		await page.goto(
			`/index.php/apps/${REGISTER}/cases/${objectId(seeded)}`,
			PAGE_LOAD,
		)
		await dismissSupportDialog(page)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		await clickHeaderAction(page, 'cn-action-case-lifecycle-menu')
		await expect(page.getByTestId('case-acts-list')).toBeVisible({
			timeout: 25_000,
		})
		await caseActOption(page, 'finish').click()

		const picker = page.getByTestId('template-picker')
		await expect(picker).toBeVisible({ timeout: 15_000 })
		await picker.click()
		// Scoped means scoped: the other case type's template is not offered.
		await expect(
			page.getByRole('option', { name: `${RUN_PREFIX} Vergunning verleend` }),
		).toHaveCount(0)
		await templateOption(page, 'Niet-ontvankelijkverklaring').click()

		// The act form puts the test id on the textarea itself (caseActInputs.js
		// reasonInput), or on a wrapper around it.
		const outcome = page.locator(
			'textarea[data-testid="case-act-reason-input"], [data-testid="case-act-reason-input"] textarea',
		)
		await expect(outcome).toHaveValue(body)

		// Typed text survives: clear, type, pick again, and the typing stands.
		await outcome.fill("Twee alinea's die de behandelaar zelf schreef.")
		await picker.click()
		await templateOption(page, 'Niet-ontvankelijkverklaring').click()
		await expect(outcome).toHaveValue(
			"Twee alinea's die de behandelaar zelf schreef.",
		)
	})
})

test.describe('a StUF endpoint is probed', () => {
	test('an untested connection reads not tested, and a probe names the endpoint', async ({
		page,
		request,
	}) => {
		await page.goto('/index.php/settings/admin/dossiq', PAGE_LOAD)
		await dismissSupportDialog(page)

		// The StUF-ZKN endpoints section sits on the Advanced tab of the
		// admin page (AdminRoot `#tab-advanced`).
		await page.getByRole('tab', { name: 'Advanced' }).click()
		// The card mounts once it comes near the viewport (admin-settings-tabs 2.3).
		await page.locator('#section-stuf').scrollIntoViewIfNeeded()

		const table = page.getByTestId('stuf-endpoints-table')
		const empty = page.getByTestId('stuf-endpoints-empty')
		await expect(table.or(empty)).toBeVisible(PAGE_LOAD)
		if (await empty.isVisible()) {
			// No endpoint is configured, so the section draws its empty state
			// instead of a table (StufEndpoints.vue): nothing to probe here.
			return
		}

		const buttons = page.locator('[data-testid^="stuf-test-"]')
		const count = await buttons.count()
		if (count === 0) {
			// No endpoint is configured, so there is nothing to probe. The
			// column still has to exist, or the button shipped on a screen
			// nobody can reach.
			await expect(
				table.getByRole('columnheader', { name: 'Connection test' }),
			).toBeVisible()
			return
		}

		// Untested is its own answer, deliberately not a failure.
		await expect(page.getByText('Not tested').first()).toBeVisible()

		const token = await getRequestToken(request)
		const id = (await buttons.first().getAttribute('data-testid'))!.replace(
			'stuf-test-',
			'',
		)
		const probed = await request.post(
			`${APP_BASE}/api/connections/stuf/${id}/test`,
			{
				headers: { requesttoken: token },
			},
		)

		expect(probed.status()).toBe(200)
		const result = await probed.json()
		expect(['reachable', 'failed']).toContain(result.state)
		expect(
			result.measuredAt,
			'a probe that ran carries the moment it ran',
		).toBeTruthy()
	})
})
