/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Webpack loader for the manifest JSON: drops the rationale keys (`_note` and
 * every key that ends in `Note`, such as `_formNote`) before the JSON goes into
 * the bundle. They are written for people reading the source; the page never
 * reads them, and they are about half of the manifest's bytes. Keys that only
 * start with an underscore (`_view`, `_limit`, `_extend`) are data and stay.
 *
 * One `_note` stays: the one on a `type: 'custom'` page whose component is the
 * app's own (not a library `Cn*` component). nextcloud-vue's manifest schema
 * requires that note, and a manifest that fails the schema is thrown away at
 * runtime with the server's delta in it, which dropped the case-type views
 * (`?savedView=default:complaints` opened All cases, unfiltered).
 *
 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md#requirement-a-complaint-is-a-case-of-the-shipped-complaint-case-type-req-cmp-ct-01
 */

const NOTE_KEY = /^_(?:[A-Za-z0-9]*Note|note)$/

const LIBRARY_COMPONENT = /^Cn[A-Z]\w+$/

/**
 * Whether the schema requires this object's `_note`: a custom page with no
 * library component.
 *
 * @param {object} value A parsed JSON object.
 * @return {boolean} True when `_note` must stay.
 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md#requirement-a-complaint-is-a-case-of-the-shipped-complaint-case-type-req-cmp-ct-01
 */
function noteIsRequired(value) {
	if (value.type !== 'custom') {
		return false
	}
	return typeof value.component !== 'string' || LIBRARY_COMPONENT.test(value.component) === false
}

/**
 * A copy of the value without rationale keys, at any depth, except the
 * `_note` the manifest schema requires.
 *
 * @param {unknown} value A parsed JSON value.
 * @return {unknown} The value without them.
 */
function withoutNotes(value) {
	if (Array.isArray(value)) {
		return value.map(withoutNotes)
	}
	if (value && typeof value === 'object') {
		const out = {}
		const keepNote = noteIsRequired(value)
		for (const [key, entry] of Object.entries(value)) {
			if (!NOTE_KEY.test(key) || (keepNote === true && key === '_note')) {
				out[key] = withoutNotes(entry)
			}
		}
		return out
	}
	return value
}

module.exports = function stripNotesLoader(source) {
	return JSON.stringify(withoutNotes(JSON.parse(source)))
}

module.exports.withoutNotes = withoutNotes
module.exports.NOTE_KEY = NOTE_KEY
module.exports.noteIsRequired = noteIsRequired
