/**
 * The registration form buildiq serves: how dossiq asks for it, what a create
 * writes from it, and that everything stays as before when nothing answers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const get = vi.fn()
const saved = []

vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => get(...args) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one, more) => more,
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	candidateWithoutBlanks: (candidate) => candidate,
	duplicateAffordances: () => ({ show: false }),
	openDuplicateWarning: async () => null,
	useObjectStore: () => ({
		saveObject: async (type, candidate) => {
			saved.push([type, candidate])
			return { id: 'saved' }
		},
	}),
}))
vi.mock('../../src/services/duplicateCheckApi.js', () => ({
	checkForDuplicates: async () => ({ matches: [], checked: true }),
	fetchMatchedCases: async () => [],
}))
vi.mock('../../src/services/intakeTriageApi.js', () => ({
	fetchIntakeRequirements: async () => ({
		duplicatePolicy: 'warn',
		mayOverrideDuplicates: true,
	}),
}))
vi.mock('../../src/services/initiatorSearch.js', () => ({
	initiatorChoice: async () => ({}),
}))

const {
	DESK_ASK,
	INTAKE_CHANNELS,
	SERVED_ORDER_FROM,
	caseTypeServedDraft,
	caseTypeServedLayout,
	fetchServedRegistrationForm,
	servedDraft,
	servedFormLayout,
	withServedForm,
} = await import('../../src/services/servedRegistrationForm.js')
const { createCaseWithDuplicateCheck } =
	await import('../../src/services/createCaseWithDuplicateCheck.js')

const served = {
	id: 'c1d2',
	name: 'Aanvraag bouwvergunning (balie)',
	channel: 'balie',
	fields: [{ key: 'applicantName', section: 'applicant', required: true }],
	presets: [
		{ key: 'intakeChannel', value: 'balie' },
		{ key: 'confidentiality', value: 'intern' },
	],
}

beforeEach(() => {
	get.mockReset()
	saved.length = 0
})

describe('fetchServedRegistrationForm', () => {
	it('asks the leaf on the case type as the desk and answers the first form', async () => {
		get.mockResolvedValue({
			data: { items: [served, { id: 'other' }], total: 2, drafts: [] },
		})

		expect(await fetchServedRegistrationForm('ct-1')).toEqual(served)
		expect(get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/caseType/ct-1/integrations/buildiq-registration-form',
			{ params: { audience: 'internal', channel: 'balie' } },
		)
		expect(DESK_ASK).toEqual({ audience: 'internal', channel: 'balie' })
	})

	it('answers null when nothing is served, the leaf is absent, or no case type is chosen', async () => {
		get.mockResolvedValueOnce({ data: { items: [], total: 0 } })
		expect(await fetchServedRegistrationForm('ct-1')).toBeNull()

		get.mockRejectedValueOnce(
			Object.assign(new Error('404'), { response: { status: 404 } }),
		)
		expect(await fetchServedRegistrationForm('ct-1')).toBeNull()

		expect(await fetchServedRegistrationForm('')).toBeNull()
		expect(await fetchServedRegistrationForm(undefined)).toBeNull()
		expect(get).toHaveBeenCalledTimes(2)
	})
})

describe('withServedForm', () => {
	it('writes the hidden presets and the served channel where the handler left the field empty', () => {
		expect(
			withServedForm(
				{ title: 'Dakkapel', caseType: 'ct-1', confidentiality: '' },
				served,
			),
		).toEqual({
			title: 'Dakkapel',
			caseType: 'ct-1',
			confidentiality: 'intern',
			intakeChannel: 'balie',
		})
	})

	it('never replaces what the handler answered', () => {
		expect(
			withServedForm(
				{ intakeChannel: 'phone', confidentiality: 'vertrouwelijk' },
				served,
			),
		).toEqual({
			intakeChannel: 'phone',
			confidentiality: 'vertrouwelijk',
		})
	})

	it('writes the channel without presets, and leaves the case alone with no form', () => {
		expect(withServedForm({ title: 'A' }, { channel: 'website' })).toEqual({
			title: 'A',
			intakeChannel: 'website',
		})
		const candidate = { title: 'A' }
		expect(withServedForm(candidate, null)).toBe(candidate)
		expect(
			withServedForm(
				{ title: 'A' },
				{
					presets: [
						{ key: '', value: 'x' },
						{ key: 'note', value: '' },
					],
				},
			),
		).toEqual({ title: 'A' })
	})

	it('replaces the schema default with the served channel, and never writes a channel outside the enum', () => {
		expect(
			withServedForm({ intakeChannel: 'manual' }, served).intakeChannel,
		).toBe('balie')
		expect(
			withServedForm(
				{ title: 'A' },
				{
					channel: 'desk',
					presets: [{ key: 'intakeChannel', value: 'desk' }],
				},
			),
		).toEqual({ title: 'A' })
		expect(
			withServedForm({ intakeChannel: 'manual' }, { channel: 'desk' }),
		).toEqual({ intakeChannel: 'manual' })
	})

	it('keeps the channel list in step with the case schema', () => {
		const register = JSON.parse(
			readFileSync(
				resolve(__dirname, '../../lib/Settings/dossiq_register.json'),
				'utf8',
			),
		)
		expect([...INTAKE_CHANNELS]).toEqual(
			register.components.schemas.case.properties.intakeChannel.enum,
		)
		expect(
			register.components.schemas.case.properties.intakeChannel.default,
		).toBe('manual')
	})

	it('does not write a preset into the visible fields it was removed from', () => {
		expect(
			served.fields.some((field) =>
				served.presets.some((preset) => preset.key === field.key),
			),
		).toBe(false)
	})
})

describe('createCaseWithDuplicateCheck with a served form', () => {
	it('saves the case carrying the served channel and presets', async () => {
		get.mockResolvedValue({ data: { items: [served] } })

		await createCaseWithDuplicateCheck(
			{ title: 'Dakkapel', caseType: 'ct-1' },
			{ type: 'case' },
		)

		expect(saved).toEqual([
			[
				'case',
				{
					title: 'Dakkapel',
					caseType: 'ct-1',
					intakeChannel: 'balie',
					confidentiality: 'intern',
				},
			],
		])
	})

	it('saves the manifest form unchanged when buildiq answers nothing', async () => {
		get.mockRejectedValue(new Error('Integration not found'))

		await createCaseWithDuplicateCheck(
			{ title: 'Dakkapel', caseType: 'ct-1' },
			{ type: 'case' },
		)

		expect(saved).toEqual([['case', { title: 'Dakkapel', caseType: 'ct-1' }]])
	})
})

describe('servedFormLayout (15.4)', () => {
	const form = {
		sections: [
			{ id: 'applicant', label: 'Aanvrager' },
			{ id: 'request', label: 'Aanvraag' },
		],
		fields: [
			{ key: 'requester', section: 'applicant', required: true },
			{ key: 'title', section: 'request' },
			{ key: 'description', section: 'request' },
			{ key: 'priority' },
			{ key: 'handling.teams', section: 'request' },
			{ key: 'title', section: 'applicant' },
			{ section: 'request' },
		],
	}

	it('puts the served fields first, in the served order, under their section labels', () => {
		expect(servedFormLayout(form)).toEqual({
			requester: { order: SERVED_ORDER_FROM, section: 'Aanvrager' },
			title: { order: SERVED_ORDER_FROM + 1, section: 'Aanvraag' },
			description: { order: SERVED_ORDER_FROM + 2, section: 'Aanvraag' },
			priority: { order: SERVED_ORDER_FROM + 3 },
		})
	})

	it('names a section by its id when it has no label, and leaves an unknown section out', () => {
		expect(
			servedFormLayout({
				sections: [{ id: 'x' }],
				fields: [
					{ key: 'title', section: 'x' },
					{ key: 'description', section: 'nope' },
				],
			}),
		).toEqual({
			title: { order: SERVED_ORDER_FROM, section: 'x' },
			description: { order: SERVED_ORDER_FROM + 1 },
		})
	})

	it('answers null for no form or a form without fields, so the manifest form stands', () => {
		expect(servedFormLayout(null)).toBeNull()
		expect(servedFormLayout({ fields: [] })).toBeNull()
		expect(
			servedFormLayout({ fields: [{ key: '' }, { key: 'a.b' }] }),
		).toBeNull()
	})

	it('serves a picked case type its layout through the leaf, and nothing when the leaf is absent', async () => {
		get.mockResolvedValueOnce({ data: { items: [form] } })
		expect((await caseTypeServedLayout('ct-1')).requester).toEqual({
			order: SERVED_ORDER_FROM,
			section: 'Aanvrager',
		})
		expect(get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/caseType/ct-1/integrations/buildiq-registration-form',
			{ params: { audience: 'internal', channel: 'balie' } },
		)

		get.mockRejectedValueOnce(new Error('Integration not found'))
		expect(await caseTypeServedLayout('ct-1')).toBeNull()
	})

	it('is asked for by every new-case form that files through the duplicate check', () => {
		for (const file of [
			'../../src/manifest.json',
			'../../src/menu-layout.simple.json',
		]) {
			const text = readFileSync(resolve(__dirname, file), 'utf8')
			const actions = []
			const walk = (node) => {
				if (Array.isArray(node)) {
					node.forEach(walk)
				} else if (node && typeof node === 'object') {
					if (node.createOverride === 'caseCreateWithDuplicateCheck') {
						actions.push(node)
					}
					Object.values(node).forEach(walk)
				}
			}
			walk(JSON.parse(text))
			expect(actions.length).toBeGreaterThan(0)
			for (const action of actions) {
				expect(action.layoutFrom).toEqual({
					key: 'caseType',
					handler: 'caseTypeServedLayout',
				})
			}
		}
	})
})

describe("the caller's draft of the served form (15.4 drafts)", () => {
	const answer = (drafts) => ({ items: [served], drafts })

	it('offers the newest draft of the served form, without the case type or nested keys', () => {
		const draft = servedDraft(
			answer([
				{
					id: 'd1',
					registrationFormId: 'c1d2',
					values: { applicantName: 'Oud' },
					updatedAt: '2026-12-01T09:00:00Z',
				},
				{
					id: 'd2',
					registrationFormId: 'c1d2',
					values: {
						applicantName: 'Jan Voorbeeld',
						caseType: 'other',
						'address.street': 'x',
						note: '',
					},
					updatedAt: '2026-12-03T09:00:00Z',
				},
				{
					id: 'd3',
					registrationFormId: 'another-form',
					values: { applicantName: 'Niet deze' },
					updatedAt: '2026-12-04T09:00:00Z',
				},
			]),
		)
		expect(draft).toEqual({
			values: { applicantName: 'Jan Voorbeeld' },
			updated: '2026-12-03T09:00:00Z',
		})
	})

	it('offers nothing without a form, without drafts or with only empty answers', () => {
		expect(servedDraft(null)).toBeNull()
		expect(
			servedDraft({
				items: [],
				drafts: [{ registrationFormId: 'c1d2', values: { a: 'b' } }],
			}),
		).toBeNull()
		expect(servedDraft(answer([]))).toBeNull()
		expect(
			servedDraft(
				answer([
					{ registrationFormId: 'c1d2', values: { applicantName: '  ' } },
				]),
			),
		).toBeNull()
	})

	it('shares one leaf read between the layout and the draft of one pick', async () => {
		get.mockResolvedValue({
			data: answer([
				{
					registrationFormId: 'c1d2',
					values: { applicantName: 'Jan Voorbeeld' },
					updatedAt: '2026-12-03T09:00:00Z',
				},
			]),
		})
		const [layout, draft] = await Promise.all([
			caseTypeServedLayout('ct-1'),
			caseTypeServedDraft('ct-1'),
		])
		expect(get).toHaveBeenCalledTimes(1)
		expect(layout).not.toBeNull()
		expect(draft.values).toEqual({ applicantName: 'Jan Voorbeeld' })
		await caseTypeServedDraft('ct-1')
		expect(get).toHaveBeenCalledTimes(2)
	})

	it('offers nothing when the leaf is not there', async () => {
		get.mockRejectedValue(new Error('404'))
		expect(await caseTypeServedDraft('ct-1')).toBeNull()
	})
})

describe("buildiq's own served shape (fields and sections by name, presets by field)", () => {
	const buildiqForm = {
		id: 'rf-1',
		channel: 'balie',
		sections: [
			{ name: 'aanvrager', label: 'Aanvrager', order: 1 },
			{ name: 'verzoek', order: 2 },
		],
		fields: [
			{ name: 'requester', section: 'aanvrager' },
			{ name: 'title', section: 'verzoek' },
			{ name: 'note' },
		],
		presets: [{ field: 'confidentiality', value: 'intern', hidden: true }],
	}

	it('lays the fields out by name under their section labels', () => {
		expect(servedFormLayout(buildiqForm)).toEqual({
			requester: { order: SERVED_ORDER_FROM, section: 'Aanvrager' },
			title: { order: SERVED_ORDER_FROM + 1, section: 'verzoek' },
			note: { order: SERVED_ORDER_FROM + 2 },
		})
	})

	it('writes a preset named by field', () => {
		expect(withServedForm({ title: 'x' }, buildiqForm)).toEqual(
			expect.objectContaining({
				confidentiality: 'intern',
				intakeChannel: 'balie',
			}),
		)
	})
})

describe('served draft, tie and malformed entries', () => {
	const answer = (drafts) => ({ items: [served], drafts })

	it('keeps the first draft when two share the same timestamp', () => {
		const draft = servedDraft(answer([
			{ registrationFormId: 'c1d2', values: { applicantName: 'Eerste' }, updatedAt: '2026-12-03T09:00:00Z' },
			{ registrationFormId: 'c1d2', values: { applicantName: 'Tweede' }, updatedAt: '2026-12-03T09:00:00Z' },
		]))
		expect(draft.values).toEqual({ applicantName: 'Eerste' })
	})

	it('reports an empty timestamp for a draft without updatedAt', () => {
		const draft = servedDraft(answer([{ registrationFormId: 'c1d2', values: { applicantName: 'Jan' } }]))
		expect(draft).toEqual({ values: { applicantName: 'Jan' }, updated: '' })
	})

	it('skips a draft whose values are an array', () => {
		expect(servedDraft(answer([{ registrationFormId: 'c1d2', values: ['applicantName'], updatedAt: '2026-12-03T09:00:00Z' }]))).toBeNull()
	})
})
