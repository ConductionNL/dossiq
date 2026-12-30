// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Document review on the case (board DqWooReview), and the pages-seen reporter
 * a review viewer calls as pages come into view.
 *
 * @spec openspec/specs/document-review/spec.md
 */
import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
	createPagesSeenReporter,
	pagesSeenUrl,
} from '../../src/services/pagesSeenReporter.js'

const { default: DocumentReviewPanel } =
	await import('../../src/components/case/DocumentReviewPanel.vue')

describe('pages-seen reporter', () => {
	beforeEach(() => {
		vi.useFakeTimers()
		axios.post.mockReset()
		axios.post.mockResolvedValue({ data: { unseen: [] } })
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('testEachDisplayedPageIsReportedOnce', async () => {
		const saved = vi.fn()
		const reporter = createPagesSeenReporter({
			caseId: 'case-x',
			documentRef: 'doc-1',
			onSaved: saved,
		})

		for (const page of [1, 2, 3, 2, 1, 3]) {
			reporter.displayed(page, 3)
		}
		await vi.runAllTimersAsync()
		for (const page of [1, 2, 3]) {
			reporter.displayed(page, 3)
		}
		await vi.runAllTimersAsync()

		expect(axios.post).toHaveBeenCalledTimes(1)
		expect(axios.post).toHaveBeenCalledWith(pagesSeenUrl('case-x', 'doc-1'), {
			pages: [1, 2, 3],
			pageCount: 3,
		})
		expect(saved).toHaveBeenCalledWith({ unseen: [] })
		expect(reporter.reported()).toEqual([1, 2, 3])
	})

	it('reports a page again after a failed post, and ignores what is not a page', async () => {
		axios.post.mockRejectedValueOnce(new Error('offline'))
		const failed = vi.fn()
		const reporter = createPagesSeenReporter({
			caseId: 'case-x',
			documentRef: 'doc-1',
			onError: failed,
		})

		reporter.displayed(0)
		reporter.displayed('x')
		reporter.displayed(4)
		await reporter.flush()
		expect(failed).toHaveBeenCalled()
		expect(reporter.reported()).toEqual([])

		reporter.displayed(4)
		await reporter.flush()
		expect(axios.post).toHaveBeenCalledTimes(2)
		expect(axios.post.mock.calls[1][1]).toEqual({ pages: [4] })
	})

	it('ignores a page number that is not a whole number from 1, and its count too', async () => {
		const reporter = createPagesSeenReporter({ caseId: 'case-x', documentRef: 'doc-1' })

		reporter.displayed(0)
		reporter.displayed(-1)
		reporter.displayed(1.5)
		await vi.runAllTimersAsync()
		expect(axios.post).not.toHaveBeenCalled()

		reporter.displayed(1, 0)
		reporter.displayed(2, 2.5)
		await vi.runAllTimersAsync()
		expect(axios.post.mock.calls[0][1]).toEqual({ pages: [1, 2] })
	})

	it('does not restart the wait when a page that is already pending shows again', async () => {
		const reporter = createPagesSeenReporter({ caseId: 'case-x', documentRef: 'doc-1' })

		reporter.displayed(1)
		await vi.advanceTimersByTimeAsync(300)
		reporter.displayed(1)
		await vi.advanceTimersByTimeAsync(150)

		expect(axios.post).toHaveBeenCalledTimes(1)
	})

	it('settles: sends what is pending and resolves only once every report in flight is answered', async () => {
		let answerFirst
		axios.post.mockImplementationOnce(
			() =>
				new Promise((resolve) => {
					answerFirst = resolve
				}),
		)
		const reporter = createPagesSeenReporter({
			caseId: 'case-x',
			documentRef: 'doc-1',
		})

		// A report on its way when the reviewer acts.
		reporter.displayed(1, 2)
		await vi.advanceTimersByTimeAsync(400)
		expect(axios.post).toHaveBeenCalledTimes(1)
		// And a page not posted yet.
		reporter.displayed(2, 2)

		let settled = false
		const settling = reporter.settle().then(() => {
			settled = true
		})
		await flushPromises()
		expect(axios.post).toHaveBeenCalledTimes(2)
		expect(axios.post.mock.calls[1][1]).toEqual({ pages: [2], pageCount: 2 })
		expect(settled).toBe(false)

		answerFirst({ data: { unseen: [] } })
		await settling
		expect(settled).toBe(true)
	})
})

describe('DocumentReviewPanel', () => {
	/**
	 * Answer the panel's reads.
	 *
	 * @param {object} summary The summary.
	 * @param {object} recall  The recall answer.
	 * @param {Array}  rules   The triage rules.
	 * @return {void}
	 */
	function answer(
		summary,
		recall = { rule: null, reviewStarted: false, samples: [] },
		rules = [],
	) {
		axios.get.mockImplementation((url) => {
			if (url.endsWith('/review/summary')) {
				return Promise.resolve({ data: summary })
			}
			if (url.endsWith('/review/triage/rules')) {
				return Promise.resolve({ data: { results: rules } })
			}
			if (url.endsWith('/review/batches')) {
				return Promise.resolve({
					data: {
						results: [
							{
								id: 'b-1',
								name: 'Mail 2025',
								assignee: 'anouk',
								documents: ['d1', 'd2'],
								progress: { assessed: 1, total: 2 },
							},
						],
					},
				})
			}
			return Promise.resolve({ data: recall })
		})
	}

	/**
	 * Mount the panel on case X.
	 *
	 * @param {object} [props] The panel props.
	 * @return {object} The wrapper.
	 */
	function mountPanel(props = { objectId: 'case-x' }) {
		return mount(DocumentReviewPanel, {
			props,
			global: {
				stubs: {
					NcButton: {
						template: '<button v-bind="$attrs"><slot /></button>',
					},
					NcEmptyContent: true,
					NcLoadingIcon: true,
					AlertCircleOutline: true,
					RecallSampleDialog: true,
					ReviewBatchDialog: true,
					TriageRuleDialog: true,
					NcActions: { template: '<div><slot /></div>' },
					NcActionButton: {
						template: '<button v-bind="$attrs"><slot /></button>',
					},
				},
			},
		})
	}

	const enabledSummary = {
		enabled: true,
		documents: 10,
		relevance: { inScope: 6, outOfScope: 3, unmarked: 1 },
		verdicts: { total: 4 },
		outstanding: { count: 3, documents: ['d4', 'd5', 'd9'] },
		unseen: { d4: [7], d5: [2, 3] },
	}

	beforeEach(() => {
		axios.get.mockReset()
		axios.post.mockReset()
	})

	it('says so in one sentence when the case type does not review its documents', async () => {
		answer({ enabled: false })
		const wrapper = mountPanel()
		await flushPromises()

		expect(wrapper.find('[data-testid="document-review-off"]').exists()).toBe(
			true,
		)
		expect(wrapper.find('[data-testid="document-review-status"]').exists()).toBe(
			false,
		)
		expect(axios.get).toHaveBeenCalledTimes(1)
	})

	it('shows the counts, the unseen pages, the batches and what is open', async () => {
		answer(enabledSummary)
		const wrapper = mountPanel()
		await flushPromises()

		expect(
			wrapper.find('[data-testid="document-review-tile-in-scope"]').text(),
		).toContain('6')
		expect(
			wrapper.find('[data-testid="document-review-tile-out-of-scope"]').text(),
		).toContain('3')
		expect(
			wrapper.find('[data-testid="document-review-tile-unmarked"]').text(),
		).toContain('1')
		expect(
			wrapper.find('[data-testid="document-review-unseen"]').text(),
		).toContain('3')
		expect(
			wrapper.findAll('[data-testid="document-review-batch"]'),
		).toHaveLength(1)
		expect(
			wrapper.findAll('[data-testid="document-review-open-document"]'),
		).toHaveLength(3)
		expect(
			wrapper.find('[data-testid="document-review-rule-form"]').exists(),
		).toBe(true)
	})

	it('declares the stopping rule as a share, and shows a met sample and an open one', async () => {
		answer(enabledSummary)
		axios.post.mockResolvedValue({
			data: {
				targetRecall: 0.8,
				confidence: 0.95,
				declaredBy: 'handler',
				declaredAt: '2026-10-06T10:00:00Z',
			},
		})
		const wrapper = mountPanel()
		await flushPromises()

		await wrapper
			.find('[data-testid="document-review-rule-form"]')
			.trigger('submit')
		await flushPromises()
		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/dossiq/api/cases/case-x/review/stopping-rule',
			{ targetRecall: 0.8, confidence: 0.95 },
		)
		expect(wrapper.find('[data-testid="document-review-rule"]').exists()).toBe(
			true,
		)

		answer(enabledSummary, {
			rule: { targetRecall: 0.8, confidence: 0.95 },
			reviewStarted: true,
			samples: [
				{
					id: 's-2',
					drawnAt: '2026-10-08T10:00:00Z',
					documents: new Array(200).fill('d'),
					nullSetSize: 1600,
					found: 400,
					k: 2,
					confidence: 0.95,
					recallEstimate: 0.9615,
					recallLowerBound: 0.8892,
					stoppingRuleMetAt: '2026-10-09T12:05:00Z',
					progress: { judged: 200, total: 200 },
				},
				{
					id: 's-3',
					drawnAt: '2026-10-09T10:00:00Z',
					documents: new Array(200).fill('d'),
					nullSetSize: 1600,
					found: 400,
					progress: { judged: 150, total: 200 },
				},
			],
		})
		await wrapper.vm.load()
		await flushPromises()
		const states = wrapper
			.findAll('[data-testid="document-review-sample-state"]')
			.map((node) => node.text())
		expect(states).toEqual(['Stopping rule met', '150 of 200 judged'])
		expect(
			wrapper.findAll('[data-testid="document-review-sample"]')[0].text(),
		).toContain('88,9')

		axios.post.mockResolvedValue({
			data: {
				id: 's-3',
				drawnAt: '2026-10-09T10:00:00Z',
				documents: ['d1'],
				judgements: { d1: 'in-scope' },
				progress: { judged: 1, total: 1 },
				recallLowerBound: 0.9,
				recallEstimate: 0.95,
				confidence: 0.95,
			},
		})
		wrapper.vm.samples = [
			{
				id: 's-3',
				drawnAt: '2026-10-09T10:00:00Z',
				documents: ['d1'],
				judgements: {},
				progress: { judged: 0, total: 1 },
			},
		]
		await flushPromises()
		await wrapper
			.find('[data-testid="document-review-judge-in"]')
			.trigger('click')
		await flushPromises()
		expect(axios.post).toHaveBeenLastCalledWith(
			'/index.php/apps/dossiq/api/cases/case-x/review/recall/samples/s-3/judgements',
			{ documentRef: 'd1', inScope: true },
		)
		expect(
			wrapper.findAll('[data-testid="document-review-sample-document"]'),
		).toHaveLength(0)
	})

	it('lists the rules with their conditions and counts, and applies them to the unmarked documents', async () => {
		const rules = [
			{
				id: 'r-1',
				name: 'Nieuwsbrieven',
				conditions: { senderDomain: 'nieuwsbrief.example.nl' },
				effect: 'out-of-scope',
				order: 1,
				active: true,
				decided: 312,
				overturned: 2,
			},
			{
				id: 'r-2',
				name: 'Mail van de projectleider',
				conditions: { custodian: 'A. de Wit', textContains: 'fietspad' },
				effect: 'in-scope',
				order: 2,
				active: false,
				decided: 0,
				overturned: 0,
			},
		]
		answer(enabledSummary, undefined, rules)
		axios.post.mockResolvedValue({
			data: { counts: { Nieuwsbrieven: 1 }, marked: 1, considered: 1 },
		})
		const wrapper = mountPanel()
		await flushPromises()

		const rows = wrapper.findAll('[data-testid="document-review-rule-row"]')
		expect(rows).toHaveLength(2)
		expect(
			rows[0].find('[data-testid="document-review-rule-conditions"]').text(),
		).toBe('Sender domain is nieuwsbrief.example.nl')
		expect(
			rows[0].find('[data-testid="document-review-rule-decided"]').text(),
		).toBe('312 documents')
		expect(rows[0].text()).toContain('2 overturned by a reviewer')
		expect(
			rows[1].find('[data-testid="document-review-rule-conditions"]').text(),
		).toBe('Custodian is A. de Wit and the text contains fietspad')
		expect(rows[1].text()).toContain('Switched off')

		const applySelector = '[data-testid="document-review-apply-rules"]'
		expect(wrapper.find(applySelector).text()).toBe(
			'Apply the rules to 1 document',
		)
		// Under a loaded runner the button can still be re-rendering: click the current, enabled one.
		await vi.waitFor(() =>
			expect(
				wrapper.find(applySelector).attributes('disabled'),
			).toBeUndefined(),
		)
		await wrapper.find(applySelector).trigger('click')
		await vi.waitFor(() =>
			expect(axios.post).toHaveBeenCalledWith(
				'/index.php/apps/dossiq/api/cases/case-x/review/triage/apply',
			),
		)
		await flushPromises()
		expect(wrapper.find('[data-testid="document-review-applied"]').text()).toBe(
			'The rules marked 1 document.',
		)

		axios.put.mockResolvedValue({ data: {} })
		await rows[1]
			.find('[data-testid="document-review-rule-toggle"]')
			.trigger('click')
		await flushPromises()
		expect(axios.put).toHaveBeenCalledWith(
			'/index.php/apps/dossiq/api/cases/case-x/review/triage/rules/r-2',
			{ active: true },
		)
	})

	it('builds the four tiles from the summary, zero for what it leaves out', async () => {
		answer(enabledSummary)
		const wrapper = mountPanel()
		await flushPromises()

		expect(wrapper.vm.tiles).toEqual([
			{
				key: 'in-scope',
				label: 'Relevant',
				value: 6,
				note: '4 with a verdict',
			},
			{
				key: 'out-of-scope',
				label: 'Not relevant',
				value: 3,
				note: 'no verdict needed',
			},
			{
				key: 'unmarked',
				label: 'Not marked yet',
				value: 1,
				note: 'waiting for a rule or a reviewer',
			},
			{
				key: 'outstanding',
				label: 'Still to assess',
				value: 3,
				note: 'relevant without a verdict, and unmarked',
			},
		])

		wrapper.vm.summary = { enabled: true }
		expect(wrapper.vm.tiles.map((tile) => [tile.value, tile.note])).toEqual([
			[0, '0 with a verdict'],
			[0, 'no verdict needed'],
			[0, 'waiting for a rule or a reviewer'],
			[0, 'relevant without a verdict, and unmarked'],
		])
		wrapper.vm.summary = null
		expect(wrapper.vm.tiles.map((tile) => tile.value)).toEqual([0, 0, 0, 0])
	})

	it('reads nothing without a case', async () => {
		const wrapper = mountPanel({ objectId: '' })
		await flushPromises()

		expect(axios.get).not.toHaveBeenCalled()
		expect(wrapper.vm.loading).toBe(false)
	})

	it('reads answers without lists or recall fields as empty', async () => {
		axios.get.mockImplementation((url) => {
			if (url.endsWith('/review/summary')) {
				return Promise.resolve({ data: { enabled: true } })
			}
			return Promise.resolve({
				data: url.endsWith('/review/recall')
					? undefined
					: { results: 'none' },
			})
		})
		const wrapper = mountPanel()
		await flushPromises()

		expect(wrapper.vm.batches).toEqual([])
		expect(wrapper.vm.rules).toEqual([])
		expect(wrapper.vm.rule).toBeNull()
		expect(wrapper.vm.reviewStarted).toBe(false)
		expect(wrapper.vm.samples).toEqual([])
		expect(wrapper.vm.error).toBe('')
		expect(wrapper.vm.loading).toBe(false)
		expect(axios.get.mock.calls.map(([url]) => url.split('/review')[1])).toEqual(
			['/summary', '/batches', '/recall', '/triage/rules'],
		)
	})

	it('keeps the recall answer and a null summary', async () => {
		answer(enabledSummary, {
			rule: { targetRecall: 0.8 },
			reviewStarted: true,
			samples: [{ id: 's-1' }],
		})
		const wrapper = mountPanel()
		await flushPromises()

		expect(wrapper.vm.rule).toEqual({ targetRecall: 0.8 })
		expect(wrapper.vm.reviewStarted).toBe(true)
		expect(wrapper.vm.samples).toEqual([{ id: 's-1' }])

		axios.get.mockResolvedValue({ data: null })
		await wrapper.vm.load()
		expect(wrapper.vm.summary).toBeNull()
		// Summary, batches, recall, rules and the open documents' titles, then the summary alone.
		expect(axios.get).toHaveBeenCalledTimes(6)
	})

	it('fails closed with the server message or a plain sentence', async () => {
		axios.get.mockRejectedValue({
			response: { data: { message: 'No access.' } },
		})
		const wrapper = mountPanel()
		await flushPromises()
		expect(wrapper.vm.error).toBe('No access.')
		expect(wrapper.vm.loading).toBe(false)

		axios.get.mockRejectedValue(new Error('network'))
		await wrapper.vm.load()
		expect(wrapper.vm.error).toBe('The document review could not be read.')
	})

	it('says where a sample stands', async () => {
		answer({ enabled: false })
		const wrapper = mountPanel()
		await flushPromises()

		expect(wrapper.vm.sampleState({ progress: { judged: 2, total: 5 } })).toBe(
			'2 of 5 judged',
		)
		expect(wrapper.vm.sampleState({})).toBe('0 of 0 judged')
		expect(
			wrapper.vm.sampleState({
				recallLowerBound: 0.7,
				stoppingRuleMetAt: '2026-10-01',
			}),
		).toBe('Stopping rule met')
		expect(wrapper.vm.sampleState({ recallLowerBound: 0.7 })).toBe('Estimated')
		wrapper.vm.rule = { targetRecall: 0.8 }
		expect(wrapper.vm.sampleState({ recallLowerBound: 0.7 })).toBe(
			'Below the target',
		)
	})
})
