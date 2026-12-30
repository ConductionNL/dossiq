// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Filinq's compare view, from dossiq (woo-delivered-set-is-a-record REQ-WDS-004).
//
// Filinq ships the original/delivered split view as a self-contained bundle,
// `js/filinq-compare.js`, which sets `OCA.Filinq.mountCompare(el, { original,
// delivered, labels })` and returns a handle with `unmount()` (filinq
// anonymization-review-workbench REQ-DDARW-014). Dossiq loads it only when a
// compare dialog opens, and only when filinq is installed.

import { generateFilePath } from '@nextcloud/router'

let loading = null

/**
 * Is filinq installed on this instance?
 *
 * `OC.appswebroots` is keyed by installed app id: the same duck-typed question
 * `IAppManager::isInstalled()` answers on the server. Read per call, never at
 * module load.
 *
 * @param {object} [roots] The app web roots; defaults to `OC.appswebroots`.
 * @return {boolean} True when filinq is installed.
 * @spec openspec/specs/document-compare/spec.md#requirement-an-original-and-the-file-that-went-out-are-compared-side-by-side-req-dcp-001
 */
export function isFilinqInstalled(roots = globalThis.OC?.appswebroots ?? {}) {
	return Object.hasOwn(roots || {}, 'filinq')
}

/**
 * Load filinq's compare bundle once and answer its `mountCompare`, or null.
 *
 * Null means the view is not there: filinq is absent, the bundle did not load,
 * or it loaded without the function (an older filinq). The caller then says
 * the compare view needs filinq; it never draws something that looks like a
 * comparison.
 *
 * @param {object} [env] `{ win, doc, roots }`, for tests.
 * @return {Promise<(function(HTMLElement, object): {unmount: function(): void})|null>} `mountCompare(el, options)`, or null.
 * @spec openspec/specs/document-compare/spec.md#requirement-an-original-and-the-file-that-went-out-are-compared-side-by-side-req-dcp-001
 */
export function loadFilinqCompare(env = {}) {
	const page = pageOf(env)
	const found = () => page.win.OCA?.Filinq?.mountCompare || null
	if (!isFilinqInstalled(env.roots)) {
		return Promise.resolve(null)
	}
	if (found()) {
		return Promise.resolve(found())
	}
	if (!loading) {
		loading = loadCompareScript(page, found)
	}
	return loading
}

/**
 * The window and document to load into: the given ones, else the page's own.
 *
 * @param {{win?: Window, doc?: Document}} env The environment.
 * @return {{win: Window, doc: Document}} The window and document.
 */
function pageOf(env) {
	return { win: env.win || window, doc: env.doc || document }
}

/**
 * Add filinq's compare script to the page.
 *
 * @param {{win: Window, doc: Document}} page The window and document.
 * @param {() => (object|null)} found Reads the compare mount once the script ran.
 * @return {Promise<object|null>} The mount, or null when the script failed.
 */
function loadCompareScript(page, found) {
	return new Promise((resolve) => {
		const script = page.doc.createElement('script')
		script.src = generateFilePath('filinq', 'js', 'filinq-compare.js')
		script.async = true
		if (page.win.OC?.requestToken) {
			script.nonce = btoa(page.win.OC.requestToken)
		}
		script.onload = () => resolve(found())
		script.onerror = () => {
			// Let a later dialog try again: the failure may be transient.
			loading = null
			resolve(null)
		}
		page.doc.head.appendChild(script)
	})
}

/**
 * Forget a load in progress. For tests.
 *
 * @return {void}
 * @spec openspec/specs/document-compare/spec.md#requirement-an-original-and-the-file-that-went-out-are-compared-side-by-side-req-dcp-001
 */
export function resetFilinqCompare() {
	loading = null
}
