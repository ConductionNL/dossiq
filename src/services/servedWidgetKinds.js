/**
 * The widget kinds an administrator places on a case type's page, and the
 * case-page widget each one renders as (REQ-CRS-46).
 *
 * buildiq serves a `widgets` tab as `{id, kind: 'widgets', label, widgets:
 * [{id, config, order, width}]}`, a widget's `id` naming what to render "as
 * the manifest names it". dossiq reads that id as one of the twelve kinds of
 * the capability matrix, or as one of the case page's own widgets:
 *
 * | Kind          | Renders as                                                  |
 * | ------------- | ----------------------------------------------------------- |
 * | `fields`      | `data`, read only (the Core case data card)                 |
 * | `form`        | `data`, editable                                            |
 * | `table`       | `object-list` (the Sub-cases list, or the served register)  |
 * | `collection`  | `related` (everything linked to the case)                   |
 * | `highlight`   | `stat` of one case field                                    |
 * | `image`       | `image` whose URL is a case field (`urlField`)              |
 * | `map`         | `map` of the case's locations                               |
 * | `metro-line`  | `stages`, the case type's statuses                          |
 * | `person-card` | `parties`, the requester first                              |
 * | `text`        | `text`                                                      |
 * | `divider`     | `divider`                                                   |
 * | `custom`      | the case page widget `config.widget` names, as it is        |
 *
 * Every kind takes its content from the case page's own widget of that kind
 * (the template), so it renders from the case's own data with nothing more
 * configured; the served `config` lays over it. A kind whose data the case
 * lacks shows that widget's empty state. An id that is neither a kind nor a
 * case page widget is left out, as an unknown tab is.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-types-page-offers-every-widget-kind-the-matrix-names-req-crs-46
 */

/**
 * The twelve kinds: the widget type each renders as, and the case page widget
 * whose definition it starts from.
 *
 * @type {Readonly<Object<string, {type: string, template: (string|null), content?: object}>>}
 */
export const CASE_PAGE_WIDGET_KINDS = Object.freeze({
	fields: { type: 'data', template: 'case-core', content: { editable: false } },
	form: { type: 'data', template: 'case-core', content: { editable: true } },
	table: { type: 'object-list', template: 'case-sub-cases' },
	collection: { type: 'related', template: 'case-related' },
	highlight: { type: 'stat', template: 'case-tile-type' },
	image: { type: 'image', template: null, content: { fit: 'contain' } },
	map: { type: 'map', template: 'case-location-map' },
	'metro-line': { type: 'stages', template: 'case-stages' },
	'person-card': { type: 'parties', template: 'case-party-roles' },
	text: { type: 'text', template: null, content: { contentMode: 'markdown' } },
	divider: { type: 'divider', template: null },
	custom: { type: '', template: null },
})

/** The content keys a table keeps of its template: the list, not its create button. */
const TABLE_KEYS = [
	'register',
	'schema',
	'filter',
	'sort',
	'limit',
	'columns',
	'rowRoute',
	'emptyText',
]

/**
 * Every widget definition of the page config by id: the body's widgets and
 * the inline widgets of their sections.
 *
 * @param {object} config The page config.
 * @return {Map<string, object>} The definitions.
 */
export function pageWidgetsById(config) {
	const found = new Map()
	const widgets = Array.isArray(config?.widgets) ? config.widgets : []
	widgets.forEach((widget) => {
		if (widget && typeof widget.id === 'string') {
			found.set(widget.id, widget)
		}
		const sections = Array.isArray(widget?.content?.sections)
			? widget.content.sections
			: []
		sections.forEach((section) => {
			const inner = section?.widget
			if (inner && typeof inner.id === 'string' && !found.has(inner.id)) {
				found.set(inner.id, inner)
			}
		})
	})
	return found
}

/**
 * The served kind name, normalised: `metroLine`, `metro_line` and `Metro line`
 * all read as `metro-line`.
 *
 * @param {string} id The served widget id.
 * @return {string} The kind name.
 */
export function kindName(id) {
	return String(id)
		.trim()
		.replace(/([a-z])([A-Z])/g, '$1-$2')
		.replace(/[\s_]+/g, '-')
		.toLowerCase()
}

/**
 * The kind a served widget component names: `Cn<Kind>Widget` (or `Cn<Kind>`)
 * is kind `<kind>`, so `CnMapWidget` is `map` and `CnMetroLineWidget` is
 * `metro-line` (competitor-parity 15.1b).
 *
 * @param {string} component The served component name.
 * @return {string|null} The kind, or null when the name is none of the kinds.
 */
export function servedComponentKind(component) {
	if (typeof component !== 'string') {
		return null
	}
	const bare = component
		.trim()
		.replace(/^Cn(?=[A-Z])/, '')
		.replace(/Widget$/, '')
	if (bare === '') {
		return null
	}
	const kind = kindName(bare)
	return kind !== 'custom' && Object.hasOwn(CASE_PAGE_WIDGET_KINDS, kind)
		? kind
		: null
}

/**
 * The case page widget one served widget renders as.
 *
 * @param {{id: string, config?: object}} served The served widget.
 * @param {Map<string, object>} known The page's widgets by id (`pageWidgetsById`).
 * @param {string} key A unique id for the placed widget.
 * @return {object|null} The widget definition, or null when the id names nothing dossiq renders.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-types-page-offers-every-widget-kind-the-matrix-names-req-crs-46
 */
export function servedWidget(served, known, key) {
	const id = typeof served?.id === 'string' ? served.id : ''
	const config = configOf(served)
	const kind = CASE_PAGE_WIDGET_KINDS[kindName(id)]
	if (!kind) {
		// A case page widget named by its own id is placed as it is.
		return placedAs(known.get(id), key)
	}
	if (kind.type === '') {
		return placedAs(configuredWidget(config, known), key)
	}
	return builtWidget({ kind, config, template: templateOf(kind, known) }, key)
}

/**
 * The served widget's config when it is a plain object, else an empty one.
 *
 * @param {object} served The served widget.
 * @return {object} The config.
 */
function configOf(served) {
	return isPlainConfig(served?.config) ? served.config : {}
}

/**
 * The known widget a config names in its `widget` key, or null.
 *
 * @param {object} config The served config.
 * @param {Map<string, object>} known The page's widgets by id.
 * @return {object|null} The widget.
 */
function configuredWidget(config, known) {
	return typeof config.widget === 'string' ? known.get(config.widget) : null
}

/**
 * The known widget a kind uses as its template, or null.
 *
 * @param {object} kind The widget kind.
 * @param {Map<string, object>} known The page's widgets by id.
 * @return {object|null} The template.
 */
function templateOf(kind, known) {
	return kind.template ? known.get(kind.template) : null
}

/**
 * Whether a served widget's config is a plain object.
 *
 * @param {unknown} config The config.
 * @return {boolean} True for a plain object.
 */
function isPlainConfig(config) {
	return Boolean(config) && typeof config === 'object' && !Array.isArray(config)
}

/**
 * A known widget copied under a new id, or null when there is none.
 *
 * @param {object|null|undefined} own The known widget.
 * @param {string} key The id to place it under.
 * @return {object|null} The placed widget.
 */
function placedAs(own, key) {
	return own ? { ...own, id: key } : null
}

/**
 * The widget a kind builds from its template and the served config.
 *
 * @param {{kind: object, config: object, template: object|null}} source The kind, the config and the kind's template.
 * @param {string} key The id of the built widget.
 * @return {object} The widget definition.
 */
function builtWidget(source, key) {
	const { kind, config, template } = source
	const definition = { id: key, type: kind.type, content: builtContent(source) }
	const named = firstText([config.title, config.label, template?.title])
	if (named !== '') {
		definition.title = named
	}
	return definition
}

/**
 * The content of a built widget: the kind's base, then the served config.
 *
 * @param {{kind: object, config: object, template: object|null}} source The kind, the config and the kind's template.
 * @return {object} The content.
 */
function builtContent(source) {
	const { kind, config, template } = source
	const { field, ...rest } = config
	delete rest.title
	delete rest.widget
	return {
		...baseContent(kind, template),
		...(kind.content || {}),
		...fieldBinding(kind.type, field, config),
		...rest,
	}
}

/**
 * The first of these values that is a non-empty text, or the empty string.
 *
 * @param {Array<unknown>} values The candidates, in order.
 * @return {string} The text.
 */
function firstText(values) {
	return values.find((text) => typeof text === 'string' && text !== '') ?? ''
}

/**
 * The content a kind starts from: its template's, a table only its list.
 *
 * @param {{type: string}} kind The kind.
 * @param {object|null} template The template widget.
 * @return {object} The content.
 */
function baseContent(kind, template) {
	const content =
		template?.content && typeof template.content === 'object'
			? template.content
			: {}
	const clean = Object.fromEntries(
		Object.entries(content).filter(([key]) => !key.startsWith('_')),
	)
	if (kind.type !== 'object-list') {
		return clean
	}
	return Object.fromEntries(
		Object.entries(clean).filter(([key]) => TABLE_KEYS.includes(key)),
	)
}

/**
 * What the served `field` binds, per widget type: a highlight's value, an
 * image's URL, the fields a fields or form card shows.
 *
 * @param {string} type The widget type.
 * @param {string|Array<string>|undefined} field The served field(s).
 * @param {object} config The served config.
 * @return {object} The content keys to set.
 */
function fieldBinding(type, field, config) {
	const fields = (Array.isArray(field) ? field : [field]).filter(
		(name) => typeof name === 'string' && name !== '',
	)
	if (fields.length === 0) {
		return {}
	}
	if (type === 'stat') {
		return {
			objectField: fields[0],
			label: typeof config.label === 'string' ? config.label : fields[0],
		}
	}
	if (type === 'image') {
		return { urlField: fields[0] }
	}
	if (type === 'data') {
		return { include: fields }
	}
	return {}
}

/**
 * The served widgets of one tab in their order, as case page widgets.
 *
 * @param {object} tab The served tab.
 * @param {Map<string, object>} known The page's widgets by id.
 * @param {string} prefix The id prefix of the placed widgets.
 * @return {Array<object>} The widget definitions, those dossiq cannot render left out.
 */
export function servedTabWidgets(tab, known, prefix) {
	const list = Array.isArray(tab?.widgets) ? tab.widgets : []
	return list
		.map((entry, index) => ({ entry, index }))
		.filter(({ entry }) => entry && typeof entry === 'object')
		.sort((a, b) => orderOf(a.entry, a.index) - orderOf(b.entry, b.index))
		.map(({ entry, index }) => servedWidget(entry, known, `${prefix}-${index}`))
		.filter((widget) => widget !== null)
}

/**
 * A served widget's place: its `order`, else its place in the list.
 *
 * @param {object} entry The served widget.
 * @param {number} index Its place in the list.
 * @return {number} The sort key.
 */
function orderOf(entry, index) {
	return Number.isFinite(entry.order) ? entry.order : index
}

/**
 * The tab body a served `widgets` tab dossiq does not have: one `sections`
 * widget holding the served widgets in their order.
 *
 * @param {object} tab The served tab.
 * @param {Map<string, object>} known The page's widgets by id.
 * @return {{widget: object, tab: object}|null} The body and its tab entry, or null when nothing in it renders.
 */
export function servedWidgetsTab(tab, known) {
	if (tab?.kind !== 'widgets' || typeof tab.id !== 'string' || tab.id === '') {
		return null
	}
	const id = `served-tab-${kindName(tab.id)}`
	const widgets = servedTabWidgets(tab, known, id)
	if (widgets.length === 0) {
		return null
	}
	const label =
		typeof tab.label === 'string' && tab.label.trim() !== ''
			? tab.label.trim()
			: tab.id
	return {
		widget: {
			id,
			type: 'sections',
			title: label,
			content: {
				sections: widgets.map((widget) => ({
					label: widget.title || '',
					widget,
				})),
			},
		},
		// Pinned: the case type's own tab pick (`tabsFrom`) does not know this
		// tab, and would otherwise hide it (nextcloud-vue tabs-from-keeps-pinned-tabs).
		tab: { id, widgetId: id, label, pinned: true },
	}
}
