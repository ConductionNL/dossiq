/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A related-label lookup shares its list read with the page's folder pane.
 *
 * The Cases page lists the case types twice: in its folder pane (nextcloud-vue
 * CnIndexPage, `folderSidebar.source: register`, dossiq/caseType) and for the
 * Case type column's labels (primeRelatedLabels). The library hands a read of
 * a register's rows that is still on its way to a second reader
 * (folderRowsInFlight / shareFolderRows), so whichever starts first, the other
 * takes its rows and the page sends one caseType read instead of two. Nothing
 * is kept once a read settles, so no stale names are shown.
 *
 * main.js hands the library in (installListSharing), so this module does not
 * load the library barrel itself. Older library releases lack the two helpers;
 * then every reader reads its own way, as before.
 *
 * @module services/sharedListRows
 * @spec openspec/specs/case-management/spec.md
 */

/** The library module main.js handed in; none until then. */
let library = {}

/**
 * Hand in the library module whose sharing helpers the lookups use.
 *
 * @spec openspec/specs/case-management/spec.md
 * @param {object} lib The two helpers, read member by member off the nextcloud-vue namespace.
 * @return {boolean} True when that release can share list reads.
 */
export function installListSharing(lib) {
	library = lib || {}
	return sharingOf(library) !== null
}

/**
 * The register and schema slugs a folder pane names for each related type
 * whose list a page also shows as a folder pane.
 *
 * @type {Object<string, Array<string>>}
 */
export const FOLDER_LISTS = { caseType: ['dossiq', 'caseType'] }

/**
 * The library's sharing helpers, or null on a release without them.
 *
 * @spec openspec/specs/case-management/spec.md
 * @param {object} lib The library module.
 * @return {{inFlight: (function(): boolean), share: (function(string, object): object)}|null} The helpers.
 */
export function sharingOf(lib = library) {
	return lib
		&& typeof lib.folderRowsInFlight === 'function'
		&& typeof lib.shareFolderRows === 'function'
		? { inFlight: lib.folderRowsInFlight, share: lib.shareFolderRows }
		: null
}

/**
 * Read the rows of a related type: take a folder pane's read of the same list
 * when one is on its way, else read through `read` and share that read while
 * it runs.
 *
 * @spec openspec/specs/case-management/spec.md
 * @param {string} type The registered object type.
 * @param {function(): Promise<Array>} read Reads the rows the caller's own way.
 * @return {Promise<Array>} The rows.
 */
export function readSharedListRows(type, read) {
	const list = FOLDER_LISTS[type]
	const sharing = list ? sharingOf() : null
	if (!sharing) {
		return Promise.resolve(read())
	}
	const onTheirWay = sharing.inFlight(list[0], list[1])
	if (onTheirWay) {
		return onTheirWay.then((rows) => (Array.isArray(rows) ? rows : read()))
	}
	const own = Promise.resolve(read())
	sharing.share(list[0], list[1], own)
	return own
}
