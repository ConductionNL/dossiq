<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  One case document, page by page, telling the review which pages the
  reviewer saw (REQ-WRT-005). A verdict waits until the required pages are
  seen, and nothing else in dossiq knows which page was on screen.

  GENERIC (decision 182). It names no procedure: any case whose type reviews
  its documents can place it. A PDF is drawn with pdf.js, which is loaded only
  when a document is opened; an image is page 1 of 1. A page is reported once
  at least half of it has been in view, never on load, so scrolling to the end
  is what makes the last page seen. Any other format is offered as a download
  and nothing is reported for it.

  @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
-->
<template>
	<section
		class="paged-document"
		:aria-label="t('dossiq', 'Pages of {title}', { title: titleText })"
		data-testid="paged-document">
		<div class="paged-document__head">
			<strong>{{ titleText }}</strong>
			<span
				v-if="pageCount > 0"
				class="paged-document__progress"
				role="status"
				data-testid="paged-document-progress">
				{{
					n(
						'dossiq',
						'Seen {seen} of {total} page',
						'Seen {seen} of {total} pages',
						pageCount,
						{
							seen: seenCount,
							total: pageCount,
						},
					)
				}}
			</span>
		</div>

		<p v-if="loading" role="status" data-testid="paged-document-loading">
			{{ t('dossiq', 'Loading the document…') }}
		</p>
		<p
			v-else-if="error"
			class="paged-document__error"
			role="alert"
			data-testid="paged-document-error">
			{{ error }}
		</p>
		<p
			v-else-if="kind === null"
			class="paged-document__note"
			data-testid="paged-document-unpaged">
			{{
				t(
					'dossiq',
					'This document has no pages that can be shown here. Download it to read it; its pages are not counted as seen.',
				)
			}}
			<a :href="downloadUrl" data-testid="paged-document-download">{{
				t('dossiq', 'Download')
			}}</a>
		</p>

		<p
			v-if="reportError"
			class="paged-document__error"
			role="alert"
			data-testid="paged-document-report-error">
			{{ reportError }}
		</p>

		<div
			v-show="!loading && !error && kind !== null"
			ref="scroller"
			class="paged-document__pages"
			tabindex="0"
			data-testid="paged-document-pages">
			<figure
				v-for="page in pageNumbers"
				:key="page"
				:ref="(element) => remember(page, element)"
				:data-page="page"
				class="paged-document__page"
				:style="pageStyle"
				:data-testid="'paged-document-page-' + page">
				<img
					v-if="kind === 'image' && imageUrl"
					:src="imageUrl"
					:alt="
						t('dossiq', 'Page {page} of {title}', {
							page,
							title: titleText,
						})
					"
					@load="onImageLoad" />
				<canvas
					v-else-if="kind === 'pdf'"
					:aria-label="
						t('dossiq', 'Page {page} of {title}', {
							page,
							title: titleText,
						})
					"
					role="img" />
				<figcaption>
					{{
						t('dossiq', 'Page {page} of {total}', {
							page,
							total: pageCount,
						})
					}}
					<span
						v-if="seen.includes(page)"
						data-testid="paged-document-seen">
						· {{ t('dossiq', 'seen') }}
					</span>
				</figcaption>
			</figure>
		</div>
	</section>
</template>

<script>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { markRaw } from 'vue'
import {
	documentFileUrl,
	openPdf,
	readDocumentFile,
	watchPages,
} from '../../services/pagedDocument.js'
import { createPagesSeenReporter } from '../../services/pagesSeenReporter.js'

/** Width a PDF page is drawn at, in CSS pixels. */
const PAGE_WIDTH = 640

export default {
	name: 'PagedDocumentViewer',

	props: {
		/** The case the document is reviewed on. */
		caseId: {
			type: String,
			required: true,
		},

		/** The document, as the review knows it. */
		documentRef: {
			type: String,
			required: true,
		},

		/** What the document is called. */
		title: {
			type: String,
			default: '',
		},
	},

	emits: ['seen'],

	data() {
		return {
			loading: true,
			error: '',
			reportError: '',
			kind: null,
			pageCount: 0,
			aspect: 1.414,
			imageUrl: '',
			seen: [],
		}
	},

	computed: {
		/** @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005 */
		titleText() {
			return this.title || t('dossiq', 'Document without a title')
		},

		/** @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005 */
		pageNumbers() {
			return Array.from({ length: this.pageCount }, (_, index) => index + 1)
		},

		/** @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005 */
		pageStyle() {
			return this.kind === 'pdf'
				? { aspectRatio: String(1 / this.aspect) }
				: {}
		},

		/** @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005 */
		seenCount() {
			return this.seen.length
		},

		/** @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005 */
		downloadUrl() {
			return documentFileUrl(this.documentRef)
		},
	},

	watch: {
		/**
		 * Another document: start over.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
		 */
		async documentRef() {
			await this.close()
			await this.open()
		},
	},

	created() {
		this.elements = new Map()
		this.drawn = new Set()
		this.pdf = null
		this.reporter = null
		this.drawWatch = null
		this.seenWatch = null
	},

	async mounted() {
		await this.open()
	},

	async beforeUnmount() {
		await this.close()
	},

	methods: {
		n,
		t,

		/**
		 * Keep a page's element, for the watchers.
		 *
		 * @param {number} page The page.
		 * @param {Element|null} element Its element, or null when it leaves.
		 * @return {void}
		 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
		 */
		remember(page, element) {
			if (element) {
				this.elements.set(page, element)
			} else {
				this.elements.delete(page)
			}
		},

		/**
		 * Read the document and start watching its pages.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
		 */
		async open() {
			this.loading = true
			this.error = ''
			this.reportError = ''
			this.seen = []
			this.pageCount = 0
			this.reporter = createPagesSeenReporter({
				caseId: this.caseId,
				documentRef: this.documentRef,
				onSaved: (review) => {
					this.reportError = ''
					this.$emit('seen', review)
				},
				onError: () => {
					this.reportError = t(
						'dossiq',
						'The pages you saw could not be recorded. They are sent again when you scroll back to them.',
					)
				},
			})
			try {
				const file = await readDocumentFile(this.documentRef)
				this.kind = file.kind
				if (file.kind === 'pdf') {
					this.pdf = markRaw(await openPdf(file.data))
					const first = await this.pdf.getPage(1)
					const box = first.getViewport({ scale: 1 })
					this.aspect = box.height / box.width
					this.pageCount = this.pdf.numPages
				} else if (file.kind === 'image') {
					this.imageUrl = URL.createObjectURL(
						new Blob([file.data], { type: file.contentType }),
					)
					this.pageCount = 1
				}
			} catch (failure) {
				const status = failure?.response?.status
				this.error =
					status === 403
						? t('dossiq', 'You may not read this document.')
						: t('dossiq', 'The document could not be opened.')
			} finally {
				this.loading = false
			}
			if (this.pageCount > 0) {
				await this.$nextTick()
				this.watch()
			}
		},

		/**
		 * Draw pages as they come near, and report them once they are seen.
		 *
		 * @return {void}
		 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
		 */
		watch() {
			const root = this.$refs.scroller
			this.seenWatch = watchPages(root, { onDisplayed: (page) => this.onSeen(page) })
			if (this.kind === 'image') {
				// Watched once the image has loaded (onImageLoad), not before.
				return
			}
			this.drawWatch = watchPages(root, {
				onDisplayed: (page) => this.draw(page),
				share: 0,
				margin: '400px 0px',
			})
			this.elements.forEach((element) => this.drawWatch.observe(element))
		},

		/**
		 * The image is on screen: its one page may now be seen.
		 *
		 * @return {void}
		 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
		 */
		onImageLoad() {
			const element = this.elements.get(1)
			if (element && this.seenWatch) {
				this.seenWatch.observe(element)
			}
		},

		/**
		 * Draw one PDF page, once; it may be seen only after it is drawn.
		 *
		 * @param {number} page The page.
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
		 */
		async draw(page) {
			const element = this.elements.get(page)
			if (!this.pdf || !element || this.drawn.has(page)) {
				return
			}
			this.drawn.add(page)
			try {
				const pdfPage = await this.pdf.getPage(page)
				const base = pdfPage.getViewport({ scale: 1 })
				const ratio = window.devicePixelRatio || 1
				const viewport = pdfPage.getViewport({
					scale: (PAGE_WIDTH / base.width) * ratio,
				})
				const canvas = element.querySelector('canvas')
				canvas.width = Math.floor(viewport.width)
				canvas.height = Math.floor(viewport.height)
				await pdfPage.render({
					canvas,
					canvasContext: canvas.getContext('2d'),
					viewport,
				}).promise
				this.seenWatch?.observe(element)
			} catch {
				// Not drawn, so not seen: let the next pass try it again.
				this.drawn.delete(page)
			}
		},

		/**
		 * A page was in view: show it as seen and report it.
		 *
		 * @param {number} page The page.
		 * @return {void}
		 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
		 */
		/**
		 * Wait until the pages seen so far are recorded, before another write about this document.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
		 */
		async settle() {
			await this.reporter?.settle()
		},

		onSeen(page) {
			if (!this.seen.includes(page)) {
				this.seen = [...this.seen, page]
			}
			this.reporter?.displayed(page, this.pageCount)
		},

		/**
		 * Stop watching, send what is pending and let the file go.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
		 */
		async close() {
			this.drawWatch?.disconnect()
			this.seenWatch?.disconnect()
			this.drawWatch = null
			this.seenWatch = null
			this.drawn.clear()
			await this.reporter?.flush()
			this.reporter = null
			if (this.pdf) {
				const pdf = this.pdf
				this.pdf = null
				await pdf.destroy()
			}
			if (this.imageUrl) {
				URL.revokeObjectURL(this.imageUrl)
				this.imageUrl = ''
			}
		},
	},
}
</script>

<style scoped>
.paged-document {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.paged-document__head {
	display: flex;
	justify-content: space-between;
	gap: 12px;
	flex-wrap: wrap;
}

.paged-document__progress,
.paged-document__note {
	color: var(--color-text-maxcontrast);
}

.paged-document__error {
	color: var(--color-error-text);
}

.paged-document__pages {
	max-height: 60vh;
	overflow-y: auto;
	padding: 8px;
	background: var(--color-background-dark);
	border-radius: var(--border-radius-large);
}

.paged-document__page {
	max-width: 640px;
	margin: 0 auto 12px;
	background: var(--color-main-background);
}

.paged-document__page canvas,
.paged-document__page img {
	display: block;
	width: 100%;
	height: auto;
}

.paged-document__page figcaption {
	padding: 4px 8px;
	font-size: var(--font-size-small, 13px);
	color: var(--color-text-maxcontrast);
}
</style>
