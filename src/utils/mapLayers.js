/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A configured map layer (`wmsLayer`) in the shape the library map widget
 * draws: a WMS service as image tiles, a WFS service as features, and an
 * ArcGIS map service from its cached tiles.
 *
 * @spec openspec/specs/gis-integration/spec.md
 */

/**
 * The tile template of an ArcGIS MapServer: its cached tiles are addressed row before column.
 *
 * @param {string} url The MapServer URL, such as `https://host/arcgis/rest/services/Trees/MapServer`.
 * @return {string} The tile URL template.
 */
export function arcgisTileUrl(url) {
	return `${String(url).trim().replace(/\/+$/, '')}/tile/{z}/{y}/{x}`
}

/**
 * The map widget's definition of one configured layer, or null when it cannot be drawn.
 *
 * @param {object} layer The layer record: `{ type, url, layerName, opacity, attribution }`.
 * @return {object|null} `{ type, url, options }`, or null for a layer without a URL,
 *     a WMS or WFS layer without a layer name, or a type the map does not know.
 *
 * @spec openspec/specs/gis-integration/spec.md
 */
export function mapLayerDefinition(layer) {
	const url = trimmedString(layer?.url)
	if (url === '') {
		return null
	}

	const kind = String(layer.type ?? 'WMS').toLowerCase()
	const options = layerOptions(layer)
	if (kind === 'arcgis') {
		return { type: 'tile', url: arcgisTileUrl(url), options }
	}

	return namedLayerDefinition(
		{ kind, url, options },
		trimmedString(layer.layerName),
	)
}

/**
 * The definition of a WMS or WFS layer, which needs a layer name.
 *
 * @param {{kind: string, url: string, options: object}} layer The layer's kind, URL and options.
 * @param {string} layerName The layer name.
 * @return {object|null} `{ type, url, options }`, or null without a name or for another kind.
 */
function namedLayerDefinition(layer, layerName) {
	if (layerName === '' || (layer.kind !== 'wms' && layer.kind !== 'wfs')) {
		return null
	}

	return {
		type: layer.kind,
		url: layer.url,
		options: {
			...layer.options,
			layers: layerName,
			format: 'image/png',
			transparent: true,
		},
	}
}

/**
 * A string trimmed, or the empty string for anything else.
 *
 * @param {unknown} value The value.
 * @return {string} The trimmed string.
 */
function trimmedString(value) {
	return typeof value === 'string' ? value.trim() : ''
}

/**
 * The options a layer record sets itself: its opacity and its attribution.
 *
 * @param {object} layer The layer record.
 * @return {{opacity?: number, attribution?: string}} The options.
 */
function layerOptions(layer) {
	const options = {}
	if (Number.isFinite(layer.opacity)) {
		options.opacity = layer.opacity
	}
	if (typeof layer.attribution === 'string' && layer.attribution !== '') {
		options.attribution = layer.attribution
	}
	return options
}
