// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * View flow runs on the case: every running and finished run of THIS case,
 * each opening OpenRegister's run page, whose Steps and Context tabs hold the
 * steps the run took and its variables (REQ-CRS-27, matrix row 2.22).
 *
 * @spec openspec/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const get = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => get(...args) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => `/index.php${u}` }))
function stub(name) {
	return defineComponent({
		name,
		props: ['variant', 'disabled', 'size'],
		render() {
			return h('div', { class: name }, [
				this.$slots.icon?.(),
				this.$slots.default?.(),
			])
		},
	})
}
for (const c of ['NcButton', 'NcLoadingIcon']) {
	vi.doMock(`@nextcloud/vue/components/${c}`, () => ({ default: stub(c) }))
}
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: defineComponent({
		name: 'CnDialog',
		props: ['name', 'subtitle', 'size'],
		render() {
			return h('div', [
				h('p', { class: 'subtitle' }, this.subtitle),
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	}),
}))

const { default: CaseFlowRunsDialog } =
	await import('../../src/dialogs/CaseFlowRunsDialog.vue')

function answer(byUrl) {
	get.mockImplementation((url) => {
		const key = Object.keys(byUrl).find((k) => String(url).endsWith(k))
		const value = byUrl[key]
		return value instanceof Error
			? Promise.reject(value)
			: Promise.resolve({ data: value })
	})
}

describe('View flow runs on the case', () => {
	beforeEach(() => get.mockReset())

	it('lists the running and finished runs of this case, each opening its run page', async () => {
		answer({
			'flow-runs/active': {
				results: [{ uuid: 'r-2', flowName: 'Ontvangst', status: 'running' }],
			},
			'flow-runs/completed': {
				results: [
					{ uuid: 'r-1', flowName: 'Intake', status: 'completed' },
					{ uuid: 'r-2', flowName: 'Ontvangst' },
				],
			},
		})
		const w = mount(CaseFlowRunsDialog, { props: { caseId: 'case-1' } })
		await flushPromises()

		for (const [url, options] of get.mock.calls) {
			if (url.includes('flow-runs/')) {
				expect(options.params.subject).toBe('case-1')
			}
		}
		expect(get.mock.calls.map(([url]) => url)).toEqual([
			'/index.php/apps/openregister/api/flow-runs/active',
			'/index.php/apps/openregister/api/flow-runs/completed',
			'/index.php/apps/openregister/api/objects/dossiq/case/case-1/audit-trails',
		])
		const links = w.findAll('[data-testid="case-flow-runs-link"]')
		expect(links.map((a) => a.text())).toEqual(['Ontvangst', 'Intake'])
		expect(links.map((a) => a.attributes('href'))).toEqual([
			'/index.php/apps/openregister/flow-runs/r-2',
			'/index.php/apps/openregister/flow-runs/r-1',
		])
	})

	it('lists a sync run that wrote the case, with the step that wrote it', async () => {
		answer({
			'flow-runs/active': { results: [] },
			'flow-runs/completed': { results: [] },
			'case-1/audit-trails': {
				results: [
					{
						flowRun: 'sync-1',
						flowNode: 'upsert',
						flowStep: 3,
						created: '2026-12-30',
					},
				],
			},
			'flow-runs/sync-1': {
				uuid: 'sync-1',
				flowName: 'jira-issue-upsert',
				status: 'completed',
			},
		})
		const w = mount(CaseFlowRunsDialog, { props: { caseId: 'case-1' } })
		await flushPromises()

		const links = w.findAll('[data-testid="case-flow-runs-link"]')
		expect(links.map((a) => a.text())).toEqual(['jira-issue-upsert'])
		expect(links[0].attributes('href')).toBe(
			'/index.php/apps/openregister/flow-runs/sync-1',
		)
		expect(w.find('[data-testid="case-flow-runs-writer"]').text()).toBe(
			'Wrote this case in step upsert #3',
		)
	})

	it('says so when no flow ran on the case', async () => {
		answer({
			'flow-runs/active': { results: [] },
			'flow-runs/completed': { results: [] },
		})
		const w = mount(CaseFlowRunsDialog, { props: { caseId: 'case-1' } })
		await flushPromises()
		expect(w.find('[data-testid="case-flow-runs-empty"]').exists()).toBe(true)
		expect(w.find('[data-testid="case-flow-runs-list"]').exists()).toBe(false)
	})

	it('shows the refusal in words instead of an empty list', async () => {
		answer({
			'flow-runs/active': Object.assign(new Error('no'), {
				response: { status: 403 },
			}),
			'flow-runs/completed': { results: [] },
		})
		const w = mount(CaseFlowRunsDialog, { props: { caseId: 'case-1' } })
		await flushPromises()
		expect(w.find('[data-testid="case-flow-runs-error"]').text()).toBe(
			'You may not read the flow runs of this case.',
		)
		expect(w.find('[data-testid="case-flow-runs-empty"]').exists()).toBe(false)
	})

	it('reads nothing without a case', async () => {
		const w = mount(CaseFlowRunsDialog, {
			props: { caseId: '' },
			global: { mocks: { $route: { params: {} } } },
		})
		await flushPromises()
		expect(get).not.toHaveBeenCalled()
		expect(w.find('[data-testid="case-flow-runs-error"]').text()).toBe(
			'This dialog was opened without a case.',
		)
	})
})
