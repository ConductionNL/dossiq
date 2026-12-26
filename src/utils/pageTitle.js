// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The browser tab title of a dossiq page.
 *
 * Nextcloud renders the tab title once, server side, as "<app> - <instance>",
 * so every dossiq page read "Dossiq - Conduction Nextcloud" whatever was on
 * screen. A person with five dossiq tabs open could not tell them apart, and
 * a screen reader announced the same title on every route change. Nextcloud's
 * own apps put the page in front of that title ("Recent - Files - Nextcloud"),
 * and so does this: the page name, then the title the server rendered.
 *
 * The page name is the manifest page's `title`, translated. A route that names
 * no page (the catch-all redirect, a page without a title) keeps the server's
 * title as it is, rather than inventing a name.
 *
 * @spec openspec/specs/page-titles/spec.md
 */

/** What separates the page name from the rest, as Nextcloud's apps write it. */
export const TITLE_SEPARATOR = ' - '

/**
 * The manifest page a route renders.
 *
 * @param {object} manifest The built manifest (with `pages[]`).
 * @param {object} route    A vue-router route (`meta.cnPageId`, `name`).
 * @return {object|null} The page, or null when the route names none.
 * @spec openspec/specs/page-titles/spec.md
 */
export function pageForRoute(manifest, route) {
	const id = routePageId(route)
	if (id === '') {
		return null
	}
	return manifestPages(manifest).find((page) => page?.id === id) || null
}

/**
 * The page id a route names: its `meta.cnPageId`, else its name.
 *
 * @param {object|null} route A vue-router route.
 * @return {string} The id, or the empty string.
 */
function routePageId(route) {
	return route?.meta?.cnPageId || route?.name || ''
}

/**
 * The manifest's pages, none when it carries no list.
 *
 * @param {object|null} manifest The built manifest.
 * @return {Array<object>} The pages.
 */
function manifestPages(manifest) {
	return Array.isArray(manifest?.pages) ? manifest.pages : []
}

/**
 * The menu entry that opened a filtered case list.
 *
 * A "My case types" menu entry (backend `/api/manifest` delta) opens the Cases
 * page with `?caseType=<id>` and carries the case type's title as its label.
 * That label is the only name for the case type the route knows.
 *
 * @param {Array<object>} menu   The menu, entries may hold `children[]`.
 * @param {string}        pageId The page the route renders.
 * @param {string}        caseType The case type id in the query.
 * @return {object|null} The entry, or null when no entry opens that filter.
 * @spec openspec/specs/page-titles/spec.md
 */
export function menuEntryForCaseType(menu, pageId, caseType) {
	for (const entry of Array.isArray(menu) ? menu : []) {
		const found = opensCaseType(entry, { pageId, caseType })
			? entry
			: menuEntryForCaseType(entry?.children, pageId, caseType)
		if (found) {
			return found
		}
	}
	return null
}

/**
 * Whether a menu entry opens the given page narrowed to the given case type.
 *
 * @param {object} entry    The menu entry.
 * @param {{pageId: string, caseType: string}} target The page id and the case type id.
 * @return {boolean} True when the entry opens that list.
 * @spec openspec/specs/page-titles/spec.md
 */
function opensCaseType(entry, target) {
	const { pageId, caseType } = target
	return (
		entry?.route === pageId && String(entry?.query?.caseType ?? '') === caseType
	)
}

/**
 * A value as trimmed text, '' for anything that is not text.
 *
 * @param {unknown} value The value.
 * @return {string} The text.
 */
function textOf(value) {
	return typeof value === 'string' ? value.trim() : ''
}

/** The name of a list narrowed to a case type the menu does not name. */
export const FILTERED_CASES_TITLE = 'Cases of one case type'

/**
 * The name of a list narrowed to one case type: the label of the menu entry
 * that opens it, else the plain "narrowed" name.
 *
 * @param {Array<object>} menu The current menu.
 * @param {{pageId: string, caseType: string}} target The page id and the case type id.
 * @return {string} The untranslated name.
 * @spec openspec/specs/page-titles/spec.md
 */
function caseTypeName(menu, target) {
	return (
		textOf(menuEntryForCaseType(menu, target.pageId, target.caseType)?.label)
		|| FILTERED_CASES_TITLE
	)
}

/**
 * The name of the page, or of the case type a list is narrowed to.
 *
 * @param {object} page  The manifest page.
 * @param {object} route The route being shown.
 * @param {Array<object>} menu The current menu.
 * @param {(label: string) => string} translate Translates a label.
 * @return {string} The name, or an empty string.
 * @spec openspec/specs/page-titles/spec.md
 */
function nameFor(page, route, menu, translate) {
	const raw = textOf(page?.title)
	if (raw === '') {
		return ''
	}
	const caseType = String(route?.query?.caseType ?? '').trim()
	const name =
		caseType === '' ? raw : caseTypeName(menu, { pageId: page.id, caseType })
	return String(translate(name) || name).trim()
}

/**
 * The tab title for one route.
 *
 * A list narrowed to one case type (`?caseType=<id>`) is named after that case
 * type ("Woo-verzoek - Dossiq - Nextcloud"), the way the menu entry that opened
 * it reads, not after the unfiltered page ("All cases"). When no menu entry
 * names the case type the tab says the list is narrowed, rather than claiming
 * it shows every case.
 *
 * @param {object}   manifest  The built manifest.
 * @param {object}   route     The route being shown.
 * @param {string}   baseTitle The title the server rendered ("Dossiq - Nextcloud").
 * @param {(label: string) => string} translate Translates a manifest label.
 * @param {Array<object>} menu The current menu (with the backend delta), defaults to the manifest's.
 * @return {string} "<page> - <baseTitle>", or `baseTitle` when the route names no page.
 * @spec openspec/specs/page-titles/spec.md
 * @spec openspec/specs/page-titles/spec.md
 */
export function pageTitleFor(
	manifest,
	route,
	baseTitle,
	translate = (s) => s,
	menu = manifest?.menu,
) {
	const page = pageForRoute(manifest, route)
	const name = nameFor(page, route, menu, translate)
	if (name === '' || baseTitle === '') {
		return name || baseTitle
	}
	return `${name}${TITLE_SEPARATOR}${baseTitle}`
}

/**
 * Name a list narrowed to one case type in the tab title.
 *
 * The library's CnPageRenderer names every page itself ("Cases - Dossiq - …",
 * nextcloud-vue utils/documentTitle.js). It reads the title it builds on from
 * `document.title` when it is created, so a page name written here before
 * that moment became part of its base and the tab read "Cases - Cases - …".
 * This therefore leaves the page title to the library and writes only what
 * the library cannot know: the name of a `?caseType=` list. It writes after
 * the render that follows a route change, so the library has its base and
 * has written its own title first. When the person leaves such a list for a
 * page the library names the same as before (the plain case list), the
 * filtered name written here is put back to the plain one.
 *
 * The server's title is read ONCE, at install, before the first route renders.
 * The "My case types" menu entries arrive with the backend delta, after the
 * first route has rendered, so the returned function re-titles the current
 * route; main.js calls it when the menu changes.
 *
 * @param {object}   router   The vue-router instance.
 * @param {object}   manifest The built manifest.
 * @param {object}   options  What the titles are made with.
 * @param {(label: string) => string} options.translate Translates a manifest label.
 * @param {object}   [options.doc] The document (injectable for tests).
 * @param {() => Array<object>} [options.currentMenu] Reads the current menu.
 * @param {(write: () => void) => void} [options.later] Runs a write after the render.
 * @return {() => void} Re-titles the current route.
 * @spec openspec/specs/page-titles/spec.md
 */
export function installPageTitles(router, manifest, options) {
	const {
		translate,
		doc = document,
		currentMenu = () => manifest?.menu,
		later = (write) => setTimeout(write, 0),
	} = options
	const baseTitle = String(doc?.title || '')
	let written = ''
	const apply = (to) => {
		if (!ownsTitle(to, written !== '' && doc.title === written)) {
			written = ''
			return
		}
		const title = pageTitleFor(manifest, to, baseTitle, translate, currentMenu())
		doc.title = title
		written = isFiltered(to) ? title : ''
	}
	router.afterEach((to) => later(() => apply(to)))
	keepFilteredName(doc, () => {
		if (written !== '' && doc.title !== written) {
			apply(router.currentRoute?.value)
		}
	})
	return () => apply(router.currentRoute?.value)
}

/**
 * Whether a route is a list narrowed to one case type.
 *
 * @param {object|null} route A vue-router route.
 * @return {boolean} True for a `?caseType=` route.
 */
function isFiltered(route) {
	return String(route?.query?.caseType ?? '').trim() !== ''
}

/**
 * Whether dossiq writes the title for this route: a filtered list, or the
 * route after one while the tab still shows the filtered name dossiq wrote.
 *
 * @param {object|null} route        The route.
 * @param {boolean}     showsOwnName The tab shows the filtered name dossiq wrote.
 * @return {boolean} True when dossiq writes.
 */
function ownsTitle(route, showsOwnName) {
	return isFiltered(route) || showsOwnName
}

/**
 * Call back when something else writes the tab title.
 *
 * The library writes its own page title again whenever its title parts are
 * recomputed (the manifest delta merging, the page resolving late), which can
 * land after the write for a filtered list. Observing the `<title>` element
 * puts the filtered name back. Without a DOM (tests) nothing is observed.
 *
 * @param {object}     doc      The document.
 * @param {() => void} onChange Called after each change of the title.
 * @return {void}
 */
function keepFilteredName(doc, onChange) {
	const node = doc?.querySelector?.('title')
	if (!node || typeof MutationObserver === 'undefined') {
		return
	}
	new MutationObserver(onChange).observe(node, {
		childList: true,
		characterData: true,
		subtree: true,
	})
}
