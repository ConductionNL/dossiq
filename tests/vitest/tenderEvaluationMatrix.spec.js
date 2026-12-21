// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The tender's evaluation matrix (board DqTender Beoordelingsmatrix): it draws
 * what the scoring endpoint answers, one column per award criterion with its
 * weight, the price under the bidder, the total and the rank, and says so when
 * the matrix cannot be read.
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TenderEvaluationMatrix from '../../src/components/case/TenderEvaluationMatrix.vue'

const mockGet = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...a) => mockGet(...a) } }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (u, p) => u.replace('{caseId}', p.caseId),
}))
vi.mock('../../src/modals/SubCaseCreateModal.vue', () => ({
	default: { name: 'SubCaseCreateModal', render: () => null },
}))

const STUBS = {
	BidScoreDialog: { template: '<div data-testid="bid-score-dialog" />' },
	SubCaseCreateModal: {
		props: ['parentCase', 'defaultTitle'],
		template:
			'<div data-testid="sub-case-create" :data-parent="parentCase" :data-title="defaultTitle" />',
	},
	NcButton: {
		emits: ['click'],
		template:
			'<button v-bind="$attrs" @click="$emit(\'click\')"><slot /></button>',
	},
	NcLoadingIcon: true,
}

const MATRIX = {
	formula: { key: 'relative-price', title: 'Relative price' },
	criteria: [
		{ key: 'prijs', label: 'Prijs', weight: 0.4 },
		{ key: 'planVanAanpak', label: 'Plan van aanpak', weight: 0.3 },
	],
	evaluators: 2,
	rows: [
		{
			id: 'b1',
			name: 'Groenwerk Zuid B.V.',
			price: 1712000,
			scores: { prijs: 8.6, planVanAanpak: 8 },
			total: 8.2,
			rank: 1,
			evaluations: 2,
		},
		{
			id: 'b2',
			name: 'Terra Buitenruimte',
			price: null,
			scores: { prijs: null, planVanAanpak: null },
			total: null,
			rank: null,
			evaluations: 0,
		},
	],
}

/**
 * Mount the card for one case.
 *
 * @return {object} The wrapper.
 */
function mountMatrix() {
	return mount(TenderEvaluationMatrix, {
		props: { objectId: 'case-1' },
		global: { stubs: STUBS },
	})
}

describe('TenderEvaluationMatrix', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('draws one column per criterion and a row per bidder, ranked as the server answers', async () => {
		mockGet.mockResolvedValue({ data: MATRIX })
		const wrapper = mountMatrix()
		await flushPromises()

		expect(mockGet).toHaveBeenCalledWith(
			'/apps/dossiq/api/cases/case-1/scoring/matrix',
		)
		const head = wrapper.findAll('thead th').map((th) => th.text())
		expect(head[1]).toContain('Prijs')
		expect(head[1]).toContain('40')
		expect(head[2]).toContain('Plan van aanpak')
		expect(head).toHaveLength(5)

		const rows = wrapper.findAll('tbody tr')
		expect(rows).toHaveLength(2)
		expect(rows[0].text()).toContain('Groenwerk Zuid B.V.')
		expect(rows[0].text()).toContain('8.6')
		expect(rows[0].classes()).toContain('tender-matrix__row--first')
		expect(rows[1].findAll('td').map((td) => td.text())).toEqual([
			'–',
			'–',
			'–',
			'–',
		])
		expect(wrapper.text()).toContain('Formula: Relative price')
	})

	it('says how many of the declared evaluators scored, and only who scored when none is declared', async () => {
		mockGet.mockResolvedValue({ data: { ...MATRIX, expectedEvaluators: 3 } })
		const declared = mountMatrix()
		await flushPromises()
		expect(declared.find('.tender-matrix__lead').text()).toBe(
			'Average of 2 of 3 evaluators, scores 0 to 10 per criterion',
		)

		mockGet.mockResolvedValue({ data: MATRIX })
		const undeclared = mountMatrix()
		await flushPromises()
		// The old %n line: without a catalogue jsdom leaves %n as it is, so only its shape is checked.
		expect(undeclared.find('.tender-matrix__lead').text()).toMatch(
			/^Average of \S+ evaluators, scores 0 to 10 per criterion$/,
		)
	})

	it('opens the score dialog from Enter my scores', async () => {
		mockGet.mockResolvedValue({ data: MATRIX })
		const wrapper = mountMatrix()
		await flushPromises()

		expect(wrapper.find('[data-testid="bid-score-dialog"]').exists()).toBe(false)
		await wrapper.find('[data-testid="tender-matrix-score"]').trigger('click')
		expect(wrapper.find('[data-testid="bid-score-dialog"]').exists()).toBe(true)
	})

	it('plans a consensus meeting as a sub-case of the tender', async () => {
		mockGet.mockResolvedValue({ data: MATRIX })
		const wrapper = mountMatrix()
		await flushPromises()

		expect(wrapper.find('[data-testid="sub-case-create"]').exists()).toBe(false)
		await wrapper
			.find('[data-testid="tender-matrix-calibrate"]')
			.trigger('click')
		const modal = wrapper.find('[data-testid="sub-case-create"]')
		expect(modal.attributes('data-parent')).toBe('case-1')
		expect(modal.attributes('data-title')).toBe('Consensus meeting')
	})

	it('says the matrix could not be read when the endpoint fails', async () => {
		mockGet.mockRejectedValue(new Error('down'))
		const wrapper = mountMatrix()
		await flushPromises()

		expect(wrapper.text()).toContain('The evaluation matrix could not be read.')
		expect(wrapper.find('table').exists()).toBe(false)
	})
})
