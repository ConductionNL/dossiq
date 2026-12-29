// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Reports the pages a reviewer displayed to the document review, each page once.
 *
 * Generic (decision 182): any viewer that knows which page it shows calls
 * `displayed(page, pageCount)` as a page comes into view. The reporter collects
 * the pages and posts them in one call per short pause, so paging quickly
 * through a long document does not send one request per page, and a page seen
 * twice in one viewing is reported once.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The route the pages are reported to.
 *
 * @param {string} caseId      The case.
 * @param {string} documentRef The document.
 * @return {string} The url.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
export function pagesSeenUrl(caseId, documentRef) {
	return generateUrl(
		`/apps/dossiq/api/cases/${encodeURIComponent(caseId)}/review/documents/${encodeURIComponent(documentRef)}/pages-seen`,
	)
}

/**
 * Whether a number is a whole number of at least 1.
 *
 * @param {number} value The number.
 * @return {boolean} True for 1, 2, 3...
 */
function isPositiveInteger(value) {
	return Number.isInteger(value) && value > 0
}

/**
 * A reporter for one document in one viewing.
 *
 * @param {object}   options             The options.
 * @param {string}   options.caseId      The case.
 * @param {string}   options.documentRef The document.
 * @param {number}   [options.delay]     How long to wait for more pages before posting, in ms.
 * @param {(review: object) => void} [options.onSaved]   Called with the saved review (with `unseen`) after each post.
 * @param {(error: Error) => void} [options.onError]   Called with the error when a post fails.
 * @return {{displayed: (page: number, count?: number) => void, flush: () => Promise<object|null>, settle: () => Promise<void>, reported: () => Array<number>}} The reporter.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
export function createPagesSeenReporter({
	caseId,
	documentRef,
	delay = 400,
	onSaved = () => {},
	onError = () => {},
}) {
	const reported = new Set()
	let pending = new Set()
	let pageCount = null
	let timer = null
	const inFlight = new Set()

	/**
	 * Post what is pending, if anything.
	 *
	 * @return {Promise<object|null>} The saved review, or null when nothing was pending.
	 */
	async function flush() {
		if (timer !== null) {
			clearTimeout(timer)
			timer = null
		}
		if (pending.size === 0) {
			return null
		}
		const pages = [...pending].sort((a, b) => a - b)
		pending = new Set()
		pages.forEach((page) => reported.add(page))
		const body = { pages }
		if (pageCount !== null) {
			body.pageCount = pageCount
		}
		const sending = post(pages, body)
		inFlight.add(sending)
		try {
			return await sending
		} finally {
			inFlight.delete(sending)
		}
	}

	/**
	 * Post one report.
	 *
	 * @param {Array<number>} pages The pages it reports.
	 * @param {object}        body  The request body.
	 * @return {Promise<object|null>} The saved review, or null when the post failed.
	 */
	async function post(pages, body) {
		try {
			const { data } = await axios.post(
				pagesSeenUrl(caseId, documentRef),
				body,
			)
			onSaved(data)
			return data
		} catch (error) {
			// Not seen as far as the server knows: let the next display report them again.
			pages.forEach((page) => reported.delete(page))
			onError(error)
			return null
		}
	}

	/**
	 * Send what is pending and wait until every report of this viewing has been answered.
	 *
	 * A report stores the whole review row, so another write about the same document (a
	 * marking, an assessment) waits for this first: posted side by side, the report read
	 * the row before the other write stored it and saved its older copy over it.
	 *
	 * @return {Promise<void>} Resolves once nothing is pending or on its way.
	 */
	async function settle() {
		await flush()
		await Promise.allSettled([...inFlight])
	}

	/**
	 * Whether a page is already reported or waiting to be.
	 *
	 * @param {number} number The page number.
	 * @return {boolean} True when nothing more is needed for it.
	 */
	function isKnown(number) {
		return reported.has(number) || pending.has(number)
	}

	/**
	 * A page came into view.
	 *
	 * @param {number}      page    The page number, from 1.
	 * @param {number|null} [count] The document's page count, when the viewer knows it.
	 * @return {void}
	 */
	function displayed(page, count) {
		const number = Number(page)
		if (!isPositiveInteger(number)) {
			return
		}
		pageCount = isPositiveInteger(Number(count)) ? Number(count) : pageCount
		if (isKnown(number)) {
			return
		}
		pending.add(number)
		if (timer !== null) {
			clearTimeout(timer)
		}
		timer = setTimeout(() => {
			flush()
		}, delay)
	}

	return {
		displayed,
		flush,
		settle,
		reported: () => [...reported].sort((a, b) => a - b),
	}
}
