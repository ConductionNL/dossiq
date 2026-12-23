// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The workflows band of an installed package: it reads the flows and
 * checklists once each, activates or deactivates a flow through the
 * lifecycle routes, says what happened, and saves a flow as JSON.
 *
 * @spec openspec/specs/vth-admin-settings/spec.md
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
const mockPost = vi.fn()
const mockSuccess = vi.fn()
const mockError = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { get: (...a) => mockGet(...a), post: (...a) => mockPost(...a) },
}))
vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: (...a) => mockSuccess(...a),
	showError: (...a) => mockError(...a),
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (_, k) => String(vars[k] ?? `{${k}}`)),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnStatusBadge: { name: 'CnStatusBadge', template: '<span />' },
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: { name: 'NcButton', template: '<button><slot /></button>' },
}))

const { default: PackageWorkflowsBand } =
	await import('../../src/views/settings/components/PackageWorkflowsBand.vue')

/**
 * Answer the two list reads with these rows.
 *
 * @param {Array<object>} flows The workflow templates.
 * @param {Array<object>} checklists The checklist templates.
 * @return {void}
 */
function lists(flows = [], checklists = []) {
	mockGet.mockImplementation(async (url) => ({
		data: { results: url.endsWith('/workflowTemplate') ? flows : checklists },
	}))
}

/**
 * The band, mounted and loaded.
 *
 * @return {Promise<object>} The wrapper.
 */
async function band() {
	const wrapper = shallowMount(PackageWorkflowsBand, {
		props: { pkg: { lists: { flows: [], checklists: [] } } },
	})
	await flushPromises()
	return wrapper
}

describe('PackageWorkflowsBand', () => {
	beforeEach(() => {
		mockGet.mockReset()
		mockPost.mockReset()
		mockSuccess.mockReset()
		mockError.mockReset()
	})
	afterEach(() => vi.restoreAllMocks())

	it('reads the flows and the checklists once each, bounded', async () => {
		lists([{ id: 'f1' }], [{ id: 'c1' }])

		const wrapper = await band()

		expect(mockGet).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/workflowTemplate',
			{ params: { _limit: 500 } },
		)
		expect(mockGet).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/inspectionChecklistTemplate',
			{
				params: { _limit: 200 },
			},
		)
		expect(wrapper.vm.flows).toEqual([{ id: 'f1' }])
		expect(wrapper.vm.checklists).toEqual([{ id: 'c1' }])
		expect(wrapper.vm.loading).toBe(false)
	})

	it('says the workflows could not be read when a read fails', async () => {
		mockGet.mockRejectedValue(new Error('down'))

		const wrapper = await band()

		expect(wrapper.vm.error).toBe('The workflows could not be read.')
		expect(wrapper.vm.loading).toBe(false)
	})

	it('deactivates through deprecate and activates through publish, then reads again', async () => {
		lists()
		const wrapper = await band()
		mockPost.mockResolvedValue({ data: {} })

		await wrapper.vm.runAct({ id: 'f 1', act: 'deactivate', title: 'Toezicht' })
		await wrapper.vm.runAct({ id: 'f2', act: 'activate', title: 'Handhaving' })

		expect(mockPost.mock.calls.map((call) => call[0])).toEqual([
			'/apps/dossiq/api/workflow-definitions/f%201/deprecate',
			'/apps/dossiq/api/workflow-definitions/f2/publish',
		])
		expect(mockSuccess.mock.calls.map((call) => call[0])).toEqual([
			'Toezicht is no longer active.',
			'Handhaving is active.',
		])
		expect(mockGet).toHaveBeenCalledTimes(6)
		expect(wrapper.vm.busy).toBe('')
	})

	it("shows the server's refusal, or a sentence of its own", async () => {
		lists()
		const wrapper = await band()

		mockPost.mockRejectedValueOnce({
			response: { data: { message: 'Draft has no steps' } },
		})
		await wrapper.vm.runAct({ id: 'f1', act: 'activate', title: 'x' })
		mockPost.mockRejectedValueOnce(new Error('network'))
		await wrapper.vm.runAct({ id: 'f1', act: 'activate', title: 'x' })

		expect(mockError.mock.calls.map((call) => call[0])).toEqual([
			'Draft has no steps',
			'That change could not be saved.',
		])
		expect(mockSuccess).not.toHaveBeenCalled()
		expect(wrapper.vm.busy).toBe('')
	})

	it('saves a flow as JSON named after its title, and nothing for an unknown id', async () => {
		lists([{ id: 'f1', title: '(Toezicht Bouw & Wonen)' }])
		const wrapper = await band()
		const click = vi
			.spyOn(HTMLAnchorElement.prototype, 'click')
			.mockImplementation(() => {})
		URL.createObjectURL = vi.fn(() => 'blob:1')
		URL.revokeObjectURL = vi.fn()
		const create = vi.spyOn(document, 'createElement')

		wrapper.vm.download('f1')
		wrapper.vm.download('missing')

		expect(click).toHaveBeenCalledTimes(1)
		const link = create.mock.results.find(
			(result) => result.value?.tagName === 'A',
		).value
		expect(link.download).toBe('toezicht-bouw-wonen.json')
		expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:1')
	})

	it('opens a flow on its own page', async () => {
		lists()
		const wrapper = await band()

		expect(wrapper.vm.flowUrl('a/b')).toBe('/apps/dossiq/flows/a%2Fb')
	})
})
