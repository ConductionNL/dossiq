/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-SDC-04 and REQ-SDC-05: a status declares which case fields it requires,
 * hides and locks, and a case type's rules are listed and tried in the editor.
 *
 * WHY THESE ARE E2E AND NOT ONLY UNIT TESTS. dossiq declares and OpenRegister
 * refuses, which means every assertion worth making here spans two apps and a
 * schema write. Each half fails silently in the direction that looks like the
 * product working:
 *
 *  - the projection writes states onto the LIVE case schema, keyed by
 *    statusType uuid. A state keyed by anything else is not refused by
 *    anything: OpenRegister reads the object's `status`, finds no state of
 *    that name, and saves. The case keeps saving and the administrator keeps
 *    believing the field is locked;
 *  - `@self.fieldRules` is attached on OpenRegister's render path. An instance
 *    whose render does not attach it answers a case with no key at all, and a
 *    strip that renders nothing is indistinguishable from a status that asks
 *    nothing;
 *  - the rules inventory is a PROJECTION over four places a rule lives. A rule
 *    that is declared but not in the inventory, and a rule in the inventory
 *    that is declared nowhere, are both invisible from the editor.
 *
 * WHAT THIS SUITE DELIBERATELY DOES NOT ASSERT. It never evaluates a condition
 * of its own and compares the answer with OpenRegister's. That would be the
 * second evaluator this whole change exists to avoid, written in a test file,
 * and the day the two disagreed the test would be "fixed" in whichever
 * direction was easier. What it asserts is that the platform refused, and with
 * which code.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'

test.describe('A case type declares field rules per status', () => {
	test.setTimeout(240_000)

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

	/**
	 * Publish a seeded case type, which is what writes the states.
	 *
	 * @param caseTypeId The case type to publish.
	 */
	async function publish(caseTypeId: string) {
		// What publishing asks of every case type
		// (PublicationChecks::REQUIRED_FIELDS), as in
		// case-type-conditional-rules.spec.ts. The state machine seeds a
		// lifecycle, not the catalogue fields.
		await updateObject(api, token, 'caseType', caseTypeId, {
			purpose: 'Een vergunning beoordelen.',
			trigger: 'Aanvraag van een inwoner.',
			subject: 'Vergunning',
			processingDeadline: 'P56D',
			origin: 'aanvragen',
			confidentiality: 'openbaar',
			responsibleUnit: 'Team Vergunningen',
		})
		const res = await api.post(
			`/index.php/apps/dossiq/api/case-types/${caseTypeId}/publish`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { changeNote: 'field rules e2e' },
			},
		)
		expect(
			res.ok(),
			`publish -> ${res.status()} ${await res.text()}`,
		).toBeTruthy()
		return res.json()
	}

	test('a status that requires a field refuses a save without it', async () => {
		const machine = await seedStateMachine(api, token)

		await updateObject(api, token, 'statusType', machine.statusInProgress, {
			fieldRules: [
				{
					rule: 'required',
					field: 'description',
					message:
						'Write down what this case is about before taking it on.',
				},
			],
		})

		await publish(machine.caseTypeId)

		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} required field`,
			caseType: machine.caseTypeId,
			status: machine.statusReceived,
		})

		// Moving into the status without the field is the refusal. The code is
		// asserted and not only the status, because a 422 from the schema
		// validator and a 422 from the state rules are the same number and a
		// very different bug.
		// The body is the STORED case, not the create response: the create
		// response carries `assignedGroupPublicName: ""` where the stored row
		// holds null, and echoing it back is refused as a write to a readOnly
		// property before any state rule is consulted.
		const stored = await showObject(api, 'case', objectId(seeded))
		const refused = await api.put(
			`/index.php/apps/openregister/api/objects/dossiq/case/${objectId(seeded)}`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: {
					...stored,
					description: '',
					status: machine.statusInProgress,
				},
			},
		)

		expect(refused.status()).toBe(422)
		const body = await refused.json()
		expect(body.errors?.code).toBe('state-field-required')
		expect(body.errors?.field).toBe('description')
		expect(body.errors?.message).toContain('Write down what this case is about')
	})

	test('the same move succeeds once the field is filled in', async () => {
		const machine = await seedStateMachine(api, token)

		await updateObject(api, token, 'statusType', machine.statusInProgress, {
			fieldRules: [{ rule: 'required', field: 'description' }],
		})
		await publish(machine.caseTypeId)

		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} filled field`,
			caseType: machine.caseTypeId,
			status: machine.statusReceived,
		})

		const stored = await showObject(api, 'case', objectId(seeded))
		const accepted = await api.put(
			`/index.php/apps/openregister/api/objects/dossiq/case/${objectId(seeded)}`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: {
					...stored,
					description: 'What this case is about.',
					status: machine.statusInProgress,
				},
			},
		)

		expect(accepted.ok()).toBeTruthy()
	})

	test('the case read carries the decision the page renders', async () => {
		const machine = await seedStateMachine(api, token)

		await updateObject(api, token, 'statusType', machine.statusReceived, {
			fieldRules: [{ rule: 'readOnly', field: 'identifier' }],
		})
		await publish(machine.caseTypeId)

		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} published rules`,
			caseType: machine.caseTypeId,
			status: machine.statusReceived,
		})

		const read = await api.get(
			`/index.php/apps/openregister/api/objects/dossiq/case/${objectId(seeded)}`,
			{ headers: { requesttoken: token } },
		)
		const body = await read.json()

		// The strip renders this and nothing else. A missing key here is the
		// silent half: it reads on screen exactly like a status that asks
		// nothing of any field.
		expect(body['@self']?.fieldRules).toBeDefined()
		expect(body['@self'].fieldRules.readOnly).toContain('identifier')
	})

	test('a property required from a status is enforced, not just displayed', async () => {
		const machine = await seedStateMachine(api, token)

		// `requiredAtStatus` has been in the Properties tab since case types
		// shipped and was enforced by nothing. This is the assertion that it
		// now means something.
		await api.post(
			'/index.php/apps/openregister/api/objects/dossiq/propertyDefinition',
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: {
					name: 'description',
					caseType: machine.caseTypeId,
					propertyType: 'string',
					requiredAtStatus: machine.statusDone,
				},
			},
		)

		await publish(machine.caseTypeId)

		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} required at status`,
			caseType: machine.caseTypeId,
			status: machine.statusReceived,
		})

		// The move must be one the lifecycle allows, or OpenRegister's edges
		// refuse it first ('lifecycle-invalid-transition') and the field rule
		// never gets to decide: the fixture's edges are received -> in
		// progress -> done, so take the first edge, then ask for done.
		const caseUrl = `/index.php/apps/openregister/api/objects/dossiq/case/${objectId(seeded)}`
		const received = await showObject(api, 'case', objectId(seeded))
		const moved = await api.put(caseUrl, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { ...received, status: machine.statusInProgress },
		})
		expect(
			moved.ok(),
			`received -> in progress: ${moved.status()} ${await moved.text()}`,
		).toBeTruthy()

		const stored = await showObject(api, 'case', objectId(seeded))
		const refused = await api.put(caseUrl, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { ...stored, description: '', status: machine.statusDone },
		})

		expect(refused.status()).toBe(422)
		// On the OpenRegister edges lifecycle a status move is a transition, and
		// `requiredAtStatus` is judged by the transition's guard (CaseEdgeGuard),
		// so the refusal is the guard's and names the missing field.
		const errors = (await refused.json()).errors ?? {}
		expect(errors.code).toBe('lifecycle-guard-denied')
		expect(String(errors.message ?? '')).toContain('description')
	})

	test('the rules of the case schema are listed in evaluation order', async () => {
		const machine = await seedStateMachine(api, token)

		await updateObject(api, token, 'statusType', machine.statusInProgress, {
			fieldRules: [{ rule: 'hidden', field: 'description' }],
		})
		await publish(machine.caseTypeId)

		const inventory = await api.get(
			'/index.php/apps/openregister/api/schemas/case/rules',
			{ headers: { requesttoken: token } },
		)

		expect(inventory.ok()).toBeTruthy()
		const body = await inventory.json()
		const ids = (body.rules ?? []).map((rule: any) => String(rule.id))

		// Keyed on the id and never on the position: the order is a property
		// of the pipeline, and it moves the day a kind is added.
		expect(ids).toContain(`stateFieldRule:case:${machine.statusInProgress}`)
	})

	test('trying a rule says what decided, and writes nothing', async () => {
		const machine = await seedStateMachine(api, token)
		await publish(machine.caseTypeId)

		const seeded = await seedCase(api, token, {
			title: `${RUN_PREFIX} rule trial`,
			caseType: machine.caseTypeId,
			status: machine.statusReceived,
			description: 'What this case is about.',
		})
		const caseId = objectId(seeded)

		// A CALCULATION rule, not a state field rule: OpenRegister tries only
		// the kinds that are a verdict about one payload (calculation and
		// lifecycle condition, RuleTrialService::run); a state field block
		// decides what a render shows and is refused as
		// `rule-trial-not-evaluable`. The trial names the field the rule
		// would write; its value is not asserted, because the dry run does
		// not follow `@ref.caseType` (it answers null on OpenRegister main).
		const trial = await api.post(
			`/index.php/apps/openregister/api/schemas/case/rules/${encodeURIComponent('calculation:case:statutoryTerm')}/evaluate`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { register: 'dossiq', objectId: caseId },
			},
		)

		expect(
			trial.ok(),
			`evaluate -> ${trial.status()} ${await trial.text()}`,
		).toBeTruthy()
		const body = await trial.json()
		expect(body.committed).toBe(false)
		expect(body.trace?.verdict).toBeTruthy()
		expect(Object.keys(body.writes ?? {})).toEqual(['statutoryTerm'])

		// Nothing written: the case comes back exactly as it went in.
		const after = await showObject(api, 'case', caseId)
		expect(after.title).toBe(`${RUN_PREFIX} rule trial`)
		expect(after.statutoryTerm ?? null).toBe(seeded.statutoryTerm ?? null)
	})
})
