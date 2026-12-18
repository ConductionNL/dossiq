/**
 * SPDX-FileCopyrightText: 2026 Conduction / Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest stub for `@conduction/nextcloud-vue`.
 *
 * The published package ships a CJS bundle that does `require('foo.vue')`,
 * which Vite's transform pipeline cannot consume under the component
 * (jsdom-environment) unit tests (`@vitejs/plugin-vue2` is gated on Vite's
 * resolver, not Node's `require`). Component specs that mount things which
 * transitively import this package (e.g. `src/store/modules/object.js`'s
 * `createObjectStore`) do not need the real Pinia-store-factory behaviour —
 * they override the `objectStore`/`workflowStore` computed properties with
 * plain mocks — so only enough of the surface to satisfy `import` at module
 * load time is stubbed here. Extend as further component specs need more of
 * the real package's exports (mirrors launchpad/tests/vitest/stubs/
 * conduction-nextcloud-vue.js, which solved the same problem for its own
 * dashboard-widget usage of this package).
 */

import { h } from 'vue'

/**
 * Stand-in for `createObjectStore(id, options)` — returns a Pinia
 * `useStore()`-shaped function. Never actually called in tests that reach
 * this stub (they override the computed `objectStore`/`workflowStore`
 * before the component would call it), so a minimal placeholder is enough.
 *
 * @param {string} id Pinia store id (unused)
 * @param {object} [options] Store options (unused)
 * @return {Function} A no-op "useStore" function
 */
export function createObjectStore(_id, _options) {
	return function useStubObjectStore() {
		return {}
	}
}

/**
 * Stand-in for the library's own `useObjectStore` (pinia id
 * `conduction-objects`).
 *
 * 🔴 IT IS NOT dossiq's `src/store/modules/object.js`, WHICH IS A SECOND
 * STORE UNDER THE ID `object`. CnIndexPage's self-fetch mode reads the
 * library one, so a surface that wants the Cases list's own loading state or
 * its last error has to read the same instance. A spec that stubbed dossiq's
 * store instead would assert against a store the page never wrote to, and
 * pass.
 *
 * A spec overrides the `objectStore` computed on the component under test, so
 * this only has to satisfy the `import` at module load.
 *
 * @return {object} An empty store.
 */
export function useObjectStore() {
	return { collections: {}, errors: {}, loading: {}, facets: {}, pagination: {} }
}

export const filesPlugin = () => ({})

/** In-flight settings reads per URL, as the library's `sharedSettingsRead` keeps them. */
const settingsReadsInFlight = new Map()

/**
 * Stand-in for `sharedSettingsRead(url, request, { fresh })`: the same
 * in-flight sharing as the library (a settled read is never reused).
 *
 * @param {string} url The URL as requested.
 * @param {Function} request Sends the GET.
 * @param {object} [options] Options.
 * @param {boolean} [options.fresh] Send a new request even when one is in flight.
 * @return {Promise<unknown>} The response.
 */
export function sharedSettingsRead(url, request, { fresh = false } = {}) {
	if (!fresh && settingsReadsInFlight.has(url)) {
		return settingsReadsInFlight.get(url)
	}
	const promise = Promise.resolve().then(request)
	settingsReadsInFlight.set(url, promise)
	const forget = () => {
		if (settingsReadsInFlight.get(url) === promise) {
			settingsReadsInFlight.delete(url)
		}
	}
	promise.then(forget, forget)
	return promise
}

/** The seeded answers per URL, as the library's `seedSettingsReads` keeps them (the stub records them only). */
export const seededSettingsReads = {}

/**
 * Stand-in for `seedSettingsReads(answers)`: records what the page seeded.
 *
 * @param {Record<string, unknown>} answers The body per path.
 * @return {void}
 */
export function seedSettingsReads(answers) {
	Object.assign(seededSettingsReads, answers || {})
}
export const auditTrailsPlugin = () => ({})
export const relationsPlugin = () => ({})

/**
 * Stand-in for `CnLifecycleActions`.
 *
 * The real component fetches `/apps/openregister/api/objects/{id}/
 * available-actions`, renders one button per allowed transition, POSTs the
 * chosen one and emits `transitioned` — none of which a unit test can or
 * should reach. What a consumer needs to exercise is its OBSERVABLE surface,
 * and that surface is exactly three things: the `objectId` it was handed, the
 * `transitioned` event, and the `error` data it fills with the server's
 * message on a refused transition (it emits nothing in that case, which is
 * why a consumer has to watch the field). All three are reproduced here.
 */
export const CnLifecycleActions = {
	name: 'CnLifecycleActions',
	props: {
		objectId: { type: [String, Number], default: '' },
		object: { type: Object, default: null },
		config: { type: Object, default: () => ({}) },
	},
	emits: ['transitioned', 'reload'],
	data() {
		return { error: '' }
	},
	render() {
		// A render function rather than a `template`: the Vue build vitest
		// resolves is runtime-only, so a string template would never compile.
		return h('div', { 'data-testid': 'cn-lifecycle-actions' }, [
			String(this.objectId),
			this.error
				? h('p', { 'data-testid': 'cn-lifecycle-actions-error' }, this.error)
				: null,
		])
	},
}

/**
 * Stand-ins for the library components the bulk dialogs, the template
 * selects and the party kinds editor mount. Each records the props a dossiq
 * host hands it (rendered as JSON under its own test id), because that hand
 * over is the part dossiq owns; the components' own behaviour is the
 * library's and is tested there.
 *
 * @param {string} name The component name.
 * @param {string} testid The test id the stand-in renders under.
 * @param {Array<string>} props The props it records.
 * @param {Array<string>} [emits] The events a spec may emit from it.
 * @return {object} The stand-in.
 */
function recordingStub(name, testid, props, emits = []) {
	return {
		name,
		props,
		emits,
		render() {
			const shown = {}
			props.forEach((key) => {
				if (typeof this[key] !== 'function') {
					shown[key] = this[key]
				}
			})
			return h('div', {
				'data-testid': testid,
				'data-props': JSON.stringify(shown),
			})
		},
	}
}

export const CnBulkJobProgress = recordingStub(
	'CnBulkJobProgress',
	'bulk-job-progress',
	['job', 'busy', 'labels', 'source', 'rows'],
	['update:job', 'finished'],
)
export const CnSelectionScope = recordingStub(
	'CnSelectionScope',
	'bulk-selection-scope',
	['selectedIds', 'total', 'scope', 'labels'],
	['update:scope'],
)
export const CnTemplateSelect = recordingStub(
	'CnTemplateSelect',
	'cn-template-select',
	['schema', 'url', 'params', 'inputLabel', 'placeholder', 'mapOption'],
	['apply'],
)
export const CnOrderedListField = recordingStub(
	'CnOrderedListField',
	'cn-ordered-list-field',
	['modelValue', 'options', 'label', 'addLabel', 'emptyText', 'disabled'],
	['update:modelValue'],
)
export const CnSettingsField = recordingStub(
	'CnSettingsField',
	'cn-settings-field',
	['field', 'modelValue', 'error', 'hint'],
	['update:modelValue'],
)
export const CnTransitionInputFields = recordingStub(
	'CnTransitionInputFields',
	'cn-transition-input-fields',
	[
		'inputs',
		'modelValue',
		'context',
		'columns',
		'summary',
		'notice',
		'disabled',
		'markRequired',
	],
	['update:modelValue'],
)
export const CnMarkdownEditor = recordingStub(
	'CnMarkdownEditor',
	'cn-markdown-editor',
	[
		'modelValue',
		'mode',
		'variableSyntax',
		'plainText',
		'rows',
		'ariaLabel',
		'placeholder',
		'variables',
		'unknownVariableText',
	],
	['update:modelValue'],
)

// The library's own reading of declared inputs, not a stand-in: whether an
// act may be confirmed is decided there, and a copy here could only agree
// with itself.
export { readTransitionInputs } from '@conduction/nextcloud-vue/src/utils/transitionInputs.js'
export const CnConditionListEditor = recordingStub(
	'CnConditionListEditor',
	'cn-condition-list-editor',
	['modelValue', 'fields', 'label', 'emptyText'],
	['update:modelValue'],
)
export {
	conditionSentence,
	operatorsForType,
} from '@conduction/nextcloud-vue/src/components/CnConditionListEditor/conditionOperators.js'
// The real keyed delta merge and diff (pure, Vue-free): persistedOverrides.js
// stores and applies the page edits saved in buildiq edit mode with them.
export { mergeManifestDelta } from '@conduction/nextcloud-vue/src/utils/mergeManifestDelta.js'
export { diffManifest } from '@conduction/nextcloud-vue/src/utils/diffManifest.js'

/**
 * Stand-in for `useAppStatus`: no sibling app is installed or enabled.
 *
 * The library's composable asks the app API over HTTP; a test that boots
 * the app (main.js reads buildiq's status through persistedOverrides.js
 * editBase) gets the same refs, answered at once, and a spec that needs an
 * app enabled mocks this export itself.
 *
 * @return {{installed: {value: boolean}, enabled: {value: boolean}, loading: {value: boolean}}} The status refs.
 */
export function useAppStatus() {
	return {
		installed: { value: false },
		enabled: { value: false },
		loading: { value: false },
	}
}

/**
 * Stand-in for `CnRelatedObjectsWidget`.
 *
 * Only the part a dossiq consumer owns is reproduced: the `extraSections`
 * prop, which is how a host hands the widget rows the widget cannot fetch
 * for itself. `CasePlannedWidget` is the one such host, and what a test can
 * honestly assert about it is that the planned follow-ups it read reach this
 * boundary — the real widget's own rendering belongs to the library and is
 * not this suite's to check.
 *
 * The sections are rendered rather than merely recorded, so a spec asserts on
 * output the way a reader meets it instead of reaching into component
 * internals.
 */
export const CnRelatedObjectsWidget = {
	name: 'CnRelatedObjectsWidget',
	props: {
		bare: { type: Boolean, default: false },
		objectId: { type: [String, Number], default: '' },
		objectData: { type: Object, default: null },
		objectType: { type: String, default: '' },
		register: { type: [String, Object], default: '' },
		schema: { type: [String, Object], default: '' },
		store: { type: Object, default: null },
		// Declared with the library's default so a spec can read what the host
		// passed: on, the real widget lists every `/uses` and `/used` object.
		showObjects: { type: Boolean, default: true },
		extraSections: { type: Array, default: () => [] },
	},
	render() {
		return h(
			'div',
			{ 'data-testid': 'cn-related-objects-widget' },
			this.extraSections.map((section) =>
				h('section', { class: 'cn-related-objects-widget__group' }, [
					(section.items || []).length
						? h('h4', {}, String(section.label))
						: null,
					h(
						'ul',
						{},
						(section.items || []).map((item) =>
							h('li', { key: item.key }, String(item.label ?? '')),
						),
					),
				]),
			),
		)
	},
}

/**
 * Stand-in for `CnDataTable`.
 *
 * Reproduces the contract a host actually depends on, and nothing else:
 * one row element per `rows` entry, one cell per `columns` entry read by
 * `col.key`, the `rowClass(row)` function applied to the row, the
 * `emptyText` shown in place of the body when there are no rows, the
 * `#footer` slot, and the `row-click` event carrying the clicked row.
 *
 * 🔴 THE EVENT IS `row-click`, NOT `rowClick`. Vue 3 resolves a camelCase
 * listener against a kebab-case emit (`componentEmits` retries with
 * `camelize`), so a host writing `@rowClick` is correct and a stub emitting
 * `rowClick` would ALSO satisfy it. Emitting the real name is what keeps
 * that from being an accident.
 */
export const CnDataTable = {
	name: 'CnDataTable',
	props: {
		rows: { type: Array, default: () => [] },
		columns: { type: Array, default: () => [] },
		loading: { type: Boolean, default: false },
		rowClass: { type: Function, default: null },
		cellClass: { type: Function, default: null },
		emptyText: { type: String, default: '' },
		borderless: { type: Boolean, default: false },
		hideHeader: { type: Boolean, default: false },
	},
	emits: ['row-click'],
	render() {
		const head = this.hideHeader
			? null
			: h('thead', {}, [
					h(
						'tr',
						{},
						this.columns.map((col) =>
							h('th', { key: col.key }, String(col.label ?? col.key)),
						),
					),
				])

		const body = this.rows.length
			? h(
					'tbody',
					{},
					this.rows.map((row, index) =>
						h(
							'tr',
							{
								key: row.id ?? index,
								class: this.rowClass
									? this.rowClass(row)
									: undefined,
								onClick: () => this.$emit('row-click', row),
							},
							this.columns.map((col) =>
								h(
									'td',
									{ key: col.key, class: col.cellClass },
									String(row[col.key] ?? ''),
								),
							),
						),
					),
				)
			: h('tbody', {}, [
					h('tr', { class: 'cn-data-table__empty' }, [
						h('td', {}, String(this.emptyText)),
					]),
				])

		return h('div', { 'data-testid': 'cn-data-table' }, [
			h('table', {}, [head, body]),
			this.$slots.footer ? this.$slots.footer() : null,
		])
	},
}

/**
 * Stand-in for `CnContextMenu`.
 *
 * Reproduces the contract a host depends on and nothing else: it renders only
 * while `open`, draws one button per entry of `actions`, and invokes that
 * entry's `handler` with `targetItem`. The real component's cursor
 * positioning, floating-vue popper and panel slots are the library's own and
 * are not a consumer suite's to check.
 *
 * The button carries the action's label, so a spec picks the entry the way a
 * reader does rather than by index.
 */
export const CnContextMenu = {
	name: 'CnContextMenu',
	props: {
		open: { type: Boolean, default: false },
		actions: { type: Array, default: () => [] },
		targetItem: { type: [Object, String, Number], default: null },
	},
	emits: ['action', 'close', 'update:open'],
	render() {
		if (this.open !== true) {
			return null
		}
		return h(
			'div',
			{ 'data-testid': 'cn-context-menu' },
			this.actions.map((action) =>
				h(
					'button',
					{
						key: action.label,
						'data-context-action': action.label,
						onClick: () => {
							if (typeof action.handler === 'function') {
								action.handler(this.targetItem)
							}
							this.$emit('action', {
								action: action.label,
								row: this.targetItem,
							})
						},
					},
					String(action.label ?? ''),
				),
			),
		)
	},
}

/**
 * Stand-in for CnFactsWidget: one `cn-fact-<key>` row per declared field that
 * the object carries, with a `list` field joined by ", " and the other values
 * as they are. The real widget (date formats, links, pills) is tested in
 * nextcloud-vue; a spec here asserts only WHICH facts the page declares and
 * that an absent one is dropped.
 */
export const CnFactsWidget = {
	name: 'CnFactsWidget',
	props: {
		content: { type: Object, default: () => ({}) },
		objectData: { type: Object, default: null },
	},
	render() {
		const rows = []
		for (const field of this.content.fields ?? []) {
			const raw = (this.objectData ?? {})[field.path]
			const value = Array.isArray(raw)
				? raw.join(', ')
				: String(raw ?? '').trim()
			if (value === '') continue
			rows.push(
				h('div', { 'data-testid': `cn-fact-${field.key}` }, [
					h('dt', field.label),
					h('dd', value),
				]),
			)
		}
		return h('dl', rows)
	},
}

/**
 * `useContextMenu` and `buildManifestRoutes` — RE-EXPORTED FROM THE REAL
 * PACKAGE, not stubbed.
 *
 * Everything above this line stands in for a Vue component the suite cannot
 * mount. These are different: they are pure JavaScript (the composable over
 * refs and a couple of CSS custom properties on `<html>`, which jsdom
 * provides), and `buildManifestRoutes` is the thing
 * `src/utils/manifestRoutes.js` is tested FOR. A stub of it would make
 * `routePermissions.spec.js` assert that our own fake emits the split route,
 * which is a test that cannot fail. The subpath import is not aliased back
 * here — the alias in `vitest.config.js` matches the bare package name
 * exactly — so these reach the installed library.
 */
export { useContextMenu } from '@conduction/nextcloud-vue/src/composables/useContextMenu.js'
export {
	buildManifestRoutes,
	pageHasSplitView,
	pageIdForRoute,
	SPLIT_ROUTE_SUFFIX,
	splitIdForRoute,
	splitRouteName,
	splitRoutePath,
} from '@conduction/nextcloud-vue/src/utils/buildManifestRoutes.js'
export {
	dispatchObjectsChanged,
	OBJECTS_CHANGED_EVENT,
} from '@conduction/nextcloud-vue/src/utils/objectSignals.js'

// The registry wraps its components in the library's lazy loader.
export {
	lazyComponent,
	loadLazyComponent,
	resolveLazyComponent,
} from '@conduction/nextcloud-vue/src/utils/lazyComponent.js'

// The library's own action dispatcher: an act's own dialog opens through it
// when only CnAppRoot's modal opener reaches the dialog.
export { dispatchAction } from '@conduction/nextcloud-vue/src/utils/actionsDispatcher.js'
export { evaluateVisibleWhenLocal } from '@conduction/nextcloud-vue/src/utils/visibleWhen.js'
