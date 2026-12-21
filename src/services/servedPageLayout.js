/**
 * The case page layout buildiq serves, and where it puts the case's task list.
 *
 * buildiq answers the app-local leaf `buildiq-page-layout` on the case itself
 * (OpenRegister's integration route); dossiq asks, buildiq never writes the
 * case. The audience is never sent: buildiq resolves it from the caller's own
 * session, so the desk asks as the signed-in handler and nothing else. At most
 * one layout comes back.
 *
 * Of that layout this module lays the tabs and header fields over the page
 * (`applyServedLayout`), and reads the task list's panel,
 * `taskList.panel = {placement, tabs[], collapsed}` (buildiq REQ-BQTP-003):
 *
 * - `side`: the task list leaves its tab and stands in the side column beside
 *   the tab strip, only while one of the named tabs is open, every tab when
 *   none is named;
 * - `tab`: the task list is a tab of its own, placed after the last of the
 *   named tabs;
 * - `none`: the case shows no task list.
 *
 * `collapsed` folds the side card to its header where the page can fold one
 * (a widget's `collapsible` and `collapsed`); a page that cannot shows it open.
 *
 * The panel's tab ids are the layout's own; a dossiq tab is matched on its
 * `id`, its `widgetId` or its label, ignoring case, so a layout drawn on the
 * case page's tabs finds them. A named tab dossiq does not have is left out.
 *
 * 🔴 OPTIONAL BY DESIGN. Without buildiq, with no layout for the case, with a
 * read that failed, or with a panel this module does not know, the page config
 * is returned untouched: the manifest stands, as on an instance without
 * buildiq. Without buildiq the leaf is not asked at all: OpenRegister would
 * answer every case page with a 404 for an app that is not there.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */

import { useAppStatus } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { CASE_REGISTER, CASE_SCHEMA } from './caseAccessApi.js'
import {
	kindName,
	pageWidgetsById,
	servedComponentKind,
	servedWidget,
	servedWidgetsTab,
} from './servedWidgetKinds.js'

/** The leaf id, equal on both halves so the leaf gate can pair them. */
export const PAGE_LAYOUT_LEAF = 'buildiq-page-layout'

/** The apps that answer the leaf: buildiq, and its old id openbuild. */
export const PAGE_LAYOUT_APPS = Object.freeze(['buildiq', 'openbuild'])

/**
 * Whether an app that serves page layouts is enabled for the current user.
 *
 * Without one, OpenRegister answers the leaf with a 404 on every case the
 * reader opens, so the page does not ask at all.
 *
 * @param {Array<string>} [apps] The app ids that answer the leaf.
 * @return {boolean}
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function isPageLayoutServed(apps = PAGE_LAYOUT_APPS) {
	return apps.some((app) => Boolean(useAppStatus(app).enabled.value))
}

/** The placements buildiq serves for the task list. */
export const TASK_PANEL_PLACEMENTS = Object.freeze(['side', 'tab', 'none'])

/**
 * The layout buildiq serves for one record.
 *
 * @param {{register?: string, schema?: string, objectId?: string}} target The record the page shows.
 * @param {string} [leaf] The leaf to ask.
 * @return {Promise<object|null>} The served layout (`items[0]`), or null when nothing answers.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export async function fetchServedPageLayout(target, leaf = PAGE_LAYOUT_LEAF) {
	const register = target?.register
	const schema = target?.schema
	const objectId = target?.objectId
	if (
		![register, schema, objectId, leaf].every(
			(value) => typeof value === 'string' && value !== '',
		)
	) {
		return null
	}
	if (!isPageLayoutServed()) {
		return null
	}
	try {
		const path = [register, schema, objectId]
			.map((part) => encodeURIComponent(part))
			.join('/')
		const { data } = await axios.get(
			generateUrl(
				`/apps/openregister/api/objects/${path}/integrations/${encodeURIComponent(leaf)}`,
			),
		)
		const first = Array.isArray(data?.items) ? data.items[0] : null
		return first && typeof first === 'object' ? first : null
	} catch {
		// Not installed (unknown leaf), no access or unreachable: the
		// manifest layout stands, as it does on an instance without buildiq.
		return null
	}
}

/**
 * The task panel of a served layout, normalised.
 *
 * @param {object|null} layout The served layout.
 * @return {{placement: string, tabs: Array<string>, collapsed: boolean}|null} The panel, or null when the layout declares none this page knows.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function taskPanelOf(layout) {
	const panel = layout?.taskList?.panel
	if (
		!panel
		|| typeof panel !== 'object'
		|| !TASK_PANEL_PLACEMENTS.includes(panel.placement)
	) {
		return null
	}
	const tabs = Array.isArray(panel.tabs)
		? panel.tabs.filter((id) => typeof id === 'string' && id !== '')
		: []
	return { placement: panel.placement, tabs, collapsed: panel.collapsed === true }
}

/**
 * The page config with the task list where the served panel puts it.
 *
 * `target` names the parts of the page config involved: `tabsWidget` (the
 * `tabs` widget of the body), `host` (the widget whose `sections` hold the
 * task list today), `widget` (the task list's own widget id) and `label` (the
 * task list's tab label, else its section's). The host's tab, when the host
 * keeps other sections, takes the host's own title.
 *
 * @param {object} config The page config (never changed).
 * @param {{placement: string, tabs: Array<string>, collapsed: boolean}|null} panel The served panel.
 * @param {{tabsWidget: string, host: string, widget: string, label?: string}} target The page parts involved.
 * @return {object} The page config to render.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 *
 * @spec openspec/specs/case-page/spec.md#requirement-the-case-page-shows-its-task-panel-beside-the-tabs-req-crs-17
 */
export function applyTaskPanel(config, panel, target) {
	const found = panel && target ? locateTaskList(config, target) : null
	if (!found) {
		return config
	}
	const moved = withoutTaskList(config, found, target)
	if (panel.placement === 'none') {
		return withParts(config, moved)
	}
	const named = panel.tabs
		.map((id) => dossiqTabId(found.tabs, id))
		.filter((id) => id !== null)
	if (panel.placement === 'tab') {
		return withParts(config, asOwnTab(moved, found, target, named))
	}
	return withParts(config, asSideCard(config, moved, found, { ...panel, named }))
}

/**
 * The page config with the served layout laid over it (buildiq
 * `case-page-layout-per-case-type`, `screen-overrides-as-a-patch-with-fall-through`):
 * the served tabs first, in the served order and under the served labels, then
 * every manifest tab the layout does not name, in the manifest's order; the
 * served header fields first, then the manifest's own; and the task list
 * where the served panel puts it (`applyTaskPanel`, applied first).
 *
 * A served tab or header field dossiq does not have is left out, and a layout
 * that names none of them changes nothing: with no layout the config comes
 * back as it was given. A served `widgets` tab the page does not have
 * becomes a tab of its own, its widgets read as the case page widget kinds
 * (`servedWidgetKinds.js`, REQ-CRS-46); the page-level `widgets[]` go into
 * the tabs they name (`applyServedWidgets`).
 *
 * @param {object} config The page config (never changed).
 * @param {object|null} layout The served layout (`items[0]`).
 * @param {{tabsWidget?: string, taskList?: {tabsWidget: string, host: string, widget: string, label?: string}}} declared The page's `servedLayout` declaration.
 * @return {object} The page config to render.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function applyServedLayout(config, layout, declared) {
	if (
		!layout
		|| typeof layout !== 'object'
		|| !config
		|| typeof config !== 'object'
	) {
		return config
	}
	const tabsWidget = declared?.tabsWidget || declared?.taskList?.tabsWidget || ''
	// The task panel first: its tab ids are matched on the manifest's labels,
	// which the served tabs may rename.
	const next = applyTaskPanel(config, taskPanelOf(layout), declared?.taskList)
	// The served widgets before the tabs, for the same reason.
	const placed = applyServedWidgets(next, layout, tabsWidget)
	return applyServedHeader(applyServedTabs(placed, layout, tabsWidget), layout)
}

/**
 * The page config with the layout's page-level `widgets[]` placed in the tabs
 * they name (competitor-parity 15.1b).
 *
 * A served widget is `{id, component, tab, config?}`. `component` names a
 * library widget component, read as a case page widget kind (REQ-CRS-46):
 * `Cn<Kind>Widget` is kind `<kind>`, so `CnMapWidget` is a map of the case's
 * locations (`servedComponentKind`). Without a known component the `id` is
 * read as a kind or a case page widget id. The widget is added as the last
 * section of the tab `tab` names (matched as the task panel's tabs are),
 * in the served order. Left out: a widget that resolves to nothing dossiq
 * renders, a tab the page does not have, and a tab whose body is not a
 * `sections` widget (it has no place for a second widget).
 *
 * @param {object} config The page config (never changed).
 * @param {object|null} layout The served layout.
 * @param {string} tabsWidget The id of the page's `tabs` widget.
 * @return {object} The page config, the same object when nothing is placed.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function applyServedWidgets(config, layout, tabsWidget) {
	const served = listOrEmpty(layout?.widgets)
	const widgets = listOrEmpty(config?.widgets)
	const tabs = widgets.find((widget) => widget && widget.id === tabsWidget)
		?.content?.tabs
	if (served.length === 0 || !Array.isArray(tabs)) {
		return config
	}
	const added = placeServedWidgets(served, {
		widgets,
		tabs,
		known: pageWidgetsById(config),
	})
	if (added.size === 0) {
		return config
	}
	return { ...config, widgets: withSectionsAppended(widgets, added) }
}

/**
 * The widgets with the added sections appended to the body widget that takes them.
 *
 * @param {object[]} widgets The page's widgets.
 * @param {Map<object, object[]>} added The sections to append, by body widget.
 * @return {object[]} The widgets; one that takes nothing stays the same object.
 */
function withSectionsAppended(widgets, added) {
	return widgets.map((widget) =>
		added.has(widget)
			? {
					...widget,
					content: {
						...widget.content,
						sections: [...widget.content.sections, ...added.get(widget)],
					},
				}
			: widget,
	)
}

/**
 * A value when it is an array, else an empty array.
 *
 * @param {unknown} value The value.
 * @return {Array} The array.
 */
function listOrEmpty(value) {
	return Array.isArray(value) ? value : []
}

/**
 * The served widgets that land, grouped by the `sections` body widget that takes them.
 *
 * @param {Array} served The served widget entries.
 * @param {{widgets: object[], tabs: object[], known: Map<string, object>}} page The page's widgets, tabs and known widgets.
 * @return {Map<object, object[]>} The sections to append, by body widget.
 */
function placeServedWidgets(served, page) {
	const added = new Map()
	served.forEach((entry, index) => {
		const body = servedBodyOf(entry, page)
		const widget = body ? servedEntryWidget({ entry, index }, page.known) : null
		if (widget) {
			added.set(body, [
				...(added.get(body) || []),
				{ label: widget.title || '', widget },
			])
		}
	})
	return added
}

/**
 * The `sections` body widget of the tab a served entry names, or null.
 *
 * @param {object} entry The served widget entry.
 * @param {{widgets: object[], tabs: object[]}} page The page's widgets and tabs.
 * @return {object|null} The body widget, null when the entry has no usable tab.
 */
function servedBodyOf(entry, page) {
	if (!namesTab(entry)) {
		return null
	}
	const tabId = dossiqTabId(page.tabs, entry.tab)
	const tab =
		tabId === null
			? null
			: page.tabs.find((candidate) => tabIdOf(candidate) === tabId)
	return sectionsBodyOf(tab, page.widgets)
}

/**
 * Whether a served entry is an object that names a tab.
 *
 * @param {unknown} entry The served entry.
 * @return {boolean} True when it has a non-empty `tab` string.
 */
function namesTab(entry) {
	return (
		Boolean(entry)
		&& typeof entry === 'object'
		&& typeof entry.tab === 'string'
		&& entry.tab !== ''
	)
}

/**
 * The `sections` widget a tab shows, or null.
 *
 * @param {object|null} tab The tab.
 * @param {object[]} widgets The page's widgets.
 * @return {object|null} The body, null when the tab has none or it is not `sections`.
 */
function sectionsBodyOf(tab, widgets) {
	const body = tab
		? widgets.find((widget) => widget && widget.id === tab.widgetId)
		: null
	return body && body.type === 'sections' && Array.isArray(body.content?.sections)
		? body
		: null
}

/**
 * The widget a served entry places, or null when it resolves to nothing dossiq renders.
 *
 * @param {{entry: object, index: number}} at The served entry and its position.
 * @param {Map<string, object>} known The page's widgets by id.
 * @return {object|null} The widget definition.
 */
function servedEntryWidget(at, known) {
	const { entry, index } = at
	const id =
		typeof entry.id === 'string' && entry.id !== '' ? entry.id : `${index}`
	const kind = servedComponentKind(entry.component)
	return servedWidget(
		{ id: kind || id, config: entry.config },
		known,
		`served-widget-${kindName(id)}`,
	)
}

/**
 * The page config with the served tabs first, in the served order and under
 * the served labels, and the tabs the layout does not name after them.
 *
 * A served tab is `{id, label}`; it is matched to a dossiq tab on the tab's
 * id, widget id or label, ignoring case, as the task panel's tabs are. A
 * served `widgets` tab that matches none is added at its served place
 * (`servedWidgetsTab`).
 *
 * @param {object} config The page config (never changed).
 * @param {object|null} layout The served layout.
 * @param {string} tabsWidget The id of the page's `tabs` widget.
 * @return {object} The page config, the same object when nothing changes.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function applyServedTabs(config, layout, tabsWidget) {
	const served = Array.isArray(layout?.tabs) ? layout.tabs : []
	const widgets = Array.isArray(config?.widgets) ? config.widgets : []
	const host = widgets.find((widget) => widget && widget.id === tabsWidget)
	const tabs = host?.content?.tabs
	if (served.length === 0 || !Array.isArray(tabs)) {
		return config
	}
	const placed = []
	const added = []
	const pageWidgets = pageWidgetsById(config)
	served.forEach((entry) => {
		const id = typeof entry === 'string' ? entry : entry?.id
		if (typeof id !== 'string' || id === '') {
			return
		}
		const known = dossiqTabId(tabs, id)
		const tab =
			known === null
				? null
				: tabs.find((candidate) => tabIdOf(candidate) === known)
		if (!tab) {
			// A widget tab the administrator drew that the page does not have.
			const own = servedWidgetsTab(entry, pageWidgets)
			if (own && !added.some((item) => item.tab.id === own.tab.id)) {
				added.push(own)
				placed.push({ tab: own.tab, label: '' })
			}
			return
		}
		if (placed.some((item) => item.tab === tab)) {
			return
		}
		const label = typeof entry?.label === 'string' ? entry.label.trim() : ''
		placed.push({ tab, label })
	})
	if (placed.length === 0) {
		return config
	}
	const named = placed.map(({ tab, label }) =>
		label !== '' && label !== tab.label ? { ...tab, label } : tab,
	)
	const rest = tabs.filter((tab) => !placed.some((item) => item.tab === tab))
	return withParts(config, {
		widgets: [...widgets, ...added.map((item) => item.widget)],
		tabsWidget: host,
		tabs: [...named, ...rest],
	})
}

/**
 * The page config with the served header fields first and the manifest's own
 * after them.
 *
 * `header.fields` lists property keys. A key the manifest already shows
 * keeps the manifest's entry (its format and conditions), moved to the served
 * place; a new key is shown as a plain chip. The key the page already shows
 * as its subtitle is not repeated as a chip.
 *
 * @param {object} config The page config (never changed).
 * @param {object|null} layout The served layout.
 * @return {object} The page config, the same object when nothing changes.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function applyServedHeader(config, layout) {
	const served = Array.isArray(layout?.header?.fields) ? layout.header.fields : []
	const own = Array.isArray(config?.headerFields) ? config.headerFields : []
	const keyOf = (entry) => (typeof entry === 'string' ? entry : entry?.key)
	const keys = []
	served.forEach((entry) => {
		const key = keyOf(entry)
		if (
			typeof key === 'string'
			&& key !== ''
			&& key !== config?.subtitleField
			&& !keys.includes(key)
		) {
			keys.push(key)
		}
	})
	if (keys.length === 0) {
		return config
	}
	const first = keys.map((key) => own.find((entry) => keyOf(entry) === key) ?? key)
	const rest = own.filter((entry) => !keys.includes(keyOf(entry)))
	return { ...config, headerFields: [...first, ...rest] }
}

/**
 * The parts of the page config the task list lives in.
 *
 * @param {object} config The page config.
 * @param {{tabsWidget: string, host: string, widget: string, label?: string}} target The page parts involved.
 * @return {object|null} `{tabsWidget, host, taskSection, tabs, label}`, or null when the page has no such task list.
 */
function locateTaskList(config, target) {
	const widgets = Array.isArray(config?.widgets) ? config.widgets : []
	const tabsWidget = widgets.find(
		(widget) => widget && widget.id === target.tabsWidget,
	)
	const host = widgets.find((widget) => widget && widget.id === target.host)
	const sections = Array.isArray(host?.content?.sections)
		? host.content.sections
		: []
	const taskSection = sections.find(
		(section) => section?.widget?.id === target.widget,
	)
	const tabs = tabsWidget?.content?.tabs
	if (!taskSection || !Array.isArray(tabs)) {
		return null
	}
	const hostTabIndex = tabs.findIndex((tab) => tab && tab.widgetId === target.host)
	const label =
		target.label
		|| taskSection.label
		|| tabs[hostTabIndex]?.label
		|| taskSection.widget.title
		|| ''
	return { tabsWidget, host, taskSection, tabs, hostTabIndex, label }
}

/**
 * The widgets and tabs once the task list has left its host. A host left
 * with nothing has no tab to keep; a host that keeps other work is named for
 * that work (its own title), no longer for the tasks.
 *
 * @param {object} config The page config.
 * @param {object} found The parts `locateTaskList` found.
 * @param {{host: string}} target The page parts involved.
 * @return {{widgets: Array<object>, tabsWidget: object, tabs: Array<object>}} The parts without the task list.
 */
function withoutTaskList(config, found, target) {
	const { host, taskSection, tabs, tabsWidget } = found
	const rest = host.content.sections.filter((section) => section !== taskSection)
	const nextHost = { ...host, content: { ...host.content, sections: rest } }
	const isHostTab = (tab) => Boolean(tab) && tab.widgetId === target.host
	const title = typeof host.title === 'string' ? host.title : ''
	const nextTabs =
		rest.length === 0
			? tabs.filter((tab) => !isHostTab(tab))
			: tabs.map((tab) =>
					isHostTab(tab) && title !== '' ? { ...tab, label: title } : tab,
				)
	return {
		widgets: config.widgets.map((widget) =>
			widget === host ? nextHost : widget,
		),
		tabsWidget,
		tabs: nextTabs,
	}
}

/**
 * The task list as a tab of its own, after the last named tab, else where
 * the tasks were.
 *
 * @param {object} moved The parts without the task list.
 * @param {object} found The parts `locateTaskList` found.
 * @param {{widget: string}} target The page parts involved.
 * @param {Array<string>} named The dossiq ids of the named tabs.
 * @return {object} The parts with the task tab.
 */
function asOwnTab(moved, found, target, named) {
	const tabs = moved.tabs
	const last = named.reduce(
		(max, id) =>
			Math.max(
				max,
				tabs.findIndex((tab) => tabIdOf(tab) === id),
			),
		-1,
	)
	const where = found.hostTabIndex >= 0 ? found.hostTabIndex : tabs.length
	const at = last >= 0 ? last + 1 : Math.min(where, tabs.length)
	const entry = { id: target.widget, widgetId: target.widget, label: found.label }
	return {
		...moved,
		widgets: [...moved.widgets, found.taskSection.widget],
		tabs: [...tabs.slice(0, at), entry, ...tabs.slice(at)],
	}
}

/**
 * The task list as the first card of the side column, beside the named tabs
 * only (every tab when none is named), folded when served collapsed.
 *
 * @param {object} config The page config.
 * @param {object} moved The parts without the task list.
 * @param {object} found The parts `locateTaskList` found.
 * @param {{named: Array<string>, collapsed: boolean}} panel The served panel with its named tabs.
 * @return {object} The parts with the side card.
 */
function asSideCard(config, moved, found, panel) {
	const widget = found.taskSection.widget
	const card = { ...widget, title: widget.title || found.label }
	if (panel.named.length > 0) {
		card.tabs = panel.named.filter((id) =>
			moved.tabs.some((tab) => tabIdOf(tab) === id),
		)
	}
	if (panel.collapsed) {
		card.collapsible = true
		card.collapsed = true
	}
	const side = Array.isArray(config.sideColumn) ? config.sideColumn : []
	return { ...moved, sideColumn: [card, ...side] }
}

/**
 * A copy of the page config with new widgets, tabs and, when given, side column.
 *
 * @param {object} config The page config.
 * @param {{widgets: Array<object>, tabsWidget: object, tabs: Array<object>, sideColumn?: Array}} parts The new parts.
 * @return {object} The new config.
 */
function withParts(config, parts) {
	const { widgets, tabsWidget, tabs, sideColumn } = parts
	const next = {
		...config,
		widgets: widgets.map((widget) =>
			widget === tabsWidget
				? { ...tabsWidget, content: { ...tabsWidget.content, tabs } }
				: widget,
		),
	}
	if (sideColumn !== undefined) {
		next.sideColumn = sideColumn
	}
	return next
}

/**
 * The id the page knows a tab by: its own `id`, else its `widgetId`.
 *
 * @param {object} tab A tab entry.
 * @return {string} The id.
 */
function tabIdOf(tab) {
	return String((tab && (tab.id || tab.widgetId)) || '')
}

/**
 * The dossiq tab a layout's tab id names: matched on the tab's id, its widget
 * id or its label, ignoring case.
 *
 * @param {Array<object>} tabs The page's tabs.
 * @param {string} id The layout's tab id.
 * @return {string|null} The dossiq tab's id, or null when it has none.
 */
function dossiqTabId(tabs, id) {
	const wanted = id.toLowerCase()
	const tab = tabs.find(
		(entry) =>
			entry
			&& [entry.id, entry.widgetId, entry.label].some(
				(value) =>
					typeof value === 'string' && value.toLowerCase() === wanted,
			),
	)
	return tab ? tabIdOf(tab) : null
}

/** How an upload field is drawn (buildiq REQ-OBPL-009). */
export const UPLOAD_FIELD_VISIBILITIES = Object.freeze([
	'editable',
	'readOnly',
	'hidden',
])

/**
 * The upload fields of a served layout, by field name.
 *
 * buildiq serves `uploadFields[]` as `{field, label, order, visibility,
 * default}` (REQ-OBPL-009; the hand-over note spelled the name `key`, which
 * is read too). The first entry of a name wins. A `readOnly` or `hidden`
 * field without a default could never be filled, so it is read as
 * `editable`: buildiq refuses one on save, and a dialog that kept it locked
 * could never be submitted.
 *
 * @param {object|null} layout The served layout.
 * @return {Object<string, {label: string, order: (number|null), visibility: string, default: (string|Array<string>|null)}>} The fields, empty when the layout declares none.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function uploadFieldsOf(layout) {
	const declared = Array.isArray(layout?.uploadFields) ? layout.uploadFields : []
	const fields = {}
	declared.forEach((entry) => {
		const name = uploadFieldName(entry)
		if (name !== null && !Object.hasOwn(fields, name)) {
			fields[name] = uploadFieldOf(entry)
		}
	})
	return fields
}

/**
 * The name an upload field entry declares: `field`, or the hand-over's `key`.
 *
 * @param {object|null} entry One entry of `uploadFields[]`.
 * @return {string|null} The name, null when the entry names none.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
function uploadFieldName(entry) {
	const name =
		entry && typeof entry === 'object' ? (entry.field ?? entry.key) : null
	return typeof name === 'string' && name !== '' ? name : null
}

/**
 * One upload field as the dialog reads it; a locked field without a default is editable.
 *
 * @param {object} entry One entry of `uploadFields[]` that names a field.
 * @return {{label: string, order: (number|null), visibility: string, default: (string|Array<string>|null)}} The field.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
function uploadFieldOf(entry) {
	const hasDefault =
		entry.default !== undefined && entry.default !== null && entry.default !== ''
	const declared = UPLOAD_FIELD_VISIBILITIES.includes(entry.visibility)
		? entry.visibility
		: 'editable'
	return {
		label: typeof entry.label === 'string' ? entry.label.trim() : '',
		order: Number.isFinite(entry.order) ? entry.order : null,
		visibility: hasDefault ? declared : 'editable',
		default: hasDefault ? entry.default : null,
	}
}

/**
 * The upload fields buildiq serves for a case, for its document upload dialog.
 *
 * @param {string} caseId The case the documents are uploaded to.
 * @param {string} [leaf] The leaf to ask.
 * @return {Promise<Object<string, {label: string, order: (number|null), visibility: string, default: (string|Array<string>|null)}>>} The fields, empty without buildiq or an answer.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export async function fetchCaseUploadFields(caseId, leaf = PAGE_LAYOUT_LEAF) {
	const layout = await fetchServedPageLayout(
		{ register: CASE_REGISTER, schema: CASE_SCHEMA, objectId: caseId },
		leaf,
	)
	return uploadFieldsOf(layout)
}
