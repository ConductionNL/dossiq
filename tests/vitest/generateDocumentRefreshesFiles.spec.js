// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A generated letter lands in the case folder: the dialog tells the page, so a
 * Files tab already open reads its folder again instead of showing the drop
 * zone until a reload.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const busEmit = vi.fn()
vi.mock('@nextcloud/event-bus', () => ({
	emit: (...args) => busEmit(...args),
	subscribe: vi.fn(),
	unsubscribe: vi.fn(),
}))

/**
 * A stub that renders its slots.
 *
 * @param {string} name The component name.
 * @return {object} The stub.
 */
function stub(name) {
	return defineComponent({
		name,
		render() {
			return h('div', { class: name }, [
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	})
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: stub('NcButton'),
	NcDialog: stub('NcDialog'),
	NcNoteCard: stub('NcNoteCard'),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnChoiceCards: stub('CnChoiceCards'),
	CnDialog: stub('CnDialog'),
	CnStatusBadge: stub('CnStatusBadge'),
}))

const { default: GenerateDocumentDialog } =
	await import('../../src/dialogs/GenerateDocumentDialog.vue')

/**
 * Mount the dialog over one case with one template chosen.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountDialog() {
	axios.get.mockImplementation((url) =>
		Promise.resolve({
			data: String(url).includes('/api/templates')
				? {
						results: [
							{
								id: 'brief',
								title: 'Brief',
								category: 'document',
								fills: [],
							},
						],
					}
				: { id: 'case-1', title: 'Fietspad' },
		}),
	)
	const wrapper = mount(GenerateDocumentDialog, {
		props: { open: true, caseId: 'case-1' },
		global: { mocks: { $route: { params: { id: 'case-1' } } } },
	})
	await flushPromises()
	wrapper.vm.templateId = 'brief'
	return wrapper
}

describe('GenerateDocumentDialog refreshes the page', () => {
	beforeEach(() => {
		busEmit.mockClear()
		axios.post = vi.fn()
	})

	it('asks the page to refresh once the letter is generated', async () => {
		axios.post.mockResolvedValue({ data: { fileId: 7, name: 'Brief.docx' } })
		const wrapper = await mountDialog()
		await wrapper.vm.onGenerate()
		expect(busEmit).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(wrapper.emitted('generated')).toHaveLength(1)
	})

	it('does not refresh when generating fails', async () => {
		axios.post.mockRejectedValue(new Error('no'))
		const wrapper = await mountDialog()
		await wrapper.vm.onGenerate()
		expect(busEmit).not.toHaveBeenCalledWith(
			'cn:page:refresh',
			expect.anything(),
		)
	})
})
