// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The manifest's `pages[]` turned into a vue-router table, and the guard that
 * enforces what those pages declare.
 *
 * Both halves live here rather than in `main.js` for one reason: a permission
 * check that nothing can test is a permission check nobody watched fail.
 * `main.js` runs `createApp`, installs Pinia and touches `window` on import,
 * so a unit test cannot reach the two functions below through it, and the
 * route half of the manifest's `permission` field went unenforced for as long
 * as it did partly because nothing was in a position to notice.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import { buildManifestRoutes } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { caseIdByReference } from '../services/caseByReference.js'
import { currentPermissions, permits } from './permissions.js'

/**
 * A redirect onto the case list in one of its saved views, carrying the query.
 *
 * An old list address deep-linked WITH a filter (`/queue?caseType=…`,
 * `/queue?title=…`) used to arrive on the view with the filter dropped, so the
 * link showed the whole view instead of the slice it named. The incoming
 * query is kept, and the view is the one the old address stood for.
 *
 * @param {string} savedView The view, such as `default:team-queue`.
 * @return {function(object): object} The redirect.
 * @spec openspec/specs/add-work-queue/spec.md
 */
export function viewOfCases(savedView) {
	return (to) => ({ name: 'Cases', query: { ...(to?.query ?? {}), savedView } })
}

/**
 * Addresses of retired pages, each sent on to the page that replaced it, so a
 * bookmark lands where the feature now lives instead of on the dashboard.
 *
 * @type {Array<{path: string, redirect?: (object|function(object): object), component?: object, beforeEnter?: function(): boolean}>}
 */
export const RETIRED_ROUTES = [
	{
		path: '/workflow-board',
		redirect: { name: 'Cases', query: { _view: 'board' } },
	},
	{
		path: '/map',
		redirect: { name: 'Cases', query: { _view: 'map' } },
	},
	// Lists that became views of the case list (Ruben, 19 October 2026).
	{
		path: '/my-work',
		redirect: viewOfCases('default:my-work'),
	},
	{
		path: '/queue',
		redirect: viewOfCases('default:team-queue'),
	},
	{
		path: '/privacy/requests',
		redirect: viewOfCases('default:data-subject-requests'),
	},
	{
		path: '/subsidies',
		redirect: viewOfCases('default:subsidies'),
	},
	// The sub-case pages; a sub-case is a case, listed on its parent's Related
	// tab. The hash opens that tab (CnTabsWidget reads the tab id from it).
	{
		path: '/cases/:id/deelzaken',
		redirect: (to) => ({
			name: 'CaseDetail',
			params: { id: to.params.id },
			hash: '#case-related-panel',
		}),
	},
	{
		path: '/cases/:parentId/deelzaken/:id',
		redirect: (to) => ({ name: 'CaseDetail', params: { id: to.params.id } }),
	},
	// Substitution admin lives only in the Substitution tab of the admin
	// settings (Ruben, 20 October 2026). That page is not one of the app's
	// routes, so the browser goes there instead of the router.
	{
		path: '/substitution-admin',
		component: { render: () => null },
		beforeEnter: () => {
			window.location.assign(substitutionAdminUrl())
			return false
		},
	},
	// Re-integration trajectories are cases of their case type (Ruben, 23
	// October 2026). An old link to one trajectory opens the case it moved to.
	...movedRecordRoutes(
		'/settings/re-integratietrajecten',
		'default:re-integration-pathways',
		'reIntegratieTraject',
	),
	// Pages renamed to say what they do (dq-abstract L7).
	{
		path: '/woo-reports',
		redirect: { name: 'DocumentReviewReports' },
	},
	// The catalogue's folders are entries under Advanced (Ruben, 23 October
	// 2026). A case type folder opens the case types on that folder; the
	// catalogue itself opens its main card, the object types.
	{
		path: '/settings/catalogue',
		redirect: (to) =>
			to.query?.category
				? { name: 'CaseTypes', query: to.query }
				: { name: 'ObjectTypes', query: to.query ?? {} },
	},
]

/**
 * The addresses of a list whose records moved onto cases: the list opens the
 * case list's view, and one record opens the case that carries its id as
 * `externalReference` (or that the record names in its `migratedTo`), or
 * the view when none does.
 *
 * @param {string} path         The retired list's address.
 * @param {string} savedView    The view of the case list that replaced it.
 * @param {string} sourceSchema The schema the moved records are kept in.
 * @return {Array<object>} The two route records.
 * @spec openspec/specs/dossiq-sociaal-domein-participatiewet/spec.md
 */
export function movedRecordRoutes(path, savedView, sourceSchema) {
	const view = { name: 'Cases', query: { savedView } }
	return [
		{ path, redirect: view },
		{
			path: `${path}/:id`,
			component: { render: () => null },
			beforeEnter: async (to) => {
				const caseId = await caseIdByReference(
					String(to.params.id || ''),
					sourceSchema,
				)
				return caseId ? { name: 'CaseDetail', params: { id: caseId } } : view
			},
		},
	]
}

/**
 * The Substitution tab of dossiq's admin settings.
 *
 * @return {string} The address.
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */
export function substitutionAdminUrl() {
	return generateUrl('/settings/admin/dossiq') + '?tab=substitution'
}

/**
 * The options every manifest route is built with: the component, and the
 * `decorate` hook that adds `props` and `meta.permission` (see
 * `routesFromManifest`). Shared with the routes of pages that arrive later, so
 * a page an administrator adds carries the same permission check.
 *
 * @param {object} component The component every manifest route renders.
 * @return {{component: object, decorate: function(object, object): object}} The options.
 * @spec openspec/changes/archive/2026-12-01-buildiq-pages-get-routes/specs/case-management/spec.md#requirement-a-page-added-in-buildiq-opens-in-dossiq
 */
export function manifestRouteOptions(component) {
	return {
		component,
		decorate: (page, record) => ({
			...record,
			props: String(record.path || '').includes(':'),
			meta: {
				...record.meta,
				permission: page.permission || '',
			},
		}),
	}
}

/**
 * Give the pages that arrive after boot a route: the pages an administrator
 * adds in buildiq edit mode come with the saved edits, which land after the
 * router was built from the bundled manifest.
 *
 * Once the edits have landed the router gets the routes of every page it
 * lacks, and a navigation that matched only the catch-all in the meantime (a
 * hard load of such a page) waits for that and then opens the page. Each later
 * change of the pages (a Save in edit mode) adds its new pages too.
 *
 * The two helpers come from nextcloud-vue and are passed in; with a library
 * that predates them nothing is added, and the app keeps the routes of its
 * bundled pages.
 *
 * @param {object} router The app's router.
 * @param {function(): object} manifest Reads the manifest as it is now.
 * @param {Promise<unknown>} landed Settles once the saved edits are applied.
 * @param {object} options The route options (`manifestRouteOptions`).
 * @param {{syncManifestRoutes?: function(object, object, object): Array<string>, holdUnmatchedNavigation?: function(object, Promise<unknown>): function(): void}} lib The library helpers.
 * @return {function(): Array<string>|null} Adds the routes of the pages there are now, or null without the helpers.
 * @spec openspec/changes/archive/2026-12-01-buildiq-pages-get-routes/specs/case-management/spec.md#requirement-a-page-added-in-buildiq-opens-in-dossiq
 */
export function followManifestPages(router, manifest, landed, options, lib) {
	const sync = lib?.syncManifestRoutes
	if (typeof sync !== 'function') {
		return null
	}
	const syncNow = () => sync(router, manifest(), options)
	const ready = Promise.resolve(landed)
		.catch(() => null)
		.then(syncNow)
	if (typeof lib.holdUnmatchedNavigation === 'function') {
		lib.holdUnmatchedNavigation(router, ready)
	}
	return syncNow
}

/**
 * Build the vue-router config from the manifest.
 *
 * The records come from the library's `buildManifestRoutes()`, not from a
 * `pages.map()` of our own. That matters for more than tidiness: an index page
 * declaring `splitView` needs a SECOND address, `/<route>/split/:id`, mounting
 * the same page so the list never unmounts and never loses its scroll
 * position. A hand-written table emits one record per page and can never
 * produce it, so the split view would open nothing and the console would say
 * so only in a warning nobody reads.
 *
 * Two things the library cannot know are added here through its `decorate`
 * hook, which is exactly what the hook is for:
 *
 * - `meta.permission`, the page's declared permission, which `permissionGuard`
 *   reads. The v2 schema calls that field "the permission identifier required
 *   to ACCESS this page", and dropping it is how `/settings/integrations` came
 *   to render in full to any account that typed the URL. It travels onto the
 *   split record too, because a split address is the same page.
 * - `props: true` for a path that declares a `:` parameter, so the underlying
 *   detail or custom component receives the route param.
 *
 * The catch-all redirect is ours as well, and so are the redirects for retired
 * pages: `buildManifestRoutes()` returns the manifest's pages and nothing else.
 *
 * @param {object} manifest  The built manifest (with `pages[]`).
 * @param {object} component The component every manifest route renders.
 *
 * @return {Array<object>} vue-router route records.
 * @spec openspec/changes/archive/2026-11-28-case-page-and-list-as-a-place/specs/case-management/spec.md
 */
export function routesFromManifest(manifest, component) {
	const routes = buildManifestRoutes(manifest, manifestRouteOptions(component))
	routes.push(...RETIRED_ROUTES)
	// Catch-all redirect to dashboard, preserving prior router behaviour.
	// vue-router 4 syntax: the bare '*' catch-all became a named param matcher.
	routes.push({ path: '/:pathMatch(.*)*', redirect: '/' })
	return routes
}

/**
 * The other half of the manifest's `permission` field.
 *
 * `CnAppNav` filters the MENU entry. Nothing filtered the ROUTE — not this app,
 * and not `@conduction/nextcloud-vue`, which never sees the router because the
 * app builds it. So every page marked admin-only was one typed URL away from
 * anyone holding an account.
 *
 * A redirect rather than an error page: the entry is already absent from the
 * navigation, so the only ways here are a hand-typed URL and a link that
 * outlived somebody's group membership. Both want the dashboard, which is also
 * where the catch-all sends an unmatched path.
 *
 * READ IT FOR WHAT IT IS. This stops the PAGE, not the data behind it. The
 * rows come from OpenRegister's object API, which answers any authenticated
 * account and is narrowed by a schema `authorization` block, not by anything
 * in this bundle.
 *
 * @param {object} to The route being entered.
 *
 * @return {boolean|object} True to allow, or the redirect target.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function permissionGuard(to) {
	if (permits(to?.meta?.permission, currentPermissions())) {
		return true
	}
	return { path: '/' }
}
