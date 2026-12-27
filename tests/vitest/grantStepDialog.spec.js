// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The shell of every grant step dialog: loading, nothing to act on, the
 * step's fields, a refusal, and Cancel beside a button that only works when
 * the step may be taken.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn() }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: defineComponent({
		name: 'CnDialog',
		props: { name: String },
		emits: ['closing'],
		render() {
			return h('div', { class: 'dialog' }, [
				h('h2', this.name),
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	}),
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: defineComponent({
		name: 'NcButton',
		props: { disabled: Boolean },
		emits: ['click'],
		render() {
			return h(
				'button',
				{ disabled: this.disabled, onClick: () => this.$emit('click') },
				[this.$slots.icon?.(), this.$slots.default?.()],
			)
		},
	}),
}))

const { default: GrantStepDialog } =
	await import('../../src/dialogs/GrantStepDialog.vue')

/**
 * The dialog with these props and a field in its slot.
 *
 * @param {object} props The props beside the required ones.
 * @return {object} The wrapper.
 */
function dialog(props = {}) {
	return mount(GrantStepDialog, {
		props: {
			name: 'Voorschot betalen',
			testid: 'pay',
			submitLabel: 'Betalen',
			...props,
		},
		slots: { default: '<input data-testid="field" />', note: 'Een notitie' },
	})
}

describe('GrantStepDialog', () => {
	it('says the grants are loading, and shows no fields yet', () => {
		const wrapper = dialog({ loading: true, empty: 'Niets te betalen' })

		expect(wrapper.find('[data-testid="pay-loading"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="pay-empty"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="field"]').exists()).toBe(false)
	})

	it('says there is nothing to act on, unless a refusal says why', () => {
		expect(
			dialog({ empty: 'Niets te betalen' })
				.find('[data-testid="pay-empty"]')
				.text(),
		).toBe('Niets te betalen')

		const refused = dialog({ empty: 'Niets te betalen', error: 'Geen toegang' })
		expect(refused.find('[data-testid="pay-empty"]').exists()).toBe(false)
		expect(refused.find('[data-testid="pay-error"]').attributes('role')).toBe(
			'alert',
		)
		expect(refused.find('[data-testid="pay-error"]').text()).toBe('Geen toegang')
	})

	it("shows the step's fields and note when there is something to act on", () => {
		const wrapper = dialog()

		expect(wrapper.find('h2').text()).toBe('Voorschot betalen')
		expect(wrapper.find('[data-testid="field"]').exists()).toBe(true)
		expect(wrapper.find('.grant-step__note').text()).toBe('Een notitie')
	})

	it('submits only when the step may be taken and is not being sent', async () => {
		expect(
			dialog().find('[data-testid="pay-submit"]').attributes('disabled'),
		).toBeDefined()

		const saving = dialog({ canSubmit: true, saving: true })
		expect(
			saving.find('[data-testid="pay-submit"]').attributes('disabled'),
		).toBeDefined()
		expect(saving.find('[data-testid="pay-submit"]').text()).toBe('Saving …')

		const ready = dialog({ canSubmit: true })
		expect(ready.find('[data-testid="pay-submit"]').text()).toBe('Betalen')
		await ready.find('[data-testid="pay-submit"]').trigger('click')
		expect(ready.emitted('submit')).toHaveLength(1)
	})

	it('closes from Cancel and from the dialog', async () => {
		const wrapper = dialog()

		await wrapper.find('[data-testid="pay-cancel"]').trigger('click')
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('closing')

		expect(wrapper.emitted('close')).toHaveLength(2)
	})
})
