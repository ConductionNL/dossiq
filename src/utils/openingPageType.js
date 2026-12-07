// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The manifest page type of the page the app opens on: the route the
 * router resolves for the browser's address, looked up by its name (a
 * route's name is its page id). Null when no page matches (the catch-all)
 * or the address lies outside the router's base.
 *
 * @param {{resolve: Function, options?: {history?: {base?: string}}}} router The app router.
 * @param {{pages?: Array<{id: string, type?: string}>}} manifest The built manifest.
 * @param {{pathname: string, search?: string}} location The browser's address.
 * @return {string|null} The page type (`index`, `dashboard`, `detail`, ...), or null.
 *
 * @spec openspec/specs/performance-hardening/spec.md
 */
export function openingPageTypeOf(router, manifest, location) {
	try {
		const base = String(router?.options?.history?.base ?? '')
		const pathname = String(location?.pathname ?? '')
		if (base !== '' && !pathname.startsWith(base)) {
			return null
		}
		const path = pathname.slice(base.length) || '/'
		const route = router.resolve(path + (location?.search ?? ''))
		const name = route?.matched?.length ? route.name : null
		const page = name ? (manifest?.pages ?? []).find((p) => p.id === name) : null
		return page?.type ?? null
	} catch {
		return null
	}
}
