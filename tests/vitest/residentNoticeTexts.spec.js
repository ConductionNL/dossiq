// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The resident notice texts card (board DqSettingsGeneral, 'Tekst per melding'): it lists the
 * four notices, edits one inline with its keys, saves, restores and previews it.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
const mockPut = vi.fn()
const mockPost = vi.fn()
const toasts = vi.hoisted(() => ({ success: [], error: [] }))
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...a) => mockGet(...a),
		put: (...a) => mockPut(...a),
		post: (...a) => mockPost(...a),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
}))
vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: (m) => toasts.success.push(m),
	showError: (m) => toasts.error.push(m),
}))
vi.mock('@nextcloud/vue', () => {
	const stub = (name) => ({ name, render: () => null })
	return {
		NcButton: stub('NcButton'),
		NcLoadingIcon: stub('NcLoadingIcon'),
		NcNoteCard: stub('NcNoteCard'),
		NcTextField: stub('NcTextField'),
	}
})

const { default: ResidentNoticeTexts } =
	await import('../../src/views/settings/components/ResidentNoticeTexts.vue')

/**
 * One notice as the API answers it.
 *
 * @param {string} key The notice.
 * @param {object} extra Fields to override.
 * @return {object} The notice.
 */
function notice(key, extra = {}) {
	return {
		key,
		subject: `Subject ${key}`,
		body: `Beste aanvrager,\n\nFirst line of ${key}.`,
		standardSubject: `Subject ${key}`,
		standardBody: `Beste aanvrager,\n\nFirst line of ${key}.`,
		customised: false,
		placeholders: ['reference', 'status'],
		channels: ['portal', 'email'],
		...extra,
	}
}
const notices = [
	notice('ontvangstbevestiging'),
	notice('status-changed'),
	notice('hersteltermijn-reminder'),
	notice('decision-made'),
]

/**
 * Mount the card over the four notices.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mounted() {
	mockGet.mockResolvedValue({ data: { notices } })
	const wrapper = shallowMount(ResidentNoticeTexts)
	await flushPromises()
	return wrapper
}

describe('ResidentNoticeTexts', () => {
	beforeEach(() => {
		mockGet.mockReset()
		mockPut.mockReset()
		mockPost.mockReset()
		toasts.success = []
		toasts.error = []
	})

	it('lists the four notices with their names, first line and channels', async () => {
		const wrapper = await mounted()

		expect(mockGet).toHaveBeenCalledWith(
			'/apps/dossiq/api/settings/notice-texts',
		)
		const rows = wrapper.findAll('[data-testid^="dossiq-notice-text-"]')
		expect(rows).toHaveLength(4)
		expect(rows[1].text()).toContain('Status change')
		expect(rows[1].text()).toContain('First line of status-changed.')
		expect(rows[1].text()).toContain('Portal, E-mail')
		expect(rows[3].text()).toContain('Decision sent')
	})

	it('edits a notice inline, inserts a key and saves it', async () => {
		const wrapper = await mounted()
		wrapper.vm.edit(notices[1])
		await wrapper.vm.$nextTick()
		expect(
			wrapper
				.find('[data-testid="dossiq-notice-text-editor-status-changed"]')
				.exists(),
		).toBe(true)

		wrapper.vm.draft.body = 'Nu: '
		wrapper.vm.insertKey('status')
		expect(wrapper.vm.draft.body).toBe('Nu: {status}')

		mockPut.mockResolvedValue({
			data: notice('status-changed', { subject: 'Eigen', customised: true }),
		})
		await wrapper.vm.save(notices[1])
		await flushPromises()

		expect(mockPut).toHaveBeenCalledWith(
			'/apps/dossiq/api/settings/notice-texts/status-changed',
			{ subject: 'Subject status-changed', body: 'Nu: {status}' },
		)
		expect(wrapper.vm.notices[1].subject).toBe('Eigen')
		expect(wrapper.vm.editing).toBe('')
		expect(toasts.success).toEqual(['Notice text saved.'])
	})

	it('says why a save was refused and keeps the editor open', async () => {
		const wrapper = await mounted()
		wrapper.vm.edit(notices[1])
		mockPut.mockRejectedValue({
			response: { data: { message: 'This notice does not fill: {naam}' } },
		})
		await wrapper.vm.save(notices[1])
		await flushPromises()

		expect(toasts.error).toEqual(['This notice does not fill: {naam}'])
		expect(wrapper.vm.editing).toBe('status-changed')
	})

	it('restores the standard text and previews with a case number', async () => {
		const wrapper = await mounted()
		wrapper.vm.edit(notices[3])
		mockPost.mockResolvedValueOnce({
			data: { subject: 'Zaak 2026-0110', body: 'Tekst' },
		})
		await wrapper.vm.showPreview(notices[3])
		await wrapper.vm.$nextTick()
		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/settings/notice-texts/decision-made/preview',
			{
				subject: 'Subject decision-made',
				body: notices[3].body,
				caseNumber: '2026-0110',
			},
		)
		expect(
			wrapper.find('[data-testid="dossiq-notice-text-preview"]').text(),
		).toContain('Zaak 2026-0110')

		mockPost.mockResolvedValueOnce({ data: notice('decision-made') })
		await wrapper.vm.restore(notices[3])
		await flushPromises()
		expect(mockPost).toHaveBeenLastCalledWith(
			'/apps/dossiq/api/settings/notice-texts/decision-made/restore',
		)
		expect(toasts.success).toEqual(['Standard text restored.'])
	})

	it('shows an error when the texts cannot be read', async () => {
		mockGet.mockRejectedValue(new Error('down'))
		const wrapper = shallowMount(ResidentNoticeTexts)
		await flushPromises()

		expect(wrapper.vm.error).toBe('The notice texts could not be read.')
	})

	it('names every key and channel in words', async () => {
		const wrapper = await mounted()
		for (const key of [
			'reference',
			'subjectPhrase',
			'status',
			'termStartLines',
			'termLine',
			'contactLine',
			'chaseLine',
			'due',
		]) {
			expect(wrapper.vm.keyLabel(key)).not.toBe(key)
		}
		expect(wrapper.vm.channelLabels(['digital-post'])).toBe('Digital post')
		expect(
			wrapper.vm.excerpt(`Beste aanvrager,\n\n${'x'.repeat(120)}`),
		).toHaveLength(90)
	})
})
