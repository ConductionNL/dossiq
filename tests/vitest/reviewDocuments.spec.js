// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * A reviewer opens one document of the review from the page, reads it and
 * marks it, also a document a triage rule set aside (REQ-WRT-001/002).
 *
 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
 */
import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'

const { documentTitles, markRelevance, ruleDocuments } =
	await import('../../src/services/reviewDocuments.js')
const { default: DocumentReviewPanel } =
	await import('../../src/components/case/DocumentReviewPanel.vue')
const { default: ReviewDocumentDialog } =
	await import('../../src/dialogs/ReviewDocumentDialog.vue')

const SUMMARY = {
	enabled: true,
	relevance: { inScope: 1, outOfScope: 2, unmarked: 1 },
	verdicts: { total: 0 },
	outstanding: { count: 1, documents: ['d1'] },
	unseen: {},
}

const TITLES = {
	d1: 'Mail van de wethouder',
	d7: 'Nieuwsbrief oktober',
	d8: 'Nieuwsbrief november',
}

/**
 * Answer the panel's reads.
 *
 * @return {void}
 */
function answer() {
	axios.get.mockImplementation((url, config) => {
		if (url.endsWith('/review/summary')) {
			return Promise.resolve({ data: SUMMARY })
		}
		if (url.endsWith('/review/triage/rules')) {
			return Promise.resolve({
				data: {
					results: [
						{
							id: 'r-1',
							name: 'Nieuwsbrieven',
							effect: 'out-of-scope',
							decided: 2,
						},
					],
				},
			})
		}
		if (url.endsWith('/objects/dossiq/informatieobject')) {
			const ids = config?.params?._ids ?? []
			return Promise.resolve({
				data: {
					results: ids
						.filter((id) => TITLES[id])
						.map((id) => ({ id, title: TITLES[id] })),
				},
			})
		}
		if (url.endsWith('/objects/dossiq/documentReview')) {
			return Promise.resolve({
				data: {
					results: [{ documentRef: 'd7' }, { documentRef: 'd8' }],
					total: 2,
				},
			})
		}
		return Promise.resolve({ data: { results: [] } })
	})
}

/**
 * The panel on case X, with the dialogs stubbed.
 *
 * @return {object} The wrapper.
 */
function mountPanel() {
	return mount(DocumentReviewPanel, {
		props: { objectId: 'case-x' },
		global: {
			stubs: {
				NcButton: { template: '<button v-bind="$attrs"><slot /></button>' },
				NcEmptyContent: true,
				NcLoadingIcon: true,
				AlertCircleOutline: true,
				RecallSampleDialog: true,
				ReviewBatchDialog: true,
				TriageRuleDialog: true,
				ReviewDocumentDialog: {
					props: ['documentRef', 'title', 'ruleName'],
					template: '<div data-testid="stub-dialog" />',
				},
				NcActions: { template: '<div><slot /></div>' },
				NcActionButton: {
					template: '<button v-bind="$attrs"><slot /></button>',
				},
			},
		},
	})
}

describe('the review documents a reviewer opens', () => {
	beforeEach(() => {
		axios.get.mockReset()
		axios.post.mockReset()
	})

	it('reads titles in batches of fifty, by id', async () => {
		axios.get.mockImplementation((url, config) =>
			Promise.resolve({
				data: {
					results: config.params._ids.map((id) => ({
						id,
						title: 'T ' + id,
					})),
				},
			}),
		)
		const refs = Array.from({ length: 120 }, (_, i) => 'd' + i)
		const titles = await documentTitles([...refs, 'd0', ''])

		expect(axios.get).toHaveBeenCalledTimes(3)
		expect(axios.get.mock.calls[0][1].params).toEqual({
			_ids: refs.slice(0, 50),
			_limit: 50,
			_fields: 'title',
		})
		expect(Object.keys(titles)).toHaveLength(120)
		expect(titles.d119).toBe('T d119')
	})

	it('keeps only rows with both an id and a title, reading the id from @self too', async () => {
		axios.get.mockResolvedValue({
			data: {
				results: [
					{ id: 'a', title: '' },
					{ title: 'No id' },
					{ '@self': { id: 'b' }, title: 'Via self' },
					{ id: 'c', title: 'Plain' },
					null,
				],
			},
		})
		expect(await documentTitles(['a', 'b', 'c'])).toEqual({ b: 'Via self', c: 'Plain' })
	})

	it('finds what a rule still holds, not what a reviewer took over', async () => {
		answer()
		expect(await ruleDocuments('case-x', 'Nieuwsbrieven')).toEqual({
			refs: ['d7', 'd8'],
			total: 2,
		})
		expect(axios.get.mock.calls[0][1].params).toMatchObject({
			case: 'case-x',
			rule: 'Nieuwsbrieven',
			relevanceSource: 'rule',
		})
	})

	it('marks a document through the relevance route', async () => {
		axios.post.mockResolvedValue({ data: { relevance: 'in-scope' } })
		await markRelevance('case-x', 'd 7', 'in-scope')
		expect(axios.post).toHaveBeenCalledWith(
			expect.stringContaining(
				'/apps/dossiq/api/cases/case-x/review/documents/d%207/relevance',
			),
			{ relevance: 'in-scope' },
		)
	})

	it('names the open documents by title and opens one', async () => {
		answer()
		const wrapper = mountPanel()
		await flushPromises()

		const open = wrapper.find('[data-testid="document-review-read-d1"]')
		expect(open.text()).toBe('Mail van de wethouder')
		await open.trigger('click')
		const dialog = wrapper.findComponent('[data-testid="stub-dialog"]')
		expect(dialog.exists()).toBe(true)
		expect(wrapper.vm.reading).toEqual({ ref: 'd1', rule: '' })
	})

	it('lists what a rule set aside and opens one under the rule, then reads both again once it is marked', async () => {
		answer()
		const wrapper = mountPanel()
		await flushPromises()

		await wrapper
			.find('[data-testid="document-review-rule-documents-toggle"]')
			.trigger('click')
		await flushPromises()
		const list = wrapper.find('[data-testid="document-review-rule-documents"]')
		expect(list.text()).toContain('Nieuwsbrief oktober')
		expect(list.text()).toContain('Nieuwsbrief november')

		await wrapper
			.find('[data-testid="document-review-rule-document-d7"]')
			.trigger('click')
		expect(wrapper.vm.reading).toEqual({ ref: 'd7', rule: 'Nieuwsbrieven' })

		axios.get.mockClear()
		await wrapper.vm.onMarked()
		const read = axios.get.mock.calls.map(([url]) => url)
		expect(read.some((url) => url.endsWith('/review/summary'))).toBe(true)
		expect(
			read.some((url) => url.endsWith('/objects/dossiq/documentReview')),
		).toBe(true)
		expect(wrapper.vm.reading).toBeNull()
	})
})

describe('the review document dialog', () => {
	beforeEach(() => {
		axios.get.mockReset()
		axios.post.mockReset()
	})

	/**
	 * The dialog for one document, its viewer and chrome stubbed.
	 *
	 * @return {object} The wrapper.
	 */
	function mountDialog() {
		return mount(ReviewDocumentDialog, {
			props: {
				caseId: 'case-x',
				documentRef: 'd7',
				title: 'Nieuwsbrief oktober',
				ruleName: 'Nieuwsbrieven',
			},
			global: {
				stubs: {
					NcDialog: {
						template: '<div><slot /><slot name="actions" /></div>',
					},
					CnDialog: {
						template: '<div><slot /><slot name="actions" /></div>',
					},
					NcButton: {
						template: '<button v-bind="$attrs"><slot /></button>',
					},
					PagedDocumentViewer: true,
				},
			},
		})
	}

	it('says which rule marked it and marks it relevant', async () => {
		axios.post.mockResolvedValue({
			data: { relevance: 'in-scope', overturnedRule: 'Nieuwsbrieven' },
		})
		const wrapper = mountDialog()

		expect(
			wrapper.find('[data-testid="review-document-rule"]').text(),
		).toContain('Nieuwsbrieven')
		await wrapper.find('[data-testid="review-document-in"]').trigger('click')
		await flushPromises()

		expect(axios.post.mock.calls[0][1]).toEqual({ relevance: 'in-scope' })
		expect(wrapper.emitted('marked')[0][0]).toEqual({
			relevance: 'in-scope',
			overturnedRule: 'Nieuwsbrieven',
		})
	})

	it('waits for the pages seen to be recorded before it marks the document', async () => {
		const order = []
		let reportDone
		const settle = () =>
			new Promise((resolve) => {
				reportDone = () => {
					order.push('pages-seen')
					resolve()
				}
			})
		axios.post.mockImplementation(() => {
			order.push('relevance')
			return Promise.resolve({ data: { relevance: 'in-scope' } })
		})
		const wrapper = mount(ReviewDocumentDialog, {
			props: {
				caseId: 'case-x',
				documentRef: 'd7',
				title: 'Nieuwsbrief oktober',
				ruleName: 'Nieuwsbrieven',
			},
			global: {
				stubs: {
					CnDialog: {
						template: '<div><slot /><slot name="actions" /></div>',
					},
					NcButton: {
						template: '<button v-bind="$attrs"><slot /></button>',
					},
					PagedDocumentViewer: {
						template: '<div />',
						methods: { settle },
					},
				},
			},
		})

		await wrapper.find('[data-testid="review-document-in"]').trigger('click')
		await flushPromises()
		expect(order).toEqual([])

		reportDone()
		await flushPromises()
		expect(order).toEqual(['pages-seen', 'relevance'])
		expect(wrapper.emitted('marked')).toHaveLength(1)
	})

	it('shows a refusal as the server said it and stays open', async () => {
		axios.post.mockRejectedValue({
			response: {
				data: { message: 'Only a reviewer of this case can mark it.' },
			},
		})
		const wrapper = mountDialog()

		await wrapper.find('[data-testid="review-document-out"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('[data-testid="review-document-error"]').text()).toBe(
			'Only a reviewer of this case can mark it.',
		)
		expect(wrapper.emitted('marked')).toBeUndefined()
	})
})
