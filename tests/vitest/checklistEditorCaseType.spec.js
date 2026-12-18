// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A checklist must have a case type (Ruben's decision of 8 Dec 2026 on
 * dossiq#6025): the editor asks for it, required, from the case types by
 * their title.
 *
 * @spec openspec/specs/inspection-checklists/spec.md#inspection-checklist-admin-ui
 */

import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

function stub(tag) {
	return {
		render() {
			return h(tag, this.$slots.default ? this.$slots.default() : [])
		},
	}
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: stub('button'),
	NcLoadingIcon: stub('span'),
	NcEmptyContent: stub('div'),
	NcIconSvgWrapper: stub('span'),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnConfirmDialog: stub('div'),
	CnFormDialog: stub('div'),
	CnObjectRow: stub('div'),
	CnRowActions: stub('span'),
}))
const fetchCollection = vi.fn()
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => ({ fetchCollection }),
}))

const ChecklistTemplatesTab = (
	await import('../../src/views/settings/tabs/ChecklistTemplatesTab.vue')
).default

describe('the checklist editor case type (dossiq#6025)', () => {
	it('requires a case type, offered by title, right after the name', () => {
		const schema = ChecklistTemplatesTab.computed.templateSchema.call({
			caseTypes: [
				{ id: 'ct-1', title: 'Toezichtzaak bouw' },
				{ '@self': { id: 'ct-2' }, name: 'Handhaving' },
				{ title: 'no id' },
			],
		})
		expect(schema.required).toEqual(['name', 'caseTypeRef'])
		expect(schema.properties.caseTypeRef.enum).toEqual(['ct-1', 'ct-2'])
		expect(schema.properties.caseTypeRef['x-enum-labels']).toEqual({
			'ct-1': 'Toezichtzaak bouw',
			'ct-2': 'Handhaving',
		})
		const props = schema.properties
		expect(
			Object.keys(props)
				.sort((a, b) => props[a].order - props[b].order)
				.slice(0, 2),
		).toEqual(['name', 'caseTypeRef'])
	})

	it('offers no choices before the case types are loaded', () => {
		const schema = ChecklistTemplatesTab.computed.templateSchema.call({})
		expect(schema.properties.caseTypeRef.enum).toEqual([])
	})

	it('loads the case types, and none when the store fails', async () => {
		const vm = { caseTypes: [] }
		fetchCollection.mockResolvedValueOnce([{ id: 'ct-1', title: 'A' }])
		await ChecklistTemplatesTab.methods.loadCaseTypes.call(vm)
		expect(fetchCollection).toHaveBeenCalledWith('caseType', { _limit: 200 })
		expect(vm.caseTypes).toEqual([{ id: 'ct-1', title: 'A' }])

		fetchCollection.mockRejectedValueOnce(new Error('down'))
		await ChecklistTemplatesTab.methods.loadCaseTypes.call(vm)
		expect(vm.caseTypes).toEqual([])
	})
})
