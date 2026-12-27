// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Deviating from a recommendation (#6061): the outcomes come from the
 * manifest, a reason of at least twenty characters is needed, the endpoint the
 * manifest names is posted, and a refusal is shown as the server words it.
 *
 * @spec openspec/specs/enforcement-lhs/spec.md
 */

import { shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockPost = vi.fn()
const mockEmit = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { post: (...a) => mockPost(...a) } }))
vi.mock('@nextcloud/event-bus', () => ({ emit: (...a) => mockEmit(...a) }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (_, k) => String(vars[k] ?? `{${k}}`)),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		template: '<div><slot /><slot name="actions" /></div>',
	},
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: { name: 'NcButton', template: '<button><slot /></button>' },
}))
vi.mock('@nextcloud/vue/components/NcSelect', () => ({
	default: { name: 'NcSelect', template: '<div />' },
}))
vi.mock('@nextcloud/vue/components/NcTextArea', () => ({
	default: { name: 'NcTextArea', template: '<div />' },
}))

const { default: RecordDeviationDialog } =
	await import('../../src/dialogs/RecordDeviationDialog.vue')

const REASON = 'Overtreder heeft al hersteld voor de controle.'

/**
 * The dialog for one recommendation.
 *
 * @return {object} The wrapper.
 */
function dialog() {
	return shallowMount(RecordDeviationDialog, {
		props: {
			recommendationId: 'rec-1',
			endpoint: '/api/lhs/override',
			outcomes: { warning: 'Warning', penalty: 'Penalty payment' },
		},
	})
}

describe('RecordDeviationDialog', () => {
	beforeEach(() => {
		mockPost.mockReset()
		mockEmit.mockReset()
	})

	it('offers the manifest outcomes and says how long the reason must be', () => {
		const vm = dialog().vm

		expect(vm.outcomeOptions).toEqual([
			{ value: 'warning', label: 'Warning' },
			{ value: 'penalty', label: 'Penalty payment' },
		])
		expect(vm.reasonHelp).toBe('At least 20 characters.')
	})

	it('saves only with an outcome and a reason of twenty characters', async () => {
		const vm = dialog().vm
		expect(vm.canSave).toBe(false)

		vm.outcome = 'warning'
		vm.reason = '   kort, te kort      '
		expect(vm.canSave).toBe(false)
		await vm.save()
		expect(mockPost).not.toHaveBeenCalled()

		vm.reason = REASON
		expect(vm.canSave).toBe(true)
	})

	it('posts the chosen outcome and the trimmed reason, refreshes the page and closes', async () => {
		const wrapper = dialog()
		mockPost.mockResolvedValueOnce({ data: {} })
		wrapper.vm.outcome = 'penalty'
		wrapper.vm.reason = `  ${REASON}  `

		await wrapper.vm.save()

		expect(mockPost).toHaveBeenCalledWith('/apps/dossiq/api/lhs/override', {
			recommendationId: 'rec-1',
			intervention: 'penalty',
			justification: REASON,
		})
		expect(mockEmit).toHaveBeenCalledWith('cn:page:refresh')
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(wrapper.vm.busy).toBe(false)
	})

	it("shows the server's refusal, or a sentence of its own, and stays open", async () => {
		const wrapper = dialog()
		wrapper.vm.outcome = 'warning'
		wrapper.vm.reason = REASON

		mockPost.mockRejectedValueOnce({
			response: { data: { error: 'You do not handle this case.' } },
		})
		await wrapper.vm.save()
		expect(wrapper.vm.error).toBe('You do not handle this case.')

		mockPost.mockRejectedValueOnce(new Error('network'))
		await wrapper.vm.save()
		expect(wrapper.vm.error).toBe('The deviation could not be recorded.')
		expect(wrapper.emitted('close')).toBeUndefined()
		expect(mockEmit).not.toHaveBeenCalled()
	})
})
