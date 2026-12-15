// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * A reviewer reads a document page by page, and each page in view is
 * reported to the review once (REQ-WRT-005, woo-review-triage 5.1).
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const file = vi.hoisted(() => ({
	kind: 'pdf',
	contentType: 'application/pdf',
	data: new ArrayBuffer(4),
	fail: null,
}))

vi.mock('../../src/services/pagedDocument.js', async (importOriginal) => {
	const real = await importOriginal()
	return {
		...real,
		readDocumentFile: vi.fn(async () => {
			if (file.fail) {
				throw file.fail
			}
			return {
				kind: real.pagedKindOf(file.contentType),
				contentType: file.contentType,
				data: file.data,
			}
		}),
		openPdf: vi.fn(async () => ({
			numPages: 3,
			getPage: async () => ({
				getViewport: ({ scale }) => ({
					width: 600 * scale,
					height: 800 * scale,
				}),
				render: () => ({ promise: Promise.resolve() }),
			}),
			destroy: vi.fn(async () => {}),
		})),
	}
})

const { pagedKindOf, documentFileUrl, shareInView } =
	await import('../../src/services/pagedDocument.js')
const { pagesSeenUrl } = await import('../../src/services/pagesSeenReporter.js')
const { default: PagedDocumentViewer } =
	await import('../../src/components/review/PagedDocumentViewer.vue')

/** Observers jsdom lacks: a test says which page is how far in view. */
const observers = []
class FakeObserver {
	constructor(callback) {
		this.callback = callback
		this.elements = new Set()
		observers.push(this)
	}

	observe(element) {
		this.elements.add(element)
	}

	disconnect() {
		this.elements.clear()
	}
}

/**
 * Bring a page into view by a share of its height.
 *
 * @param {object} wrapper The mounted viewer.
 * @param {number} page The page.
 * @param {number} ratio How much of it is in view.
 * @return {Promise<void>}
 */
async function show(wrapper, page, ratio) {
	const element = wrapper.find(`[data-page="${page}"]`).element
	for (const observer of [...observers]) {
		if (observer.elements.has(element)) {
			observer.callback([
				{
					target: element,
					isIntersecting: ratio > 0,
					intersectionRatio: ratio,
					intersectionRect: { height: ratio * 100 },
					boundingClientRect: { height: 100 },
					rootBounds: { height: 1000 },
				},
			])
		}
	}
	await flushPromises()
}

describe('paged document viewer', () => {
	beforeEach(() => {
		vi.useFakeTimers()
		observers.length = 0
		globalThis.IntersectionObserver = FakeObserver
		HTMLCanvasElement.prototype.getContext = () => ({})
		file.contentType = 'application/pdf'
		file.fail = null
		axios.post.mockReset()
		axios.post.mockResolvedValue({ data: { documentRef: 'doc-1', unseen: [] } })
	})

	afterEach(() => {
		vi.useRealTimers()
		delete globalThis.IntersectionObserver
	})

	it('knows which formats have pages to show', () => {
		expect(pagedKindOf('application/pdf')).toBe('pdf')
		expect(pagedKindOf('application/PDF; charset=binary')).toBe('pdf')
		expect(pagedKindOf('image/png')).toBe('image')
		expect(
			pagedKindOf(
				'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			),
		).toBeNull()
		expect(pagedKindOf('')).toBeNull()
		expect(documentFileUrl('a b')).toContain(
			'/apps/dossiq/api/objects/dossiq/document/a%20b/files/0/download',
		)
	})

	it('counts a page taller than the scroll area as in view once it fills half the area', () => {
		const entry = (shown, page, area) => ({
			intersectionRect: { height: shown },
			boundingClientRect: { height: page },
			rootBounds: { height: area },
		})
		// A 900px page in a 430px area can never be half in view by its own height.
		expect(shareInView(entry(430, 900, 430))).toBe(1)
		expect(shareInView(entry(200, 900, 430))).toBeLessThan(0.5)
		expect(shareInView(entry(50, 100, 430))).toBe(0.5)
		expect(shareInView(entry(10, 0, 430))).toBe(0)
	})

	it('testEachDisplayedPageIsReportedOnce: reports a page once it was half in view, after it is drawn', async () => {
		const wrapper = mount(PagedDocumentViewer, {
			props: { caseId: 'case-x', documentRef: 'doc-1', title: 'Besluit.pdf' },
		})
		await flushPromises()

		expect(wrapper.findAll('[data-page]')).toHaveLength(3)
		await vi.runAllTimersAsync()
		expect(axios.post).not.toHaveBeenCalled()

		// Near, so drawn; then a glimpse, which is not seeing it.
		await show(wrapper, 1, 0.01)
		await show(wrapper, 1, 0.2)
		await vi.runAllTimersAsync()
		expect(axios.post).not.toHaveBeenCalled()

		await show(wrapper, 1, 0.8)
		await show(wrapper, 2, 0.01)
		await show(wrapper, 2, 0.6)
		await show(wrapper, 1, 0.9)
		await vi.runAllTimersAsync()

		expect(axios.post).toHaveBeenCalledTimes(1)
		expect(axios.post).toHaveBeenCalledWith(pagesSeenUrl('case-x', 'doc-1'), {
			pages: [1, 2],
			pageCount: 3,
		})
		expect(
			wrapper.find('[data-testid="paged-document-progress"]').text(),
		).toContain('Seen 2 of 3 pages')
		expect(wrapper.emitted('seen')).toHaveLength(1)
	})

	it('does not count a page that was never drawn', async () => {
		const wrapper = mount(PagedDocumentViewer, {
			props: { caseId: 'case-x', documentRef: 'doc-1' },
		})
		await flushPromises()

		// Only the draw watcher observes page 3 until it is drawn.
		await show(wrapper, 3, 0.9)
		await vi.runAllTimersAsync()
		expect(axios.post).toHaveBeenCalledTimes(0)
	})

	it('offers a format without pages as a download and reports nothing', async () => {
		file.contentType = 'application/msword'
		const wrapper = mount(PagedDocumentViewer, {
			props: { caseId: 'case-x', documentRef: 'doc-2' },
		})
		await flushPromises()
		await vi.runAllTimersAsync()

		expect(wrapper.find('[data-testid="paged-document-unpaged"]').exists()).toBe(
			true,
		)
		expect(
			wrapper
				.find('[data-testid="paged-document-download"]')
				.attributes('href'),
		).toContain('/document/doc-2/')
		expect(wrapper.findAll('[data-page]')).toHaveLength(0)
		expect(axios.post).not.toHaveBeenCalled()
	})

	it('says so when the reviewer may not read the document', async () => {
		file.fail = Object.assign(new Error('refused'), {
			response: { status: 403 },
		})
		const wrapper = mount(PagedDocumentViewer, {
			props: { caseId: 'case-x', documentRef: 'doc-3' },
		})
		await flushPromises()

		expect(wrapper.find('[data-testid="paged-document-error"]').text()).toBe(
			'You may not read this document.',
		)
		expect(axios.post).not.toHaveBeenCalled()
	})

	it('sends what is pending when it closes', async () => {
		const wrapper = mount(PagedDocumentViewer, {
			props: { caseId: 'case-x', documentRef: 'doc-1' },
		})
		await flushPromises()
		await show(wrapper, 1, 0.01)
		await show(wrapper, 1, 1)

		wrapper.unmount()
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(pagesSeenUrl('case-x', 'doc-1'), {
			pages: [1],
			pageCount: 3,
		})
	})
})
