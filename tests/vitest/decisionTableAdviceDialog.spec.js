// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Advice from the decision table: the dialog builds its inputs from the
 * table the route describes, asks for advice, and saves the choice. Another
 * outcome than the advice needs a reason before anything is posted.
 *
 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
 */

import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import DecisionTableAdviceDialog from '../../src/dialogs/DecisionTableAdviceDialog.vue'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const action = manifest.pages
	.find((page) => page.id === 'CaseDetail')
	.config.headerActions.find((entry) => entry.id === 'advice-from-decision-table')
const CASE_ID = '22222222-2222-4222-8222-222222222222'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn() },
}))

vi.mock('@nextcloud/event-bus', () => ({ emit: vi.fn() }))

/**
 * Mount the dialog as the manifest action configures it, over a two-input table.
 *
 * @return {Promise<{wrapper: object, axios: object}>} The dialog and the axios double.
 */
async function mountDialog() {
	const axios = (await import('@nextcloud/axios')).default
	axios.get.mockResolvedValue({
		data: {
			inputs: [
				{ name: 'behaviour', options: ['A', 'B'] },
				{ name: 'consequence', options: ['1', '2'] },
			],
			outcomes: ['Waarschuwen', 'Last onder dwangsom'],
		},
	})
	axios.post.mockImplementation((url) => {
		if (String(url).endsWith('/decision-advice/recommend')) {
			return Promise.resolve({
				data: { recommendation: 'Last onder dwangsom' },
			})
		}
		return Promise.resolve({ data: { id: 'advice-1' } })
	})

	const wrapper = mount(DecisionTableAdviceDialog, {
		props: { ...action.props, caseId: CASE_ID },
		global: {
			stubs: {
				NcDialog: { template: '<div><slot /><slot name="actions" /></div>' },
				NcSelect: {
					props: ['modelValue', 'options', 'inputLabel'],
					emits: ['update:modelValue'],
					template:
						'<label :data-label="inputLabel"><select @change="$emit(\'update:modelValue\', $event.target.value)"><option v-for="o in options" :key="o" :value="o">{{ o }}</option></select></label>',
				},
				NcButton: {
					props: ['disabled'],
					emits: ['click'],
					template:
						'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
				},
				NcTextArea: {
					props: ['modelValue'],
					emits: ['update:modelValue'],
					template:
						'<textarea @input="$emit(\'update:modelValue\', $event.target.value)" />',
				},
			},
		},
	})
	await flushPromises()

	return { wrapper, axios }
}

/**
 * Pick a value in the select with this test id.
 *
 * @param {object} wrapper The dialog.
 * @param {string} testId The select's test id.
 * @param {string} value The value.
 * @return {Promise<void>}
 */
async function pick(wrapper, testId, value) {
	await wrapper.find(`[data-testid="${testId}"] select`).setValue(value)
}

describe('DecisionTableAdviceDialog', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('is offered only when the case type names a decision table', () => {
		expect(action.target).toBe('DecisionTableAdviceDialog')
		expect(JSON.stringify(action.visibleWhen)).toContain(
			'@context.caseType.adviceDecisionTable',
		)
	})

	it('builds one labelled select per input the table declares', async () => {
		const { wrapper, axios } = await mountDialog()

		expect(axios.get).toHaveBeenCalledWith(
			expect.stringContaining(`/api/cases/${CASE_ID}/decision-advice`),
		)
		expect(
			wrapper
				.find('[data-testid="decision-table-advice-input-behaviour"]')
				.attributes('data-label'),
		).toBe('Behaviour')
		expect(
			wrapper
				.find('[data-testid="decision-table-advice-input-consequence"]')
				.attributes('data-label'),
		).toBe('Consequence')
	})

	it('accepting the advice posts it without a reason', async () => {
		const { wrapper, axios } = await mountDialog()
		await pick(wrapper, 'decision-table-advice-input-behaviour', 'A')
		await pick(wrapper, 'decision-table-advice-input-consequence', '2')
		await wrapper
			.find('[data-testid="decision-table-advice-ask"]')
			.trigger('click')
		await flushPromises()

		expect(
			wrapper
				.find('[data-testid="decision-table-advice-recommendation"]')
				.text(),
		).toContain('Last onder dwangsom')

		await wrapper
			.find('[data-testid="decision-table-advice-save"]')
			.trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenLastCalledWith(
			expect.stringMatching(/\/decision-advice$/),
			{
				inputs: { behaviour: 'A', consequence: '2' },
				outcome: 'Last onder dwangsom',
				reason: '',
			},
		)
		expect(
			wrapper.find('[data-testid="decision-table-advice-done"]').exists(),
		).toBe(true)
	})

	it('another outcome without a reason is refused before anything is saved', async () => {
		const { wrapper, axios } = await mountDialog()
		await pick(wrapper, 'decision-table-advice-input-behaviour', 'A')
		await pick(wrapper, 'decision-table-advice-input-consequence', '2')
		await wrapper
			.find('[data-testid="decision-table-advice-ask"]')
			.trigger('click')
		await flushPromises()
		await pick(wrapper, 'decision-table-advice-outcome', 'Waarschuwen')

		await wrapper
			.find('[data-testid="decision-table-advice-save"]')
			.trigger('click')
		await flushPromises()

		expect(
			wrapper.find('[data-testid="decision-table-advice-error"]').text(),
		).toBe('Give a reason for choosing another outcome')
		expect(axios.post).toHaveBeenCalledTimes(1)
	})
})
