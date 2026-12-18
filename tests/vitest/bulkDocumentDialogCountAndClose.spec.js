// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * BulkDocumentActionDialog's count line and its close button (dossiq #6603,
 * #6604): opened from the Files tab the dialog counts the ticked files, and
 * once the action has run the button reads Close instead of Cancel.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.mock('@nextcloud/axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showError: vi.fn() }))
vi.mock('@nextcloud/event-bus', () => ({ emit: vi.fn() }))

function control(name) {
	return defineComponent({
		name,
		props: [
			'modelValue',
			'inputLabel',
			'label',
			'options',
			'reduce',
			'clearable',
			'disabled',
			'canClose',
			'name',
			'type',
		],
		emits: ['update:modelValue', 'closing'],
		render() {
			return h(
				'div',
				{ class: name },
				this.$slots.default?.() ?? this.$slots.actions?.() ?? [],
			)
		},
	})
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: control('NcButton'),
	NcDialog: control('NcDialog'),
	NcNoteCard: control('NcNoteCard'),
	NcSelect: control('NcSelect'),
}))

const { default: BulkDocumentActionDialog } =
	await import('../../src/modals/BulkDocumentActionDialog.vue')

describe('BulkDocumentActionDialog count and close', () => {
	it('counts the files ticked in the Files tab when no record ids are handed in', () => {
		const wrapper = mount(BulkDocumentActionDialog, {
			props: { mode: 'mark-final', caseId: 'case-1', fileIds: [5950, 5954] },
		})
		expect(wrapper.vm.selectedCount).toBe(2)
	})

	it('counts the record ids a row menu hands in', () => {
		const wrapper = mount(BulkDocumentActionDialog, {
			props: { mode: 'mark-final', caseId: 'case-1', selectedIds: ['join-1'] },
		})
		expect(wrapper.vm.selectedCount).toBe(1)
	})

	it('reads Cancel before the action and Close once a result or an error shows', async () => {
		const wrapper = mount(BulkDocumentActionDialog, {
			props: { mode: 'mark-final', caseId: 'case-1', fileIds: [1] },
		})
		expect(wrapper.vm.ranOrFailed).toBe(false)
		wrapper.vm.results = [{ success: true }]
		expect(wrapper.vm.ranOrFailed).toBe(true)
		wrapper.vm.results = []
		wrapper.vm.error = 'It failed'
		expect(wrapper.vm.ranOrFailed).toBe(true)
	})
})
