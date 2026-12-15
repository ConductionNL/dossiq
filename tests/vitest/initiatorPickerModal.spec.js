// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * InitiatorPickerModal: choosing who submitted a case. A pick becomes the
 * initiator choice the case is created with; it can be skipped, and Use is
 * only possible once something is chosen.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const mockChoice = vi.fn()

vi.mock('../../src/services/initiatorSearch.js', () => ({
	initiatorChoice: (...a) => mockChoice(...a),
}))

function control(name) {
	return defineComponent({
		name,
		props: [
			'modelValue',
			'sources',
			'selectedLabel',
			'inputLabel',
			'inputId',
			'labelOutside',
			'placeholder',
			'disabled',
			'variant',
			'name',
			'size',
		],
		emits: ['select', 'click', 'close', 'closing'],
		render() {
			return h('div', { class: name }, [
				...(this.$slots.default?.() ?? []),
				...(this.$slots.actions?.() ?? []),
			])
		},
	})
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: control('NcButton'),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: control('CnDialog'),
	CnPartyPicker: control('CnPartyPicker'),
}))

const { default: InitiatorPickerModal } =
	await import('../../src/modals/InitiatorPickerModal.vue')

const choice = {
	requester: 'brp-123',
	initiatorSourceId: '999990019',
	initiatorDisplayName: 'Ann de Vries',
}

beforeEach(() => {
	mockChoice.mockReset()
	mockChoice.mockResolvedValue(choice)
})

describe('InitiatorPickerModal', () => {
	it('offers residents, organisations and contacts, with nothing chosen yet', () => {
		const wrapper = mount(InitiatorPickerModal)
		const picker = wrapper.findComponent({ name: 'CnPartyPicker' })

		expect(picker.props('sources').map((s) => s.id)).toEqual([
			'person',
			'company',
			'organisation',
			'contact',
		])
		expect(picker.props('sources')[2]).toMatchObject({
			register: 'dossiq',
			schema: 'unregisteredOrganisation',
			title: '{name}',
		})
		expect(picker.props('modelValue')).toBe(null)
		expect(picker.props('selectedLabel')).toBe('')
		expect(
			wrapper.findAllComponents({ name: 'NcButton' })[1].props('disabled'),
		).toBe(true)
		expect(
			wrapper.find('[data-testid="initiator-picker-selection"]').exists(),
		).toBe(false)
	})

	it('names the search field for a screen reader and looks a KvK or BSN number up exactly', () => {
		const wrapper = mount(InitiatorPickerModal)
		const picker = wrapper.findComponent({ name: 'CnPartyPicker' })
		const label = wrapper.find('label[for="initiator-picker-search-input"]')

		expect(picker.props('inputId')).toBe('initiator-picker-search-input')
		expect(label.text()).toBe('Search initiator')
		expect(picker.props('sources')[0].lookup).toEqual({
			url: '/apps/dossiq/api/people/lookup',
			when: '^[0-9]{9}$',
		})
		expect(picker.props('sources')[1].lookup).toEqual({
			url: '/apps/dossiq/api/companies/lookup',
			when: '^[0-9]{8}$',
		})
	})

	it('turns a pick into the initiator choice and confirms it', async () => {
		const wrapper = mount(InitiatorPickerModal)
		const row = { id: 'brp-123', displayName: 'Ann de Vries' }

		wrapper
			.findComponent({ name: 'CnPartyPicker' })
			.vm.$emit('select', { source: 'person', row })
		await flushPromises()

		expect(mockChoice).toHaveBeenCalledWith('person', row)
		const picker = wrapper.findComponent({ name: 'CnPartyPicker' })
		expect(picker.props('modelValue')).toBe('brp-123')
		expect(picker.props('selectedLabel')).toBe('Ann de Vries')
		expect(
			wrapper.find('[data-testid="initiator-picker-selection"]').text(),
		).toContain('999990019')

		const use = wrapper.findAllComponents({ name: 'NcButton' })[1]
		expect(use.props('disabled')).toBe(false)
		use.vm.$emit('click')
		expect(wrapper.emitted('confirm')[0][0]).toEqual(choice)
	})

	it('falls back to the source id, and a cleared pick clears the choice', async () => {
		mockChoice.mockResolvedValue({
			initiatorSourceId: 'contact-7',
			initiatorDisplayName: 'Bob',
		})
		const wrapper = mount(InitiatorPickerModal)

		await wrapper.vm.onSelect({ source: 'contact', row: {} })
		await flushPromises()
		expect(
			wrapper.findComponent({ name: 'CnPartyPicker' }).props('modelValue'),
		).toBe('contact-7')

		await wrapper.vm.onSelect(null)
		await flushPromises()
		expect(wrapper.vm.selection).toBe(null)
		expect(mockChoice).toHaveBeenCalledTimes(1)
	})

	it('shows an organisation without a registry number without empty brackets', async () => {
		mockChoice.mockResolvedValue({
			requester: 'uuid-org-1',
			initiatorType: 'company',
			initiatorSourceId: '',
			initiatorDisplayName: 'Stadt Freiburg',
		})
		const wrapper = mount(InitiatorPickerModal)

		await wrapper.vm.onSelect({
			source: 'organisation',
			row: { id: 'uuid-org-1' },
		})
		await flushPromises()

		const text = wrapper
			.find('[data-testid="initiator-picker-selection"]')
			.text()
		expect(text).toContain('Stadt Freiburg')
		expect(text).not.toContain('(')
		expect(
			wrapper.findComponent({ name: 'CnPartyPicker' }).props('modelValue'),
		).toBe('uuid-org-1')
	})

	it('skips and closes', () => {
		const wrapper = mount(InitiatorPickerModal)

		wrapper.findAllComponents({ name: 'NcButton' })[0].vm.$emit('click')
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('closing')

		expect(wrapper.emitted('skip')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)
	})
})
