/**
 * The case page layout buildiq serves, and where it puts the case's task list.
 *
 * buildiq answers the app-local leaf `buildiq-page-layout` on the case itself
 * (OpenRegister's integration route); dossiq asks, buildiq never writes the
 * case. The audience is never sent: buildiq resolves it from the caller's own
 * session, so the desk asks as the signed-in handler and nothing else. At most
 * one layout comes back.
 *
 * Of that layout this module reads the task list's panel,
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
 * buildiq.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/competitor-parity-2026-09/tasks.md#15
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** The leaf id, equal on both halves so the leaf gate can pair them. */
export const PAGE_LAYOUT_LEAF = 'buildiq-page-layout'

/** The placements buildiq serves for the task list. */
export const TASK_PANEL_PLACEMENTS = Object.freeze(['side', 'tab', 'none'])

/**
 * The layout buildiq serves for one record.
 *
 * @param {{register?: string, schema?: string, objectId?: string}} target The record the page shows.
 * @param {string} [leaf] The leaf to ask.
 * @return {Promise<object|null>} The served layout (`items[0]`), or null when nothing answers.
 *
 * @spec openspec/changes/competitor-parity-2026-09/tasks.md#15
 */
export async function fetchServedPageLayout(target, leaf = PAGE_LAYOUT_LEAF) {
	const register = target?.register
	const schema = target?.schema
	const objectId = target?.objectId
	if (![register, schema, objectId, leaf].every((value) => typeof value === 'string' && value !== '')) {
		return null
	}
	try {
		const path = [register, schema, objectId].map((part) => encodeURIComponent(part)).join('/')
		const { data } = await axios.get(
			generateUrl(`/apps/openregister/api/objects/${path}/integrations/${encodeURIComponent(leaf)}`),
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
 * @spec openspec/changes/competitor-parity-2026-09/tasks.md#15
 */
export function taskPanelOf(layout) {
	const panel = layout?.taskList?.panel
	if (!panel || typeof panel !== 'object' || !TASK_PANEL_PLACEMENTS.includes(panel.placement)) {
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
 * @spec openspec/changes/competitor-parity-2026-09/tasks.md#15
 */
export function applyTaskPanel(config, panel, target) {
	if (!panel || !config || !Array.isArray(config.widgets) || !target) {
		return config
	}
	const widgets = config.widgets
	const tabsWidget = widgets.find((widget) => widget && widget.id === target.tabsWidget)
	const host = widgets.find((widget) => widget && widget.id === target.host)
	const sections = Array.isArray(host?.content?.sections) ? host.content.sections : null
	const taskSection = sections ? sections.find((section) => section?.widget?.id === target.widget) : null
	const tabs = Array.isArray(tabsWidget?.content?.tabs) ? tabsWidget.content.tabs : null
	if (!taskSection || !tabs) {
		return config
	}

	const hostTabIndex = tabs.findIndex((tab) => tab && tab.widgetId === target.host)
	const restSections = sections.filter((section) => section !== taskSection)
	const nextHost = { ...host, content: { ...host.content, sections: restSections } }
	// A host left with nothing has no tab to keep; a host that keeps other
	// work is named for that work (its own title), no longer for the tasks.
	let nextTabs = restSections.length === 0
		? tabs.filter((tab) => !(tab && tab.widgetId === target.host))
		: tabs.map((tab) => (tab && tab.widgetId === target.host && typeof host.title === 'string' && host.title !== ''
			? { ...tab, label: host.title }
			: tab))
	const nextWidgets = widgets.map((widget) => (widget === host ? nextHost : widget))
	const taskWidget = taskSection.widget
	const label = target.label || taskSection.label || tabs[hostTabIndex]?.label || taskWidget.title || ''

	if (panel.placement === 'none') {
		return withParts(config, nextWidgets, tabsWidget, nextTabs, config.sideColumn)
	}

	const named = panel.tabs.map((id) => dossiqTabId(tabs, id)).filter((id) => id !== null)

	if (panel.placement === 'tab') {
		const entry = { id: target.widget, widgetId: target.widget, label }
		const last = named.length > 0
			? Math.max(...named.map((id) => nextTabs.findIndex((tab) => tabIdOf(tab) === id)))
			: -1
		const at = last >= 0
			? last + 1
			: Math.min(hostTabIndex >= 0 ? hostTabIndex : nextTabs.length, nextTabs.length)
		nextTabs = [...nextTabs.slice(0, at), entry, ...nextTabs.slice(at)]
		return withParts(config, [...nextWidgets, taskWidget], tabsWidget, nextTabs, config.sideColumn)
	}

	// `side`: a card in the side column, beside the named tabs only.
	const card = { ...taskWidget, title: taskWidget.title || label }
	if (named.length > 0) {
		card.tabs = named.filter((id) => nextTabs.some((tab) => tabIdOf(tab) === id))
	}
	if (panel.collapsed) {
		card.collapsible = true
		card.collapsed = true
	}
	const side = Array.isArray(config.sideColumn) ? config.sideColumn : []
	return withParts(config, nextWidgets, tabsWidget, nextTabs, [card, ...side])
}

/**
 * A copy of the page config with new widgets, tabs and side column.
 *
 * @param {object} config The page config.
 * @param {Array<object>} widgets The widgets.
 * @param {object} tabsWidget The body's tabs widget as declared.
 * @param {Array<object>} tabs Its tabs.
 * @param {Array|undefined} sideColumn The side column.
 * @return {object} The new config.
 */
function withParts(config, widgets, tabsWidget, tabs, sideColumn) {
	const next = {
		...config,
		widgets: widgets.map((widget) => (widget === tabsWidget
			? { ...tabsWidget, content: { ...tabsWidget.content, tabs } }
			: widget)),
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
	const tab = tabs.find((entry) => entry && [entry.id, entry.widgetId, entry.label]
		.some((value) => typeof value === 'string' && value.toLowerCase() === wanted))
	return tab ? tabIdOf(tab) : null
}
