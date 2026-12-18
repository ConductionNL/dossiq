// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Assess documents on a case without documents (dossiq #5383): the dialog
 * says the case has none yet instead of "every document has an assessment",
 * and offers no Save button when there is nothing to assess.
 *
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/document-assessment/spec.md#requirement-a-handler-assesses-several-documents-in-one-dialog-req-das-002
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import DocumentAssessDialog from '../../src/dialogs/DocumentAssessDialog.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('@nextcloud/event-bus', () => ({ emit: vi.fn() }))

const CASE_ID = '11111111-1111-4111-8111-111111111111'

/**
 * Mount the dialog over an empty outstanding list and the given total.
 *
 * @param {number|Error} total What the case's full document list counts, or a failure.
 * @return {Promise<object>} The mounted dialog.
 */
async function mountWith(total) {
	const axios = (await import('@nextcloud/axios')).default
	axios.get.mockImplementation((url) => {
		if (String(url).includes('/document-assessments/outstanding')) {
			return Promise.resolve({ data: { count: 0, documents: [] } })
		}
		if (String(url).endsWith('/document-assessments')) {
			return total instanceof Error
				? Promise.reject(total)
				: Promise.resolve({
						data: { count: total, outstanding: 0, documents: [] },
					})
		}
		return Promise.resolve({ data: { results: [] } })
	})
	const wrapper = mount(DocumentAssessDialog, {
		props: { caseId: CASE_ID },
		global: {
			stubs: {
				NcDialog: { template: '<div><slot /><slot name="actions" /></div>' },
				CnDialog: { template: '<div><slot /><slot name="actions" /></div>' },
				NcButton: {
					props: ['disabled'],
					emits: ['click'],
					template:
						'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
				},
				NcSelect: {
					props: ['modelValue', 'options', 'inputLabel', 'multiple'],
					template: '<div />',
				},
			},
		},
	})
	await flushPromises()
	return wrapper
}

describe('Assess documents on a case without documents', () => {
	it('says the case has no documents yet and offers no Save', async () => {
		const wrapper = await mountWith(0)
		expect(wrapper.find('[data-testid="document-assess-none"]').exists()).toBe(
			true,
		)
		expect(wrapper.find('[data-testid="document-assess-empty"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="document-assess-save"]').exists()).toBe(
			false,
		)
	})

	it('keeps "every document has an assessment" when the case has documents', async () => {
		const wrapper = await mountWith(3)
		expect(wrapper.find('[data-testid="document-assess-empty"]').exists()).toBe(
			true,
		)
		expect(wrapper.find('[data-testid="document-assess-none"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="document-assess-save"]').exists()).toBe(
			false,
		)
	})

	it('keeps the old sentence when the full list cannot be read', async () => {
		const wrapper = await mountWith(new Error('down'))
		expect(wrapper.find('[data-testid="document-assess-empty"]').exists()).toBe(
			true,
		)
	})
})
