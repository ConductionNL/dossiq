// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Reads one case document so a viewer can show it page by page.
 *
 * Generic (decision 182): any viewer that must know which page a reviewer
 * actually looked at uses it. A PDF is opened with pdf.js, loaded only when a
 * document is opened so the case page does not carry it; an image is one page.
 * Any other format has no pages this viewer can show, and is offered as a
 * download instead, with no page reported for it.
 *
 * The file is read through dossiq's own clearance-gated download
 * (`CaseDocumentsDownloadController::downloadFile`), so a reviewer who may not
 * read the document gets the refusal, never the content.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The url the document's file is read from.
 *
 * The register, schema and file segments of the route are not read by the
 * controller; the document is found by its id alone.
 *
 * @param {string} documentRef The document.
 * @return {string} The url.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
export function documentFileUrl(documentRef) {
	return generateUrl(
		`/apps/dossiq/api/objects/dossiq/document/${encodeURIComponent(documentRef)}/files/0/download`,
	)
}

/**
 * How a format is shown: as PDF pages, as one image, or not at all.
 *
 * @param {string} contentType The file's media type, parameters allowed.
 * @return {'pdf'|'image'|null} The kind, or null when it has no pages to show.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
export function pagedKindOf(contentType) {
	const type = String(contentType || '')
		.split(';')[0]
		.trim()
		.toLowerCase()
	if (type === 'application/pdf') {
		return 'pdf'
	}
	if (['image/png', 'image/jpeg', 'image/gif', 'image/webp'].includes(type)) {
		return 'image'
	}
	return null
}

/**
 * Read the document's file.
 *
 * @param {string} documentRef The document.
 * @return {Promise<{kind: 'pdf'|'image'|null, contentType: string, data: ArrayBuffer}>} The file and how to show it.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
export async function readDocumentFile(documentRef) {
	const response = await axios.get(documentFileUrl(documentRef), {
		responseType: 'arraybuffer',
	})
	const contentType = String(response?.headers?.['content-type'] || '')
	return {
		kind: pagedKindOf(contentType),
		contentType,
		data: response.data,
	}
}

let pdfjsLoad = null

/**
 * pdf.js, imported once on first use, with its worker as a chunk of its own.
 *
 * @return {Promise<object>} The pdf.js module.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
export function loadPdfjs() {
	if (pdfjsLoad === null) {
		pdfjsLoad = import(/* webpackChunkName: "pdfjs" */ 'pdfjs-dist')
			.then((pdfjs) => {
				if (
					pdfjs.GlobalWorkerOptions.workerPort === null
					&& typeof Worker !== 'undefined'
				) {
					pdfjs.GlobalWorkerOptions.workerPort = new Worker(
						new URL(
							'pdfjs-dist/build/pdf.worker.min.mjs',
							import.meta.url,
						),
						{ type: 'module' },
					)
				}
				return pdfjs
			})
			.catch((error) => {
				pdfjsLoad = null
				throw error
			})
	}
	return pdfjsLoad
}

/**
 * Open a PDF from its bytes.
 *
 * @param {ArrayBuffer} data The file.
 * @return {Promise<object>} pdf.js' document proxy (`numPages`, `getPage(n)`, `destroy()`).
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
export async function openPdf(data) {
	const pdfjs = await loadPdfjs()
	return pdfjs.getDocument({ data: new Uint8Array(data) }).promise
}

/**
 * How much of a page counts as in view: the share of the page that is inside
 * the scroll area or, for a page taller than the area, the share of the area
 * the page fills, so a tall page can be seen at all.
 *
 * @param {{intersectionRect: {height: number}, boundingClientRect: {height: number}, rootBounds: ({height: number}|null)}} entry An intersection observer entry.
 * @return {number} Between 0 and 1.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
export function shareInView(entry) {
	const page = Number(entry?.boundingClientRect?.height) || 0
	const area = Number(entry?.rootBounds?.height) || page
	const span = Math.min(page, area)
	if (span <= 0) {
		return 0
	}
	return Math.min(1, (Number(entry?.intersectionRect?.height) || 0) / span)
}

/**
 * What watchPages uses for a share or margin the caller leaves out: half a page, no margin.
 */
const WATCH_DEFAULTS = Object.freeze({ share: 0.5, margin: '0px' })

/**
 * Watch page elements and call back once a page is far enough in view.
 *
 * With the default share, a page counts as displayed when at least half of
 * it is in view (`shareInView`), so a page only glimpsed at the edge while
 * scrolling past is not reported as seen. With `share: 0` and a margin it
 * tells a viewer which pages are about to come into view, to draw them.
 *
 * @param {Element}  root      The scroll area.
 * @param {{onDisplayed: (page: number) => void, share?: number, margin?: string}} watch
 *   Called with the page number (from `data-page`); the share of a page that must be in view, and a margin around the area.
 * @return {{observe: (element: Element) => void, disconnect: () => void}} The watcher.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
export function watchPages(root, watch) {
	if (typeof IntersectionObserver === 'undefined') {
		return { observe: () => {}, disconnect: () => {} }
	}
	const settings = { ...WATCH_DEFAULTS, ...watch }
	const observer = new IntersectionObserver(
		(entries) => reportDisplayed(entries, settings),
		{
			root,
			rootMargin: settings.margin,
			threshold: [0, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 0.9, 1],
		},
	)
	return {
		observe: (element) => observer.observe(element),
		disconnect: () => observer.disconnect(),
	}
}

/**
 * Call back for every observed page that is far enough in view.
 *
 * @param {IntersectionObserverEntry[]} entries The observer's entries.
 * @param {{onDisplayed: (page: number) => void, share: number}} settings The callback and the share.
 * @return {void}
 */
function reportDisplayed(entries, settings) {
	for (const entry of entries) {
		if (farEnoughInView(entry, settings.share)) {
			settings.onDisplayed(Number(entry.target.dataset.page))
		}
	}
}

/**
 * Whether an entry is in view, by at least the share (any part with share 0).
 *
 * @param {IntersectionObserverEntry} entry The entry.
 * @param {number} share The share that must be in view.
 * @return {boolean} True when far enough in view.
 */
function farEnoughInView(entry, share) {
	return entry.isIntersecting && (share === 0 || shareInView(entry) >= share)
}
