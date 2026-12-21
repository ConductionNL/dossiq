// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Record a session's minutes from the case page (board DqComplaints,
 * "Verslag vastleggen"): the dialog offers the case's sessions without
 * minutes, the latest first, posts what the handler wrote and keeps a
 * refusal as the server words it. Also checks that the case page offers the
 * action only once a session is planned, and that the registry knows it.
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import SessionMinutesDialog from '../../src/dialogs/SessionMinutesDialog.vue'

const mockGet = vi.fn()
const mockPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...a) => mockGet(...a),
		post: (...a) => mockPost(...a),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
const mockSuccess = vi.fn()
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: (...a) => mockSuccess(...a) }))

const STUBS = {
	NcDialog: { template: '<div><slot /><slot name="actions" /></div>' },
	CnDialog: { template: '<div><slot /><slot name="actions" /></div>' },
	NcButton: {
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button v-bind="$attrs" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcSelect: {
		props: ['modelValue', 'options'],
		template: '<select v-bind="$attrs" />',
	},
	NcTextArea: {
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template:
			'<textarea v-bind="$attrs" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
	},
	FileDocumentEditOutline: true,
}

const HELD = {
	id: 'session-0',
	title: 'Hoorgesprek',
	scheduledDate: '2026-11-01T10:00:00+01:00',
	minutesSummary: 'Gehoord.',
}
const EARLY = {
	id: 'session-1',
	title: 'Hoorgesprek',
	scheduledDate: '2026-12-01T10:00:00+01:00',
}
const LATEST = {
	'@self': { id: 'session-2' },
	title: 'Hoorgesprek',
	scheduledDate: '2026-12-10T10:00:00+01:00',
}

/**
 * Mount the dialog for case-1 and wait for its read.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountDialog() {
	const wrapper = mount(SessionMinutesDialog, {
		props: { caseId: 'case-1' },
		global: { stubs: STUBS },
	})
	await flushPromises()
	return wrapper
}

describe("record a session's minutes", () => {
	beforeEach(() => {
		vi.clearAllMocks()
		mockGet.mockResolvedValue({
			data: { definitions: [], sessions: [HELD, EARLY, LATEST] },
		})
		mockPost.mockResolvedValue({ data: { id: 'session-2', status: 'executed' } })
	})

	it('offers the sessions without minutes, chooses the latest and posts what was written', async () => {
		const wrapper = await mountDialog()

		expect(mockGet).toHaveBeenCalledWith(
			'/apps/dossiq/api/cases/case-1/sessions',
		)
		expect(wrapper.vm.sessionOptions.map((option) => option.id)).toEqual([
			'session-2',
			'session-1',
		])
		expect(wrapper.vm.sessionId).toBe('session-2')
		expect(
			wrapper
				.get('[data-testid="session-minutes-submit"]')
				.attributes('disabled'),
		).toBeDefined()

		await wrapper
			.get('[data-testid="session-minutes-summary"]')
			.setValue('  De klager is gehoord.  ')
		await wrapper.get('[data-testid="session-minutes-submit"]').trigger('click')
		await flushPromises()

		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/cases/case-1/sessions/session-2/minutes',
			{ minutesSummary: 'De klager is gehoord.' },
		)
		expect(mockSuccess).toHaveBeenCalled()
		expect(wrapper.emitted('done')[0][0]).toEqual({
			id: 'session-2',
			status: 'executed',
		})
		expect(wrapper.emitted('close')).toBeTruthy()
	})

	it('says so when every session already has minutes', async () => {
		mockGet.mockResolvedValue({ data: { definitions: [], sessions: [HELD] } })
		const wrapper = await mountDialog()

		expect(wrapper.find('[data-testid="session-minutes-empty"]').exists()).toBe(
			true,
		)
		expect(
			wrapper.find('[data-testid="session-minutes-summary"]').exists(),
		).toBe(false)
	})

	it("keeps a refusal in the server's words", async () => {
		mockGet.mockResolvedValue({ data: { definitions: [], sessions: [EARLY] } })
		mockPost.mockRejectedValue({
			response: { data: { message: 'Hoorgesprek needs minutes.' } },
		})
		const wrapper = await mountDialog()

		await wrapper.get('[data-testid="session-minutes-summary"]').setValue('Iets')
		await wrapper.get('[data-testid="session-minutes-submit"]').trigger('click')
		await flushPromises()

		expect(wrapper.get('[data-testid="session-minutes-error"]').text()).toBe(
			'Hoorgesprek needs minutes.',
		)
		expect(wrapper.emitted('close')).toBeFalsy()
	})

	it('is offered on the case page once a session is planned, and the registry knows it', () => {
		const manifest = JSON.parse(
			readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
		)
		const caseDetail = manifest.pages.find((page) => page.id === 'CaseDetail')
		const action = caseDetail.config.headerActions.find(
			(entry) => entry.id === 'session-minutes',
		)
		const registry = readFileSync(
			resolve(__dirname, '../../src/registry.js'),
			'utf8',
		)

		expect(action.target).toBe('SessionMinutesDialog')
		expect(action.props).toEqual({ caseId: '@objectId' })
		expect(action.visibleWhen.all).toContainEqual({
			field: 'sessionPlannedFor',
			op: 'notEmpty',
		})
		expect(registry).toContain('\tSessionMinutesDialog: {')
	})
})
