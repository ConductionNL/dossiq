// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Board DqZaakHistorie, dossiq#5378: the History tab ends with the failed
 * automatic actions of the case, each with the rule, when and why, a retry for
 * a failed run, and an unmet Awb 4:3a duty as an open duty. A case where
 * nothing failed says so.
 *
 * @spec openspec/specs/automatic-actions/spec.md
 */

import axios from '@nextcloud/axios'
import { mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import CaseFailedActionsPanel from '../../src/components/case/CaseFailedActionsPanel.vue'
import { failureReason } from '../../src/services/caseFailedActions.js'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn() },
}))

const ROOT = path.resolve(__dirname, '../..')
const registrySource = fs.readFileSync(path.join(ROOT, 'src', 'registry.js'), 'utf8')
const nl = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n', 'source', 'nl.json'), 'utf8'),
).translations

const RUNS = {
	active: [
		{
			uuid: 'r-run',
			flowName: 'Assign',
			status: 'running',
			created: '2026-11-03T09:00:00Z',
		},
	],
	completed: [
		{
			uuid: 'r-ok',
			flowName: 'Archive',
			status: 'completed',
			created: '2026-11-02T09:00:00Z',
		},
		{
			uuid: 'r-fail',
			flowName: 'Acknowledgement mail',
			status: 'failed',
			created: '2026-11-03T09:10:00Z',
		},
		{
			uuid: 'r-dead',
			flowName: 'Send decision',
			status: 'dead_letter',
			created: '2026-11-02T16:02:00Z',
		},
	],
}

let caseObject = {}

/**
 * Answer the reads the card makes.
 *
 * @param {string} url The requested url.
 * @return {Promise<object>} The answer.
 */
function answer(url) {
	url = String(url)
	if (url.includes('/flow-runs/active'))
		return Promise.resolve({ data: { results: RUNS.active } })
	if (url.includes('/flow-runs/completed'))
		return Promise.resolve({ data: { results: RUNS.completed } })
	if (url.includes('/flow-runs/r-fail'))
		return Promise.resolve({
			data: {
				log: [
					{ status: 'completed' },
					{ status: 'failed', error: 'no email address' },
				],
			},
		})
	if (url.includes('/flow-runs/r-dead'))
		return Promise.resolve({
			data: { log: [{ status: 'failed', reason: 'message box unreachable' }] },
		})
	if (url.includes('/objects/dossiq/case/'))
		return Promise.resolve({ data: caseObject })
	return Promise.reject(new Error('unexpected ' + url))
}

/**
 * Mount the card and let its reads settle.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountCard() {
	const wrapper = mount(CaseFailedActionsPanel, {
		props: { objectId: 'case-1' },
		global: {
			stubs: {
				NcLoadingIcon: true,
				CnStatusBadge: {
					props: ['label'],
					template: '<span class="tag">{{ label }}</span>',
				},
				NcButton: {
					template: '<button @click="$emit(\'click\')"><slot /></button>',
				},
			},
		},
	})
	for (let i = 0; i < 4; i++) {
		await new Promise((resolve) => setTimeout(resolve, 0))
		await wrapper.vm.$nextTick()
	}
	return wrapper
}

describe('the failed automatic actions card', () => {
	beforeEach(() => {
		vi.clearAllMocks()
		caseObject = { acknowledgementDuty: { required: true, status: 'met' } }
		axios.get.mockImplementation(answer)
		axios.post.mockResolvedValue({ data: { uuid: 'r-new' } })
	})

	it('lists only the failed runs, newest first, with the reason from the run log', async () => {
		const wrapper = await mountCard()
		const lines = wrapper.findAll('[data-kind="run"]')
		expect(lines).toHaveLength(2)
		expect(lines[0].text()).toContain('Acknowledgement mail')
		expect(lines[0].text()).toContain('reason: no email address')
		expect(lines[1].text()).toContain('Send decision')
		expect(lines[1].text()).toContain('reason: message box unreachable')
		expect(wrapper.text()).not.toContain('Archive')
		expect(wrapper.text()).not.toContain('Assign')
	})

	it('retries a failed run through OpenRegister', async () => {
		const wrapper = await mountCard()
		await wrapper.find('[data-kind="run"] button').trigger('click')
		await new Promise((resolve) => setTimeout(resolve, 0))
		expect(axios.post).toHaveBeenCalledWith(
			expect.stringContaining('/apps/openregister/api/flow-runs/r-fail/retry'),
		)
		expect(wrapper.text()).toContain('The action runs again')
	})

	it('shows an unmet Awb 4:3a duty as an open duty', async () => {
		caseObject = {
			acknowledgementDuty: {
				required: true,
				status: 'unmet',
				lastError: 'no email address',
			},
		}
		const wrapper = await mountCard()
		const duty = wrapper.find('[data-kind="duty"]')
		expect(duty.exists()).toBe(true)
		expect(duty.text()).toContain('Duty open')
		expect(duty.text()).toContain('Awb 4:3a')
	})

	it('says nothing failed when nothing did', async () => {
		RUNS.completed = RUNS.completed.filter((run) => run.status === 'completed')
		const wrapper = await mountCard()
		expect(
			wrapper.find('[data-testid="case-failed-actions-empty"]').text(),
		).toBe('Nothing failed on this case.')
	})

	it('reads the reason of the last failed step', () => {
		expect(
			failureReason({
				log: [
					{ status: 'failed', error: 'first' },
					{ status: 'failed', error: 'last' },
				],
			}),
		).toBe('last')
		expect(failureReason({ log: [] })).toBe('')
		// A step that did not fail is passed over, the reason is trimmed, and the run's own error comes last.
		expect(
			failureReason({
				log: [
					{ status: 'failed', error: ' bad ' },
					{ status: 'completed', error: 'ignored' },
				],
			}),
		).toBe('bad')
		expect(
			failureReason({
				log: [{ status: 'completed', error: 'not a failure' }],
				error: ' run error ',
			}),
		).toBe('run error')
		expect(
			failureReason({ log: [{ status: 'failed', reason: 'because' }] }),
		).toBe('because')
	})

	it('is a registry widget with its ratchet reason, translated into Dutch', () => {
		expect(registrySource).toContain("'case-failed-actions': {")
		expect(registrySource).toMatch(
			/'case-failed-actions': \{\n\t\t\/\/ @custom-widget-ratchet exclude/,
		)
		expect(nl['Nothing failed on this case.']).toBe(
			'Op deze zaak is niets mislukt.',
		)
		expect(nl['Duty open']).toBe('Plicht open')
	})
})

describe('the reason of a failed step', () => {
	it('takes the first field the step gives, in the order error, reason, message', () => {
		const reasonOf = (entry) =>
			failureReason({ log: [{ status: 'failed', ...entry }] })
		expect(reasonOf({ error: ' e ', reason: 'r', message: 'm' })).toBe('e')
		expect(reasonOf({ reason: 'r', message: 'm' })).toBe('r')
		expect(reasonOf({ error: null, message: ' m ' })).toBe('m')
		expect(reasonOf({ error: '', reason: 'r' })).toBe('')
	})

	it('does not read a field that is not text, and skips a step that did not fail', () => {
		expect(
			failureReason({ log: [{ status: 'failed', error: 42, reason: 'r' }] }),
		).toBe('')
		expect(failureReason({ log: [{ status: 'ok', error: 'e' }] })).toBe('')
	})
})
