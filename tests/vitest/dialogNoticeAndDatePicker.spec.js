// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DialogNotice draws a notice only while the installed dialog does not, and
 * LabelledDatePicker gives its picker a visible label and the same name
 * (dossiq #5382).
 *
 * @spec openspec/specs/burger-notifications/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const drawsNotices = { value: false }
vi.mock('../../src/utils/dialogNotice.js', () => ({
	dialogDrawsNotices: () => drawsNotices.value,
}))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => ({
	default: defineComponent({
		name: 'NcNoteCard',
		props: { type: String, heading: String },
		render() {
			return h(
				'div',
				{
					class: 'note',
					'data-type': this.type,
					'data-heading': this.heading,
				},
				this.$slots.default?.(),
			)
		},
	}),
}))
vi.mock('@nextcloud/vue/components/NcDateTimePicker', () => ({
	default: defineComponent({
		name: 'NcDateTimePicker',
		props: { modelValue: { type: null, default: null }, ariaLabel: String },
		emits: ['update:modelValue'],
		render() {
			return h('input', { class: 'picker', 'aria-label': this.ariaLabel })
		},
	}),
}))

const { default: DialogNotice } =
	await import('../../src/components/dialog/DialogNotice.vue')
const { default: LabelledDatePicker } =
	await import('../../src/components/dialog/LabelledDatePicker.vue')

describe('DialogNotice', () => {
	const notice = {
		variant: 'error',
		title: 'Niet verstuurd',
		text: 'Geen adres.',
		role: 'alert',
	}

	it('draws the notice as a note card with its role', () => {
		drawsNotices.value = false
		const wrapper = mount(DialogNotice, { props: { notice } })

		const box = wrapper.find('[data-testid="dialog-notice"]')
		expect(box.attributes('role')).toBe('alert')
		expect(box.find('.note').attributes('data-type')).toBe('error')
		expect(box.find('.note').attributes('data-heading')).toBe('Niet verstuurd')
		expect(box.text()).toBe('Geen adres.')
	})

	it('draws nothing without a notice, or when the dialog draws notices itself', () => {
		drawsNotices.value = false
		expect(
			mount(DialogNotice, { props: { notice: null } })
				.find('[data-testid="dialog-notice"]')
				.exists(),
		).toBe(false)

		drawsNotices.value = true
		expect(
			mount(DialogNotice, { props: { notice } })
				.find('[data-testid="dialog-notice"]')
				.exists(),
		).toBe(false)
	})
})

describe('LabelledDatePicker', () => {
	it('shows its label and names the picker by it', () => {
		const wrapper = mount(LabelledDatePicker, {
			props: { label: 'Datum besluit', modelValue: null },
			attrs: { min: '2026-01-01' },
		})

		const label = wrapper.find('.labelled-date-picker__label')
		const picker = wrapper.findComponent({ name: 'NcDateTimePicker' })
		expect(label.text()).toBe('Datum besluit')
		expect(picker.props('ariaLabel')).toBe('Datum besluit')
		expect(picker.attributes('aria-labelledby')).toBe(label.attributes('id'))
		expect(picker.attributes('min')).toBe('2026-01-01')
		expect(wrapper.attributes('min')).toBeUndefined()
	})

	it('gives each field its own label id', () => {
		const first = mount(LabelledDatePicker, { props: { label: 'A' } })
		const second = mount(LabelledDatePicker, { props: { label: 'B' } })

		expect(first.find('span').attributes('id')).not.toBe(
			second.find('span').attributes('id'),
		)
	})

	it('passes a picked date on', async () => {
		const wrapper = mount(LabelledDatePicker, { props: { label: 'A' } })

		await wrapper
			.findComponent({ name: 'NcDateTimePicker' })
			.vm.$emit('update:modelValue', '2026-12-23')

		expect(wrapper.emitted('update:modelValue')).toEqual([['2026-12-23']])
	})
})
