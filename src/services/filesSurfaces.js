/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The files browser's actions and the Viewer arrive once an object's page opens, not with every page.
 *
 * The Files app and its plugins register their file actions and New menu
 * entries on the Files app's additional-scripts load event. Those scripts weigh
 * megabytes and take about a second of the main thread, so the page leaves them
 * out. When a files browser mounts (nextcloud-vue's CnFilesBrowser emits
 * `cn:files:surfaces-needed` on the event bus: a case's Files tab, a contact's
 * documents) this fetches `/apps/dossiq/files-surfaces` once, a bare page the
 * server renders with that event dispatched, adds what it names that this page
 * lacks (the initial state first, scripts read it while they run, then the
 * stylesheets, then the scripts in their order) and emits
 * `cn:files:surfaces-loaded`, on which the browser reads its actions again.
 * They used to load on every object page right after it opened, which kept
 * every case page busy ~0.4-0.7 s longer although its files sit in one tab.
 * The Viewer comes the same way (its scripts cost every page ~150-300 ms);
 * until it has loaded a file opens through the library's fallback (preview,
 * new tab or the Files app).
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

import axios from '@nextcloud/axios'
import { emit, subscribe } from '@nextcloud/event-bus'
import { generateUrl } from '@nextcloud/router'

/** Emitted by a files browser that needs the Files app's scripts. */
export const SURFACES_NEEDED = 'cn:files:surfaces-needed'

/** Emitted once those scripts have run, so the browsers read their actions again. */
export const SURFACES_LOADED = 'cn:files:surfaces-loaded'

let loading = null

/**
 * Add to `doc` the initial state, stylesheets and scripts of `html` that `doc` does not have yet.
 *
 * Scripts are added with `async = false`, so they run in the order the server
 * wrote them, module scripts included; a script whose `src` is already on the
 * page is skipped, so Nextcloud's own and every app's global scripts run once.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 * @param {string} html The bare page the server rendered.
 * @param {Document} doc The page to add to.
 * @return {Promise<number>} The number of scripts added, once each has loaded or failed.
 */
export function addSurfaces(html, doc = document) {
	const parsed = new DOMParser().parseFromString(html, 'text/html')
	addInitialState(parsed, doc)
	addStylesheets(parsed, doc)
	const loads = addScripts(parsed, doc)
	return Promise.all(loads).then(() => loads.length)
}

/**
 * Add the hidden initial-state inputs `doc` does not have yet.
 *
 * @param {Document} parsed The parsed server page.
 * @param {Document} doc The page to add to.
 * @return {void}
 */
function addInitialState(parsed, doc) {
	for (const input of parsed.querySelectorAll(
		'input[type="hidden"][id^="initial-state-"]',
	)) {
		if (!doc.getElementById(input.id)) {
			doc.body.appendChild(doc.importNode(input, true))
		}
	}
}

/**
 * Add the stylesheets `doc` does not link yet.
 *
 * @param {Document} parsed The parsed server page.
 * @param {Document} doc The page to add to.
 * @return {void}
 */
function addStylesheets(parsed, doc) {
	const hrefs = new Set(
		[...doc.querySelectorAll('link[rel="stylesheet"]')].map((link) =>
			link.getAttribute('href'),
		),
	)
	for (const link of parsed.querySelectorAll('link[rel="stylesheet"][href]')) {
		if (!hrefs.has(link.getAttribute('href'))) {
			const el = doc.createElement('link')
			el.rel = 'stylesheet'
			el.href = link.getAttribute('href')
			doc.head.appendChild(el)
		}
	}
}

/**
 * The `src` of every script already in a document.
 *
 * @param {Document} doc The document.
 * @return {Set<string>} The sources.
 */
function scriptSrcs(doc) {
	return new Set(
		[...doc.querySelectorAll('script[src]')].map((script) =>
			script.getAttribute('src'),
		),
	)
}

/**
 * Add the scripts whose `src` `doc` does not have yet, in the order the server wrote them.
 *
 * @param {Document} parsed The parsed server page.
 * @param {Document} doc The page to add to.
 * @return {Array<Promise<Event>>} One promise per added script, settled once it loaded or failed.
 */
function addScripts(parsed, doc) {
	const srcs = scriptSrcs(doc)
	const nonce = doc.querySelector('script[nonce]')?.nonce || ''
	const loads = []
	for (const script of parsed.querySelectorAll('script[src]')) {
		const src = script.getAttribute('src')
		if (srcs.has(src)) {
			continue
		}
		srcs.add(src)
		const type = script.getAttribute('type')
		loads.push(appendScript(doc, { src, type, nonce }))
	}
	return loads
}

/**
 * The src of every script the page already has.
 *
 * @param {Document} doc The page.
 * @return {Set<string>} The srcs.
 */
function scriptSrcs(doc) {
	return new Set(
		[...doc.querySelectorAll('script[src]')].map((script) =>
			script.getAttribute('src'),
		),
	)
}

/**
 * Append one non-async script to the head and wait for it.
 *
 * @param {Document} doc The page to add to.
 * @param {{src: string, type: string|null, nonce: string}} script The address, the type when the server gave one, and the page's script nonce or ''.
 * @return {Promise<Event>} Settled once the script loaded or failed.
 */
function appendScript(doc, script) {
	const { src, type, nonce } = script
	const el = doc.createElement('script')
	if (type) {
		el.type = type
	}
	if (nonce) {
		el.nonce = nonce
	}
	el.async = false
	el.src = src
	const loaded = new Promise((resolve) => {
		el.addEventListener('load', resolve, { once: true })
		el.addEventListener('error', resolve, { once: true })
	})
	doc.head.appendChild(el)
	return loaded
}

/**
 * Fetch the files browser's surfaces once and add them to the page.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 * @param {function(): Promise<string>} [fetchPage] Returns the bare page's HTML.
 * @return {Promise<number>} The number of scripts added.
 */
export function loadFilesSurfaces(
	fetchPage = () =>
		axios
			.get(generateUrl('/apps/dossiq/files-surfaces'), {
				responseType: 'text',
			})
			.then((r) => r.data),
) {
	if (loading === null) {
		loading = fetchPage()
			.then((html) => addSurfaces(html))
			.catch(() => {
				loading = null
				return 0
			})
	}
	return loading
}

/**
 * Whether a route is an object's page: one of its records has a `:` parameter.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 * @param {object} route A vue-router route.
 * @return {boolean} True for an object's page.
 */
export function isObjectPage(route) {
	return (route?.matched || []).some((record) =>
		String(record.path || '').includes(':'),
	)
}

/**
 * Load the files browser's surfaces when a files browser asks for them, then tell the browsers.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 * @param {object} [options] Stand-ins, for tests.
 * @param {function(): Promise<number>} [options.load] The loader.
 * @param {{subscribe: function(string, function(object): void): void, emit: function(string, object=): void}} [options.bus] The event bus.
 * @return {void}
 */
export function installFilesSurfaces({
	load = loadFilesSurfaces,
	bus = { subscribe, emit },
} = {}) {
	bus.subscribe(SURFACES_NEEDED, () => {
		Promise.resolve(load()).then(() => bus.emit(SURFACES_LOADED))
	})
}

/**
 * Forget a finished load, for tests.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 * @return {void}
 */
export function resetFilesSurfaces() {
	loading = null
}
