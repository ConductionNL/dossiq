// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A document template an administrator adds in Filinq is offered in the case's
 * generate dialog, and generating it asks the case's endpoint by its prefixed id.
 *
 * @spec openspec/specs/generate-fills-per-template/spec.md
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { filinqTemplateOptions } from '../../src/utils/filinqTemplates.js'

/**
 * A stub that renders its slots.
 *
 * @param {string} name The component name.
 * @return {object} The stub.
 */
function stub(name) {
	return defineComponent({
		name,
		props: ['modelValue', 'label', 'options', 'type', 'disabled'],
		emits: ['update:modelValue', 'click', 'closing'],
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

const LIBRARY = {
	id: 'verdagingsbrief',
	title: 'Verdagingsbrief',
	category: 'document',
	fills: [],
}
const FILINQ = {
	id: 'tpl-9',
	name: 'Ontvangstbevestiging',
	format: 'A4',
	description: 'Bevestigt de ontvangst',
}

/**
 * Mount the dialog with the library and Filinq answering.
 *
 * @param {Function} filinq What Filinq's list answers.
 * @return {Promise<object>} The wrapper.
 */
async function mountWith(filinq) {
	axios.get.mockImplementation((url) => {
		if (String(url).includes('/apps/filinq/api/templates/for-object')) {
			return filinq()
		}
		return Promise.resolve({
			data: String(url).includes('/api/templates')
				? { results: [LIBRARY] }
				: { id: 'case-1' },
		})
	})
	const wrapper = mount(GenerateDocumentDialog, {
		props: { open: true, caseId: 'case-1' },
		global: { mocks: { $route: { params: { id: 'case-1' } } } },
	})
	await flushPromises()
	return wrapper
}

describe('Filinq document templates in the generate dialog', () => {
	it('offers a template added in Filinq beside the library', async () => {
		const wrapper = await mountWith(() =>
			Promise.resolve({ data: { results: [FILINQ] } }),
		)
		const options = wrapper
			.findComponent({ name: 'CnChoiceCards' })
			.props('options')

		expect(options.map((option) => option.label)).toEqual([
			'Verdagingsbrief',
			'Ontvangstbevestiging',
		])
		expect(options[1]).toEqual({
			value: 'filinq:tpl-9',
			label: 'Ontvangstbevestiging',
			description: 'Bevestigt de ontvangst',
		})
		expect(axios.get).toHaveBeenCalledWith(
			expect.stringContaining(
				'/apps/filinq/api/templates/for-object?register=dossiq&schema=case',
			),
		)
	})

	it('keeps the library alone when Filinq does not answer', async () => {
		const wrapper = await mountWith(() => Promise.reject(new Error('404')))

		expect(
			wrapper
				.findComponent({ name: 'CnChoiceCards' })
				.props('options')
				.map((option) => option.value),
		).toEqual(['verdagingsbrief'])
		expect(wrapper.vm.error).toBe('')
	})

	it('asks the case to generate a Filinq template by its prefixed id', async () => {
		const wrapper = await mountWith(() =>
			Promise.resolve({ data: { results: [FILINQ] } }),
		)
		axios.post.mockResolvedValue({ data: { informatieobject: 'inf-9' } })
		wrapper.vm.templateId = 'filinq:tpl-9'

		await wrapper.vm.onGenerate()

		expect(axios.post).toHaveBeenLastCalledWith(
			expect.stringContaining(
				'/apps/dossiq/api/cases/case-1/dossier/generate',
			),
			{ templateId: 'filinq:tpl-9' },
		)
		expect(wrapper.vm.generated).toEqual({ informatieobject: 'inf-9' })
	})

	it('still generates a library template through the case', async () => {
		const wrapper = await mountWith(() =>
			Promise.resolve({ data: { results: [] } }),
		)
		axios.post.mockResolvedValue({ data: { ok: true } })
		wrapper.vm.templateId = 'verdagingsbrief'

		await wrapper.vm.onGenerate()

		expect(axios.post).toHaveBeenLastCalledWith(
			expect.stringContaining(
				'/apps/dossiq/api/cases/case-1/dossier/generate',
			),
			{ templateId: 'verdagingsbrief' },
		)
	})
})

describe('filinqTemplates', () => {
	it('leaves out a row without an id and sorts by name', () => {
		expect(
			filinqTemplateOptions([
				{ name: 'x' },
				{ id: 'b', name: 'B' },
				{ id: 'a' },
			]).map((o) => o.label),
		).toEqual(['a', 'B'])
		expect(filinqTemplateOptions(null)).toEqual([])
	})
})
