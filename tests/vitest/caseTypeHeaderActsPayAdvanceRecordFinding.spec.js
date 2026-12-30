// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The acts the complaint and grant rows lead with (decision 2026-11-30):
 * Pay an advance picks the next open instalment, Record finding stores a
 * finding of its own that the Oordeel card reads, and the shipped complaint
 * and grant types name both acts in their header rows.
 *
 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
 */

import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import GrantPayAdvanceDialog, {
	nextOpenInstalment,
} from '../../src/dialogs/GrantPayAdvanceDialog.vue'
import RecordFindingDialog from '../../src/dialogs/RecordFindingDialog.vue'
import {
	recordSchemasOf,
	resolveOverviewSections,
} from '../../src/utils/caseOverviewSections.js'

const mockGet = vi.fn()
const mockPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...a) => mockGet(...a),
		post: (...a) => mockPost(...a),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
const mockSuccess = vi.fn()
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: (...a) => mockSuccess(...a) }))

const STUBS = {
	NcDialog: { template: '<div><slot /><slot name="actions" /></div>' },
	CnDialog: { template: '<div><slot /><slot name="actions" /></div>' },
	NcButton: {
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button v-bind="$attrs" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcSelect: { props: ['modelValue', 'options'], template: '<select />' },
	NcTextArea: {
		props: ['modelValue'],
		emits: ['update:modelValue'],
		template:
			'<textarea v-bind="$attrs" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
	},
	CashFast: true,
	Gavel: true,
}

beforeEach(() => {
	mockGet.mockReset()
	mockPost.mockReset()
	mockSuccess.mockReset()
})

function read(...parts) {
	return JSON.parse(
		fs.readFileSync(path.join(__dirname, '../..', ...parts), 'utf8'),
	)
}

describe('nextOpenInstalment', () => {
	it('takes the first unpaid instalment with an amount that waits on no unmet condition', () => {
		const rows = [
			{ label: 'paid', amount: 100, state: 'paid' },
			{ label: 'waiting', amount: 100, state: 'waiting', condition: 'report' },
			{ label: 'blocked', amount: 100, state: 'planned', condition: 'report' },
			{ label: 'empty', amount: 0, state: 'planned' },
			{ label: 'next', amount: 100, state: 'planned' },
			{ label: 'later', amount: 100, state: 'ready' },
		]

		expect(nextOpenInstalment(rows).label).toBe('next')
		expect(
			nextOpenInstalment([
				{ label: 'met', amount: 5, state: 'ready', condition: 'report' },
			]).label,
		).toBe('met')
	})

	it('gives nothing when every instalment is paid or there is no schedule', () => {
		expect(nextOpenInstalment([{ amount: 100, state: 'paid' }])).toBeNull()
		expect(nextOpenInstalment(undefined)).toBeNull()
	})
})

describe('a section that reads a record', () => {
	const declared = [
		{
			id: 'details',
			title: 'Details',
			rows: [{ label: 'Subject', field: 'title' }],
		},
		{
			id: 'verdict',
			title: 'Verdict',
			record: 'finding',
			rows: [
				{ label: 'Verdict', field: 'verdictLabel' },
				{ label: 'Motivation', field: 'motivation' },
			],
		},
	]

	it('names each record schema once', () => {
		expect(
			recordSchemasOf([
				...declared,
				{ id: 'again', title: 'Again', record: 'finding' },
				{ id: 'none', title: 'None', record: '' },
			]),
		).toEqual(['finding'])
		expect(recordSchemasOf(null)).toEqual([])
	})

	it('reads its rows from the newest record, never from the case', () => {
		const caseObject = {
			title: 'A complaint',
			verdictLabel: 'from the case',
			motivation: 'from the case',
		}
		const [details, verdict] = resolveOverviewSections(declared, caseObject, {
			finding: { verdictLabel: 'Upheld', motivation: 'The letter was late.' },
		})

		expect(details.rows.map((row) => row.value)).toEqual(['A complaint'])
		expect(verdict.rows.map((row) => row.value)).toEqual([
			'Upheld',
			'The letter was late.',
		])
	})

	it('shows dashes while the case holds no record', () => {
		const [, verdict] = resolveOverviewSections(declared, {
			title: 'A complaint',
			verdictLabel: 'from the case',
		})

		expect(verdict.rows.map((row) => row.value)).toEqual(['—', '—'])
	})
})

describe('the shipped rows', () => {
	it('lead the grant type with Pay an advance and Adopt, without Amend decision', () => {
		const grant = read(
			'lib',
			'Settings',
			'packages',
			'subsidie',
			'case-type.json',
		).caseType

		expect(grant.headerActions).toEqual(['pay-advance', 'grant-settle'])
		expect(grant.primaryAction).toBe('grant-settle')
	})

	it('lead the complaint type with the hearing and Record finding, its verdicts declared and the Oordeel card on the finding', () => {
		const objects = read('lib', 'Settings', 'dossiq_register.json').components
			.objects
		const complaint = objects.find(
			(object) =>
				object.identifier === 'klacht-behandeling'
				&& Array.isArray(object.overviewSections),
		)

		expect(complaint.headerActions).toEqual([
			'session-schedule',
			'record-finding',
		])
		expect(complaint.primaryAction).toBe('record-finding')
		expect(complaint.findingVerdicts.map((verdict) => verdict.key)).toEqual([
			'upheld',
			'partly-upheld',
			'dismissed',
			'inadmissible',
		])
		const oordeel = complaint.overviewSections.find(
			(section) => section.id === 'oordeel',
		)
		expect(oordeel.record).toBe('finding')
		expect(oordeel.rows.map((row) => row.field ?? row.label.nl)).toEqual([
			'verdictLabel',
			'motivation',
			'recordedAt',
			'approvedByName',
			'letterAt',
			'Antwoordbrief',
		])
	})
})

describe('GrantPayAdvanceDialog', () => {
	it('names the next instalment and posts the advance for the case', async () => {
		mockGet.mockResolvedValue({
			data: {
				instalments: [
					{
						label: 'Second advance',
						amount: 1200,
						dueOn: '2026-12-15',
						state: 'planned',
					},
				],
			},
		})
		mockPost.mockResolvedValue({ data: { payableId: 'pay-2' } })
		const wrapper = mount(GrantPayAdvanceDialog, {
			props: { caseId: 'case 1' },
			global: { stubs: STUBS },
		})
		await flushPromises()

		expect(mockGet).toHaveBeenCalledWith(
			'/apps/dossiq/api/cases/case%201/payment-schedule',
		)
		expect(wrapper.find('[data-testid="pay-advance-summary"]').text()).toContain(
			'Second advance',
		)
		await wrapper.find('[data-testid="pay-advance-submit"]').trigger('click')
		await flushPromises()

		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/cases/case%201/payment-schedule/advance',
			{},
		)
		expect(mockSuccess).toHaveBeenCalled()
		expect(wrapper.emitted('done')[0][0]).toEqual({ payableId: 'pay-2' })
		expect(wrapper.emitted('close')).toBeTruthy()
	})

	it('keeps a refusal in the dialog and offers nothing when no instalment is open', async () => {
		mockGet.mockResolvedValue({
			data: { instalments: [{ label: 'Paid', amount: 10, state: 'paid' }] },
		})
		const empty = mount(GrantPayAdvanceDialog, {
			props: { caseId: 'c' },
			global: { stubs: STUBS },
		})
		await flushPromises()
		expect(empty.find('[data-testid="pay-advance-empty"]').exists()).toBe(true)
		expect(
			empty.find('[data-testid="pay-advance-submit"]').attributes('disabled'),
		).toBeDefined()

		mockGet.mockResolvedValue({
			data: { instalments: [{ label: 'Next', amount: 10, state: 'planned' }] },
		})
		mockPost.mockRejectedValue({
			response: {
				data: {
					message: 'Finance did not take the advance. Try again later.',
				},
			},
		})
		const refused = mount(GrantPayAdvanceDialog, {
			props: { caseId: 'c' },
			global: { stubs: STUBS },
		})
		await flushPromises()
		await refused.find('[data-testid="pay-advance-submit"]').trigger('click')
		await flushPromises()
		expect(refused.find('[data-testid="pay-advance-error"]').text()).toBe(
			'Finance did not take the advance. Try again later.',
		)
		expect(refused.emitted('close')).toBeFalsy()
	})
})

describe('RecordFindingDialog', () => {
	it('posts the chosen verdict with its motivation once both are given', async () => {
		mockGet.mockResolvedValue({
			data: { verdicts: [{ key: 'upheld', label: 'Upheld' }], findings: [] },
		})
		mockPost.mockResolvedValue({ data: { id: 'f-1' } })
		const wrapper = mount(RecordFindingDialog, {
			props: { caseId: 'case-1' },
			global: { stubs: STUBS },
		})
		await flushPromises()

		expect(mockGet).toHaveBeenCalledWith(
			'/apps/dossiq/api/cases/case-1/findings',
		)
		expect(
			wrapper
				.find('[data-testid="record-finding-submit"]')
				.attributes('disabled'),
		).toBeDefined()
		wrapper.vm.verdict = 'upheld'
		await wrapper
			.find('[data-testid="record-finding-motivation"]')
			.setValue('  The letter was late.  ')
		await wrapper.find('[data-testid="record-finding-submit"]').trigger('click')
		await flushPromises()

		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/cases/case-1/findings',
			{ verdict: 'upheld', motivation: 'The letter was late.' },
		)
		expect(wrapper.emitted('done')[0][0]).toEqual({ id: 'f-1' })
		expect(wrapper.emitted('close')).toBeTruthy()
	})

	it('says so when the case type offers no verdicts, and keeps a refusal in the dialog', async () => {
		mockGet.mockResolvedValue({ data: { verdicts: [], findings: [] } })
		const empty = mount(RecordFindingDialog, {
			props: { caseId: 'c' },
			global: { stubs: STUBS },
		})
		await flushPromises()
		expect(empty.find('[data-testid="record-finding-empty"]').exists()).toBe(
			true,
		)

		mockGet.mockResolvedValue({
			data: { verdicts: [{ key: 'upheld', label: 'Upheld' }] },
		})
		mockPost.mockRejectedValue({
			response: {
				data: {
					message: 'Choose one of the verdicts this case type offers.',
				},
			},
		})
		const refused = mount(RecordFindingDialog, {
			props: { caseId: 'c' },
			global: { stubs: STUBS },
		})
		await flushPromises()
		refused.vm.verdict = 'upheld'
		await refused
			.find('[data-testid="record-finding-motivation"]')
			.setValue('Because.')
		await refused.find('[data-testid="record-finding-submit"]').trigger('click')
		await flushPromises()
		expect(refused.find('[data-testid="record-finding-error"]').text()).toBe(
			'Choose one of the verdicts this case type offers.',
		)
		expect(refused.emitted('close')).toBeFalsy()
	})
})
