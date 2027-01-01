// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import * as ncVue from '@conduction/nextcloud-vue'
import {
	buildManifest,
	CnDashboardPage,
	CnIndexPage,
	CnPageRenderer,
	createLeanWebHistory,
	defaultPageTypes,
	fieldInspectionIntegration,
	getSharedRegistry,
	registerBuiltinDashboardWidgets,
	registerIcons,
	registerIntegration,
	registerTranslations,
	useAppManifest,
} from '@conduction/nextcloud-vue'
// @vue/compat REMOVED (ADR-066 task 6.1): lib + dossiq source are compat-
// construct-free (v-model, no .sync/$set/filters/Vue.extend) — pure Vue 3.
import { getCapabilities } from '@nextcloud/capabilities'
import { loadState } from '@nextcloud/initial-state'
import {
	loadTranslations,
	translatePlural as n,
	translate as t,
} from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { computed, createApp, h, markRaw, shallowRef, watch } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import cellWidgets from './cellWidgets.js'
import { servedLayoutDetailPage } from './components/case/ServedLayoutDetailPage.js'
import appIcons from './icons.js'
import { registerContractLinksLeaf } from './integrations/contractLinks.js'
import logger from './logger.js'
import bundledManifest from './manifest.json'
import menuLayoutFull from './menu-layout.json'
import menuLayoutSimple from './menu-layout.simple.json'
import pinia from './pinia.js'
import registry from './registry.js'
import { installCaseLiveUpdates } from './services/caseLiveUpdates.js'
import { installFilesSurfaces } from './services/filesSurfaces.js'
import formatters from './services/formatters.js'
import mapFormatters from './services/mapFormatters.js'
import {
	installMyTeamNameSource,
	installMyTeamSource,
} from './services/myTeamSource.js'
import {
	applyOverrides,
	editBase,
	loadPersistedOverrides,
	persistOverrides,
} from './services/persistedOverrides.js'
import { installRelatedLabelPrime } from './services/relatedLabelPrime.js'
import { installListSharing } from './services/sharedListRows.js'
import { useObjectStore } from './store/modules/object.js'
import { storesReady } from './store/store.js'
import { withConfigLabels } from './utils/configLabels.js'
import { withConfiguredLenses } from './utils/configLenses.js'
import { DOSSIQ_FIELD_INSPECTION_CONFIG } from './utils/fieldInspectionConfig.js'
import {
	followManifestPages,
	manifestRouteOptions,
	permissionGuard,
	routesFromManifest,
} from './utils/manifestRoutes.js'
import { findCaseTypesByIdentifier, installNewCaseDeepLink } from './utils/newCaseDeepLink.js'
import { installPageTitles } from './utils/pageTitle.js'
import { currentPermissions } from './utils/permissions.js'
import { routerBase } from './utils/routerBase.js'
import {
	buildProfiledManifest,
	OVERLAY_SETTING,
	resolveStructureProfile,
	STRUCTURE_FULL,
	STRUCTURE_SETTING,
	withProfileOverlay,
} from './utils/structureProfile.js'
import {
	translateBannerCopy,
	translateFieldOverrideLabels,
	translateLensLabels,
} from './utils/translateLensLabels.js'
// Must stay first: sets __webpack_public_path__ before any dynamic import()
// (map/Leaflet, manifest validator) triggers lazy-chunk loading.
import { whenLibraryTranslated } from './utils/whenLibraryTranslated.js'

import './publicPath.js'
// Library CSS is not imported here: the build copies it to css/nextcloud-vue.css
// and each page that loads the -shared-nc-vue chunk links it, so the browser
// keeps it parsed between loads instead of the bundle inserting ~1.1 MB of text.
// Global (unscoped) app styles
import './assets/app.css'

// ADR-049: the app-specific `audit-trail` catalog override (AuditTrailWidget)
// was removed — the manifest `audit-trail` widget key now resolves to the
// library built-in CnAuditTrailWidget (self-registered into the shared
// dashboard-widget catalog with surfaces:['detail-page'], and present in
// BUILT_IN_WIDGETS for the slot CnWidgetGrid path). The built-in reads the
// detail object context the same way, so detail-page audit trails are unchanged.

// Vue 3 (ADR-066): global t/n now install via app.config.globalProperties
// after createApp (below), not Vue.mixin. pinia + router install via app.use.

// Register library-side icon set + lib translations once at bootstrap.
registerIcons(appIcons)

// The built-in dashboard widget catalog (`stat`, `delta`, `gauge`, `countdown`,
// `object-table`, ...) registers itself when its module runs, and nothing in
// this bundle runs it: nc-vue's barrel is tree-shaken out (its `sideEffects`
// list only names CSS) and the one remaining importer is the LAZY detail-page
// chunk. On a fresh load of the dashboard the five `stat` tiles therefore
// rendered "Widget not available" while `chart` (a template branch) and
// `object-table` (a BUILT_IN_WIDGETS fallback) worked, and every tile came back
// once any detail page had been visited. Register the catalog explicitly, the
// way doriath and hermiq do, before the first page renders.
registerBuiltinDashboardWidgets()

// With the app id, a library that reads its strings from dossiq's own
// l10n/<lang>.js (or fetches only the reader's catalogue) can do so; the
// mount below waits for a returned promise, because t() is not reactive.
let libraryTranslationsReady = null
try {
	libraryTranslationsReady = registerTranslations({ appId: 'dossiq' })
} catch (e) {
	// Non-fatal, lib translations fall back to English source.
	logger.warn('registerTranslations failed; falling back to English', { error: e })
}

// Fire-and-forget translation load. Some Nextcloud installs (including
// this repo's standard dev container) only allow the JS/CSS allowlist
// through Apache and rewrite everything else to index.php — there's no
// route for /custom_apps/<app>/l10n/<locale>.json so the request 404s.
// `loadTranslations` rejects on 404, so wrapping the Vue mount inside
// its callback meant boot silently failed when translations couldn't
// load. Strings just fall back to their English source on miss; boot
// MUST not depend on this resolving.
/**
 *
 */
function tryLoadTranslations() {
	try {
		const result = loadTranslations('dossiq')
		if (result && typeof result.then === 'function') {
			result.then(
				() => {},
				() => {},
			)
		}
	} catch {
		// no-op
	}
}

// Surface the generic `field-inspection` OpenRegister integration leaf with
// dossiq's own offline schema mapping. The leaf (a nc-vue builtin, registered
// live by OpenRegister's `integration-global` bundle) owns the offline planning
// list, checklist completion, mutation queue and reconnect-replay; dossiq only
// supplies its `offlineConfig` so the generic core points at dossiq's schemas.
//
// OpenRegister's global init script runs on every page BEFORE this bundle, so
// its `registerBuiltinIntegrations()` (which checks `has()` and skips rather
// than throwing) has already registered `field-inspection` with its generic
// defaults by the time this line runs. Registering the AD-13 way — a plain
// `registerIntegration()` call — would collide with that existing entry and
// `register()` throws synchronously in dev, aborting this whole script before
// the app ever mounts. Unregister the generic entry first so dossiq's mapping
// always wins regardless of bootstrap order. The mapping mirrors
// `DailySyncService` for the planning (fieldInspection, filtered by
// inspectorRef + scheduledAt). Templates and results follow
// inspection-checklists-onto-task 4.2b: the leaf reads the one template schema
// (`inspectionChecklistTemplate`, items inside ordered sections) and replays a
// finished checklist as ONE POST to dossiq's own result endpoint, which stores
// it as a completed inspection task after the photo and required gates. It no
// longer writes `checklistResult` objects.
//
// @spec openspec/specs/mobiel-inspectie-offline/spec.md#requirement-offline-daily-planning-synchronization
// @spec openspec/changes/inspection-checklists-onto-task/tasks.md
const sharedIntegrationRegistry = getSharedRegistry()
if (sharedIntegrationRegistry.has('field-inspection')) {
	sharedIntegrationRegistry.unregister('field-inspection')
}
registerIntegration({
	...fieldInspectionIntegration,
	offlineConfig: DOSSIQ_FIELD_INSPECTION_CONFIG,
})

// The case page's "Open in Jira / GitHub" rows, read from integriq's contracts.
// @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
registerContractLinksLeaf(registerIntegration)

// Apply ADR-037 manifest fragments before routes/app consume the manifest.
// `require.context` is a WEBPACK build-time API, not CommonJS `require`: the
// bundler rewrites this call at compile time and no `require` exists at
// runtime. eslint's browser globals therefore report `no-undef` correctly —
// the code is right and the linter is right. Scoped to this one identifier so
// a genuinely undefined name elsewhere in the file still fails.
/* global require */
const fragmentCtx = require.context('./manifest.d/', false, /\.json$/)
const fragments = fragmentCtx
	.keys()
	.sort()
	.map((key) => fragmentCtx(key))
// markRaw: the manifest's ~130KB pages/menu/widget tree never needs
// per-property reactivity — only the top-level ref reassignment (below)
// needs to be tracked to re-render the nav after the backend delta lands.
// Without this, Vue 2 walks the entire nested structure with
// Object.defineProperty getters/setters on every app boot.
// `runtime` is the context a `visibleIf` dot-path predicate resolves against
// (`{ "user.isAdmin": true }` on a nav card, say). The schema describes it as
// backend-injected, and dossiq fills it here instead, for two reasons. The
// answer is already on the page: `currentPermissions()` is the one source the
// nav filter and the router guard both read, so a second read over HTTP could
// only disagree with them. And `passesContextPredicates` hides an entry
// whenever runtime is absent, so a value that arrives after the first render
// makes the card blink in rather than appear.
//
// ON THE BUNDLED MANIFEST, deliberately, not on the `/api/manifest` response:
// a merge that fails validation is discarded whole, and an admin-gated link
// that disappears when some unrelated part of the delta is malformed is the
// kind of failure nobody reports because it looks like "not allowed".
//
// THE STRUCTURE PROFILE picks the layout file. The page controller provides
// `menu_structure` as initial state: `simple` (the default) or `full` (the
// navigation and pages as they were). Both are built from the same manifest
// and the same fragments, so every page stays routable in either. See
// `utils/structureProfile.js` for what a profile file may hold.
const structureProfile = resolveStructureProfile(
	loadState('dossiq', STRUCTURE_SETTING, ''),
)
// The instance's overlay (app config `menu_overlay`, often written by an
// example set) applies over the profile it picked: its own captions, entries
// and page narrowing, without a code change.
const menuLayout = withProfileOverlay(
	structureProfile === STRUCTURE_FULL ? menuLayoutFull : menuLayoutSimple,
	loadState('dossiq', OVERLAY_SETTING, null),
)
// The simple profile's brand block names the instance through its theming
// capabilities (`@theming.name`, `@theming.emblem|@theming.logo`), so the
// navigation shows the municipality the instance belongs to without the app
// naming one. The emblem is what thematiq exposes for the active set
// (`nldesign.logos.emblem`, the shield of the workplace boards); without one
// the wordmark from Nextcloud's theming stands in.
/**
 * The theming values the simple profile's nav placeholders read.
 *
 * @param {object|null} capabilities `getCapabilities()`.
 * @return {object} Nextcloud's theming block, `staffAppName`, and `emblem` from thematiq's
 *   `nldesign.logos.emblem`, or '' when the set ships none.
 *
 * @spec openspec/specs/nav-dedup-and-grouping/spec.md#REQ-PNDG-008
 */
function navTheming(capabilities) {
	const theming = capabilities?.theming ?? {}
	const emblem = capabilities?.nldesign?.logos?.emblem
	return {
		...theming,
		emblem: typeof emblem === 'string' ? emblem : '',
		// The name staff know the app by (admin setting `staff_app_name`).
		staffAppName: String(loadState('dossiq', 'staff_app_name', '') || ''),
	}
}

const profiledManifest = {
	...buildProfiledManifest(buildManifest, bundledManifest, fragments, menuLayout, {
		theming: navTheming(getCapabilities()),
	}),
	runtime: {
		user: { isAdmin: currentPermissions().includes('admin') },
		// Which Woo review reports the page controller offers this user
		// (woo-review-reports): the menu entry's `visibleIf` reads it.
		woo: {
			throughputReader:
				loadState('dossiq', 'woo_reports', {}).throughput === true,
			reportsOffered:
				loadState('dossiq', 'woo_reports', {}).throughput === true
				|| loadState('dossiq', 'woo_reports', {}).parties === true,
		},
	},
}
// The app config the pages resolve `@config.<key>` against (DashboardController
// provides it): the contacts and organisations lists open on the municipality's
// city. A lens whose setting is empty is left out (utils/configLenses.js).
const appConfig = loadState('dossiq', 'config', {})
const builtManifest = markRaw(
	translateFieldOverrideLabels(
		translateBannerCopy(
			translateLensLabels(
				withConfigLabels(
					withConfiguredLenses(profiledManifest, appConfig),
					appConfig,
				),
				(label) => t('dossiq', label),
			),
			(label) => t('dossiq', label),
		),
		(label) => t('dossiq', label),
	),
)

// Case-type navigation now lives on the Cases index page itself: a folder
// sidebar (config.folderSidebar) lists the live `caseType` objects and filters
// cases by `caseType` on select, rather than the per-case-type menu children
// the backend ManifestController used to inject. `useAppManifest` still
// returns a REACTIVE ref (the render function reads `resolvedManifest.value`).
//
// `mergeStrategy: 'delta'` IS REQUIRED, and it was missing. Both
// `appinfo/routes.php` and ManifestController's own docblock name this exact
// call shape, and without it `useAppManifest` falls back to a plain deep
// merge, where an array REPLACES rather than merges by id. `/api/manifest`
// answers `{"menu": []}` on four of its five paths, so the merge substituted
// an EMPTY menu for all 32 entries, and the fifth path replaced them with one
// group. Nothing reported it: the response is a 200, the merged manifest
// still validates (`menu` has no `minItems`), and a navigation that renders
// nothing looks exactly like one that has not loaded yet. In delta mode the
// same responses merge BY KEY, so an empty list changes nothing.
const { manifest: resolvedManifest } = useAppManifest('dossiq', builtManifest, {
	mergeStrategy: 'delta',
})

// The page edits an administrator saves in buildiq edit mode (ADR-041,
// dashboard-layout-is-the-administrators task 6): one shared delta in
// buildiq's app-override store, applied over the resolved manifest for every
// user. Not awaited before the mount (speed rule): the pages re-render when it
// lands, like the `/api/manifest` delta above. Saving writes the delta
// against a pristine copy of the built manifest (the editor edits the shown
// one in place), so earlier edits are kept.
const savedEdits = shallowRef(null)
const pristineManifest = editBase(builtManifest)
const savedEditsLanded = loadPersistedOverrides().then((delta) => {
	savedEdits.value = delta
})
const editedManifest = computed(() =>
	applyOverrides(resolvedManifest.value, savedEdits.value),
)

/**
 * CnAppRoot's persistManifestDelta: store an edit, then show the stored state.
 *
 * @param {object} edit The editor's delta since Edit page.
 * @return {Promise<void>}
 */
async function persistManifestDelta(edit) {
	savedEdits.value = await persistOverrides(
		pristineManifest ?? builtManifest,
		savedEdits.value,
		edit,
	)
}

// Shallow-clone CnPageRenderer because the lib's barrel exports are
// non-extensible (webpack ESM module records). Vue 2's `Vue.extend()`
// adds an internal `_Ctor` cache to the component definition; mutating
// a non-extensible export throws "Cannot add property _Ctor, object is
// not extensible". Cloning gives Vue Router an extensible
// component-options object without altering the lib's internals.
const RoutePageRenderer = { ...CnPageRenderer }

// Routes are built from the built manifest. The pages an administrator adds in
// buildiq edit mode arrive with the saved edits, after this; they get their
// routes from `followManifestPages` below.
//
// The base comes from the DOCUMENT'S OWN PATH, not from generateUrl().
// Nextcloud serves this app under both `/index.php/apps/dossiq/...` and
// `/apps/dossiq/...`, while generateUrl() returns only the form the
// instance's front-controller config prefers. A hard load of the other form
// then fell outside the router base, matched only the catch-all below, and
// was redirected to the dashboard — a deep link to a case answered 200 from
// the server and landed on `/apps/dossiq/` client-side, with only sidebar
// navigation ever reaching the detail page. See routerBase() for the rule.
// Lean history: leaving a page saves the scroll without a forced restyle (nc-vue#2453).
const router = createRouter({
	history: createLeanWebHistory(
		createWebHistory,
		routerBase(window.location.pathname, generateUrl('/apps/dossiq')),
	),
	routes: routesFromManifest(builtManifest, RoutePageRenderer),
})

// Pages added in buildiq get their routes once the saved edits land, and a
// hard load of one waits for that instead of falling to the catch-all.
const addPageRoutes = followManifestPages(
	router,
	() => editedManifest.value,
	savedEditsLanded,
	manifestRouteOptions(RoutePageRenderer),
	// Only the two hooks it feature-detects: passing the whole namespace makes
	// webpack keep every library export (the manifest validator, every
	// component) in the chunk every page loads.
	{
		syncManifestRoutes: ncVue.syncManifestRoutes,
		holdUnmatchedNavigation: ncVue.holdUnmatchedNavigation,
	},
)
if (addPageRoutes) {
	watch(() => editedManifest.value?.pages, addPageRoutes)
}

// The route half of the manifest's `permission` field. See
// `utils/manifestRoutes.js#permissionGuard` for what it enforces, why it
// redirects rather than errors, and what it deliberately does NOT close.
router.beforeEach(permissionGuard)

// `/cases?new=1` opens the New case dialog (REQ-FCF-013). The client holds no create
// right to read: OpenRegister refuses a create the reader may not make, at save.
installNewCaseDeepLink(router, { mayCreate: () => true, findCaseTypes: findCaseTypesByIdentifier })

// The browser tab names the page ("Cases - Dossiq - Nextcloud"), the way
// Nextcloud's own apps do, instead of the same server-rendered title on every
// route. See `utils/pageTitle.js`.
// A list narrowed to one case type (a "My case types" entry, `?caseType=`) is
// named after that case type. Those entries come with the backend delta, which
// lands after the first route, so the title follows the resolved menu.
const retitlePage = installPageTitles(router, builtManifest, {
	translate: (label) => t('dossiq', label),
	currentMenu: () => editedManifest.value?.menu,
})
watch(() => editedManifest.value?.menu, retitlePage)

// The case page subscribes to the case it is showing (gap register row 2.20).
// It is wired here rather than in a component because `#CaseDetail` is rendered
// by the library's CnPageRenderer and has no dossiq component in its tree; the
// route is also the only thing whose lifetime actually matches "this case is on
// screen". See src/services/caseLiveUpdates.js for what an event does, and for
// the one thing it deliberately does not cover.
installCaseLiveUpdates(router, () => useObjectStore())
// The files browser's actions load when a files browser is on the page. See `services/filesSurfaces.js`.
installFilesSurfaces()
// The case type labels share their read with the Cases folder pane. See `services/sharedListRows.js`.
installListSharing({
	folderRowsInFlight: ncVue.folderRowsInFlight,
	shareFolderRows: ncVue.shareFolderRows,
})
// The case list's type and status labels load beside the list. See `services/relatedLabelPrime.js`.
installRelatedLabelPrime(router, storesReady)
// The team the team queue opens on (@myTeam). Read through the namespace so
// a library without the hook does not stop the app from starting.
installMyTeamSource(ncVue.registerMyTeamSource)
installMyTeamNameSource(ncVue.registerMyTeamNameSource)

tryLoadTranslations()

// Pass shallow copies of the registry maps to CnAppRoot. The lib exports
// `defaultPageTypes` as a frozen module object in some bundle shapes — Vue 2's `Vue.extend()` mutates component
// definitions to attach an internal `_Ctor` cache, which throws
// "Cannot add property _Ctor, object is not extensible" against a frozen
// source map. Cloning here yields extensible objects without changing
// the values the lib resolves at render time.
// The list and dashboard page types render in the first pass: lazy, their
// chunk evaluates only after core's DOMContentLoaded handlers, so the page
// header (the first useful content) painted a frame or more later.
// The detail page type hears the layout buildiq serves for the record where a
// page declares `servedLayout`, and passes every other detail page through
// unchanged (competitor-parity-2026-09 15.2).
const pageTypesProp = {
	...defaultPageTypes,
	index: CnIndexPage,
	dashboard: CnDashboardPage,
	detail: servedLayoutDetailPage(defaultPageTypes.detail),
}
const registryProp = { ...registry }
const mapFormattersProp = { ...mapFormatters }
const formattersProp = { ...formatters }
const cellWidgetsProp = { ...cellWidgets }

const app = createApp({
	// This root uses a native Vue-3 render() (h from 'vue'). @vue/compat would
	// otherwise treat ANY `render` option as the deprecated Vue-2 RENDER_FUNCTION
	// API and wrap it, which nulls `currentRenderingInstance` for the whole
	// subtree — breaking renderSlot/resolveComponent in CnAppRoot (ADR-066).
	compatConfig: { RENDER_FUNCTION: false },
	// Expose the reactive manifest ref through setup() so the root render tracks
	// it as a reactive dependency: when useAppManifest resolves the backend
	// `/api/manifest` delta and reassigns `manifest.value`, the root re-renders
	// and re-passes the merged manifest to App (→ CnAppRoot → CnAppNav), so the
	// dynamic per-case-type children appear without a reload. A plain arrow
	// render reading `resolvedManifest.value` does NOT establish this tracking
	// reliably; a setup-returned ref does.
	setup() {
		return { editedManifest }
	},
	render() {
		return h(App, {
			// markRaw defensively: the initial value is already raw (see
			// builtManifest above); if a future backend `/api/manifest`
			// delta ever reassigns `resolvedManifest.value` to a fresh
			// (non-raw) merged object, this keeps the render tree from
			// paying the deep-reactivity walk on the merged result too.
			// The ref reassignment itself (not deep property tracking)
			// is what drives the case-type-nav re-render.
			// Vue 3: props pass FLAT (no `props:` wrapper in the data object).
			manifest: markRaw(this.editedManifest),
			persistManifestDelta,
			registry: registryProp,
			pageTypes: pageTypesProp,
			mapFormatters: mapFormattersProp,
			formatters: formattersProp,
			cellWidgets: cellWidgetsProp,
		})
	},
})

// Vue 3 global install contract (ADR-066 task 4.5): t/n and $mapFormatters move
// from Vue.mixin / Vue.prototype to app.config.globalProperties. CnMapPage (and
// future map-type pages) resolve named formatters from `config.marker.formatter`.
app.config.globalProperties.t = t
app.config.globalProperties.n = n
app.config.globalProperties.$mapFormatters = mapFormattersProp
// Every page reads `@config.<key>` off this (nextcloud-vue `cnAppConfig`).
app.provide('cnAppConfig', appConfig)

app.use(pinia)
app.use(router)
whenLibraryTranslated(libraryTranslationsReady, () => app.mount('#content'))

// Register the mobiel-inspectie-offline Service Worker (PWA offline shell).
// Fire-and-forget: registration failure must never block app boot, and the
// app degrades gracefully to online-only when the worker is unavailable.
// @spec openspec/specs/mobiel-inspectie-offline/spec.md#requirement-offline-daily-planning-synchronization
if (typeof navigator !== 'undefined' && 'serviceWorker' in navigator) {
	window.addEventListener('load', () => {
		navigator.serviceWorker
			.register(generateUrl('/apps/dossiq/service-worker.js'), {
				scope: generateUrl('/apps/dossiq/'),
			})

			.catch((e) =>
				console.warn('[dossiq] service worker registration failed', e),
			)
	})
}
