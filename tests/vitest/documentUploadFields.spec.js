// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The upload dialog with the upload fields buildiq serves for the case
 * (uploadFields, buildiq REQ-OBPL-009): a served label names the control, a
 * readOnly field shows its default and cannot be changed, a hidden field is
 * not drawn and its default is still saved, an editable default fills only
 * an empty control. Without an answer the dialog is as it was; the Document
 * properties dialog on an existing file never asks.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const mockGet = vi.fn()
const mockPost = vi.fn()
const mockPatch = vi.fn()

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...a) => mockGet(...a),
		post: (...a) => mockPost(...a),
		patch: (...a) => mockPatch(...a),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
const mockShowError = vi.fn()
const mockShowSuccess = vi.fn()
vi.mock('@nextcloud/dialogs', () => ({
	showError: (...a) => mockShowError(...a),
	showSuccess: (...a) => mockShowSuccess(...a),
}))
vi.mock('@nextcloud/event-bus', () => ({ emit: vi.fn() }))

const mockUploadFields = vi.fn()
vi.mock('../../src/services/servedPageLayout.js', () => ({
	fetchCaseUploadFields: (...a) => mockUploadFields(...a),
}))

/**
 * A form-control stub that keeps its v-model and forwards a click.
 *
 * @param {string} name The component name.
 * @return {object} The stub component.
 */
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
			'required',
			'placeholder',
			'multiple',
			'taggable',
			'pushTags',
			'size',
			'value',
			'error',
			'disabled',
			'type',
		],
		emits: ['update:modelValue', 'click'],
		render() {
			return h(
				'div',
				{
					class: name,
					onClick: () => this.$emit('click'),
				},
				this.$slots.default ? this.$slots.default() : [],
			)
		},
	})
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: control('NcButton'),
	NcEmptyContent: control('NcEmptyContent'),
	NcModal: control('NcModal'),
	NcProgressBar: control('NcProgressBar'),
	NcSelect: control('NcSelect'),
	NcTextArea: control('NcTextArea'),
	NcTextField: control('NcTextField'),
}))

const { default: DocumentMetadataDialog } =
	await import('../../src/modals/DocumentMetadataDialog.vue')

const TYPES = [
	{
		id: 'iot-1',
		description: 'Aanvraag',
		vertrouwelijkheidaanduiding: 'openbaar',
	},
	{
		id: 'iot-2',
		description: 'Advies',
		vertrouwelijkheidaanduiding: 'zaakvertrouwelijk',
	},
]

beforeEach(() => {
	mockGet.mockReset()
	mockUploadFields.mockReset()
	mockGet.mockImplementation((url) =>
		Promise.resolve({
			data: url.includes('informatieobjecttype')
				? { results: TYPES }
				: { results: [] },
		}),
	)
	mockUploadFields.mockResolvedValue({})
})

/**
 * Mount the dialog and let its reads settle.
 *
 * @param {object} [props] Props laid over an upload on case-1.
 * @return {Promise<object>} The mounted wrapper.
 */
async function mountDialog(props = {}) {
	const wrapper = mount(DocumentMetadataDialog, {
		props: { files: [], caseId: 'case-1', ...props },
	})
	await flushPromises()
	return wrapper
}

/**
 * The control with the given label.
 *
 * @param {object} wrapper The mounted dialog.
 * @param {string} label The label it carries.
 * @return {object|undefined} The control's component wrapper.
 */
function labelled(wrapper, label) {
	return [
		...wrapper.findAllComponents({ name: 'NcSelect' }),
		...wrapper.findAllComponents({ name: 'NcTextField' }),
		...wrapper.findAllComponents({ name: 'NcTextArea' }),
	].find((c) => (c.props('inputLabel') || c.props('label')) === label)
}

describe('DocumentMetadataDialog with served upload fields', () => {
	it('asks for the case it uploads to, and is unchanged without an answer', async () => {
		const wrapper = await mountDialog()
		expect(mockUploadFields).toHaveBeenCalledWith('case-1')
		for (const label of [
			'Document type',
			'Direction',
			'Confidentiality',
			'Title',
			'Keywords',
			'Description',
		]) {
			expect(labelled(wrapper, label)?.props('disabled')).toBeFalsy()
		}
		expect(wrapper.vm.selectedClassification).toBe('')
	})

	it('shows a readOnly default locked, and a served label', async () => {
		mockUploadFields.mockResolvedValue({
			confidentiality: {
				label: '',
				visibility: 'readOnly',
				default: 'intern',
			},
			documentType: {
				label: 'Soort document',
				visibility: 'editable',
				default: null,
			},
		})
		const wrapper = await mountDialog()
		expect(wrapper.vm.selectedClassification).toBe('intern')
		expect(labelled(wrapper, 'Confidentiality').props('disabled')).toBe(true)
		expect(labelled(wrapper, 'Soort document')).toBeTruthy()
		expect(labelled(wrapper, 'Document type')).toBeUndefined()

		// Picking a type does not move the locked confidentiality to the type's own.
		labelled(wrapper, 'Soort document').vm.$emit('update:modelValue', 'iot-2')
		await flushPromises()
		expect(wrapper.vm.selectedClassification).toBe('intern')
	})

	it('draws no hidden field and still fills its default, matching a type by name', async () => {
		mockUploadFields.mockResolvedValue({
			documentType: { label: '', visibility: 'hidden', default: 'Advies' },
			title: { label: '', visibility: 'hidden', default: 'Welstandsadvies' },
		})
		const wrapper = await mountDialog()
		expect(labelled(wrapper, 'Document type')).toBeUndefined()
		expect(labelled(wrapper, 'Title')).toBeUndefined()
		expect(wrapper.vm.selectedType).toBe('iot-2')
		expect(wrapper.vm.title).toBe('Welstandsadvies')
		// The type's own confidentiality follows, as for a picked type.
		expect(wrapper.vm.selectedClassification).toBe('zaakvertrouwelijk')
		expect(wrapper.vm.canSubmit).toBe(true)
	})

	it('fills an editable default only while the control is empty, and the direction over its schema default', async () => {
		let answer
		mockUploadFields.mockImplementation(
			() =>
				new Promise((resolve) => {
					answer = resolve
				}),
		)
		const wrapper = await mountDialog()
		wrapper.vm.title = 'Mijn titel'
		answer({
			title: { label: '', visibility: 'editable', default: 'Aanvraag' },
			description: {
				label: '',
				visibility: 'editable',
				default: 'Ingekomen aan de balie',
			},
			direction: { label: '', visibility: 'editable', default: 'incoming' },
			keywords: { label: '', visibility: 'readOnly', default: 'bouw' },
		})
		await flushPromises()
		expect(wrapper.vm.title).toBe('Mijn titel')
		expect(wrapper.vm.description).toBe('Ingekomen aan de balie')
		expect(wrapper.vm.selectedDirection).toBe('incoming')
		expect(wrapper.vm.keywords).toEqual(['bouw'])
		expect(labelled(wrapper, 'Keywords').props('disabled')).toBe(true)
	})

	it('leaves out a default that names no option', async () => {
		mockUploadFields.mockResolvedValue({
			confidentiality: {
				label: '',
				visibility: 'readOnly',
				default: 'heel-geheim',
			},
			documentType: { label: '', visibility: 'readOnly', default: 'Onbekend' },
			direction: { label: '', visibility: 'readOnly', default: 'sideways' },
		})
		const wrapper = await mountDialog()
		expect(wrapper.vm.selectedClassification).toBe('')
		expect(wrapper.vm.selectedType).toBe('')
		expect(wrapper.vm.selectedDirection).toBe('internal')
	})

	it("draws the served fields first, in the served order, then the rest in dossiq's order", async () => {
		const labels = (wrapper) =>
			[
				...wrapper.vm.$el.querySelectorAll(
					'.NcSelect, .NcTextField, .NcTextArea',
				),
			].map(
				(el) =>
					el.__vueParentComponent.props.inputLabel
					|| el.__vueParentComponent.props.label,
			)
		const plain = await mountDialog()
		expect(labels(plain)).toEqual([
			'Document type',
			'Direction',
			'Sender',
			'Recipients',
			'Confidentiality',
			'Title',
			'Keywords',
			'Description',
		])

		mockUploadFields.mockResolvedValue({
			title: { label: '', order: 1, visibility: 'editable', default: null },
			confidentiality: {
				label: '',
				order: 3,
				visibility: 'editable',
				default: null,
			},
			documentType: {
				label: '',
				order: 2,
				visibility: 'editable',
				default: null,
			},
			keywords: {
				label: '',
				order: null,
				visibility: 'editable',
				default: null,
			},
		})
		const served = await mountDialog()
		expect(labels(served)).toEqual([
			'Title',
			'Document type',
			'Confidentiality',
			'Direction',
			'Sender',
			'Recipients',
			'Keywords',
			'Description',
		])
	})

	it('never asks on an existing file', async () => {
		await mountDialog({ fileId: 42, fileName: 'a.pdf' })
		expect(mockUploadFields).not.toHaveBeenCalled()
	})
})
