// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dialog that creates one record with values the manifest fixes: it posts
 * exactly those values, refreshes the page and closes, and keeps a refusal in
 * the dialog. The tender's material change notice opens it for a corrigendum.
 *
 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import CreateRecordDialog from '../../src/dialogs/CreateRecordDialog.vue'

const mockPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { post: (...a) => mockPost(...a) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
const mockSuccess = vi.fn()
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: (...a) => mockSuccess(...a) }))
const mockEmit = vi.fn()
vi.mock('@nextcloud/event-bus', () => ({ emit: (...a) => mockEmit(...a) }))

const STUBS = {
	NcDialog: { template: '<div><slot /><slot name="actions" /></div>' },
	CnDialog: { template: '<div><slot /><slot name="actions" /></div>' },
	NcButton: {
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button v-bind="$attrs" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
}

const VALUES = {
	tender: 'tender-1',
	noticeType: 'rectificatie',
	targetPlatform: 'ted-ojeu',
	state: 'draft',
}

/**
 * Mount the dialog.
 *
 * @return {object} The wrapper.
 */
function mountDialog() {
	return mount(CreateRecordDialog, {
		props: {
			schema: 'publicationNotice',
			values: VALUES,
			text: 'A draft corrigendum for this tender.',
		},
		global: { stubs: STUBS },
	})
}

describe('CreateRecordDialog', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('creates the record with the fixed values, refreshes the page and closes', async () => {
		mockPost.mockResolvedValue({ data: { id: 'n1', ...VALUES } })
		const wrapper = mountDialog()
		expect(wrapper.text()).toContain('A draft corrigendum for this tender.')

		await wrapper.find('[data-testid="create-record-submit"]').trigger('click')
		await flushPromises()

		expect(mockPost).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/publicationNotice',
			VALUES,
		)
		expect(mockEmit).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(mockSuccess).toHaveBeenCalled()
		expect(wrapper.emitted('done')[0][0].id).toBe('n1')
		expect(wrapper.emitted('close')).toBeTruthy()
	})

	it('keeps a refusal in the dialog and stays open', async () => {
		mockPost.mockRejectedValue({
			response: { data: { message: 'Validation failed' } },
		})
		const wrapper = mountDialog()

		await wrapper.find('[data-testid="create-record-submit"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('[data-testid="create-record-error"]').text()).toBe(
			'Validation failed',
		)
		expect(wrapper.emitted('close')).toBeFalsy()
		expect(mockEmit).not.toHaveBeenCalled()
	})
})
