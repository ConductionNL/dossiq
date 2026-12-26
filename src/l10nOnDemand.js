/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * dossiq's translations, loaded when a script on another app's page needs
 * them. Util::addScript adds the app's whole catalogue (1.4 MB in Dutch)
 * with every script whose file name does not hold "l10n"; the small scripts
 * dossiq puts on other pages (the Dashboard registrar, the Mail-page entry)
 * are added under such a name and load the catalogue here, only when they
 * show dossiq text.
 *
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */

/**
 * The URL of the app's catalogue in the page's language, next to the given
 * script (`apps/<app>/l10n/<lang>.js`, with the script's `?v=` cache key), or
 * null when the page names no language.
 *
 * @param {HTMLScriptElement|{src: string}|null} script The script the catalogue sits next to.
 * @param {string} lang The page's language (`<html lang>`, `nl` or `de-DE`).
 * @return {string|null} The URL.
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
export function catalogueUrl(script, lang) {
	if (!script || !script.src || !lang) {
		return null
	}
	try {
		const own = new URL(script.src)
		const url = new URL(`../l10n/${lang.replace(/-/g, '_')}.js`, own)
		return versioned(url, own.searchParams.get('v'))
	} catch {
		return null
	}
}

/**
 * A loader of the app's catalogue for the given script: called, it loads the
 * catalogue once (unless the page already holds it) and settles when it is
 * in or failed; a catalogue that does not load leaves the texts in English.
 *
 * @param {string} appId The app.
 * @param {HTMLScriptElement|null} script The calling script (read `document.currentScript` while it runs).
 * @return {() => Promise<void>} The loader.
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
export function onDemandCatalogue(appId, script) {
	let loading = null
	return () => {
		if (loading === null) {
			loading = loadCatalogue(appId, script)
		}
		return loading
	}
}

/**
 * The URL with the script's `?v=` cache key, when it has one.
 *
 * @param {URL} url The catalogue URL.
 * @param {string|null} version The cache key.
 * @return {string} The URL.
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
function versioned(url, version) {
	if (version) {
		url.searchParams.set('v', version)
	}
	return url.toString()
}

/**
 * Load the catalogue once, unless the page already holds it or names no
 * language; settles when it is in or failed.
 *
 * @param {string} appId The app.
 * @param {HTMLScriptElement|null} script The calling script.
 * @return {Promise<void>} Settles when done.
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
function loadCatalogue(appId, script) {
	const src = catalogueUrl(script, pageLanguage())
	if (catalogueHeld(appId) || src === null) {
		return Promise.resolve()
	}
	return new Promise((resolve) => {
		const tag = catalogueTag(src, script)
		tag.onload = () => resolve()
		tag.onerror = () => resolve()
		document.head.appendChild(tag)
	})
}

/**
 * The page's language, '' when it names none or there is no page.
 *
 * @return {string} The language.
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
function pageLanguage() {
	if (typeof document === 'undefined') {
		return ''
	}
	return document.documentElement.getAttribute('lang') || ''
}

/**
 * Whether the page already holds the app's catalogue.
 *
 * @param {string} appId The app.
 * @return {boolean} True when it does.
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
function catalogueHeld(appId) {
	const registry =
		typeof window !== 'undefined' ? window._oc_l10n_registry_translations : null
	return Boolean(registry && registry[appId])
}

/**
 * The script tag that loads the catalogue, with the calling script's nonce.
 *
 * @param {string} src The catalogue URL.
 * @param {HTMLScriptElement|null} script The calling script.
 * @return {HTMLScriptElement} The tag.
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */
function catalogueTag(src, script) {
	const tag = document.createElement('script')
	tag.src = src
	if (script && script.nonce) {
		tag.nonce = script.nonce
	}
	return tag
}
