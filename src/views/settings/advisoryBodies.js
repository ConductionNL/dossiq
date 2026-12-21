/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The advisory bodies card on Advanced (board DqAdminAdvanced): the order a
 * search puts the bodies in, the words of a row, and the object a form saves.
 * Every body is an `advisoryBody` object in OpenRegister; nothing here keeps
 * its own copy.
 *
 * @spec openspec/changes/archive/2026-12-07-advisory-bodies-in-the-admin-settings/specs/admin-settings/spec.md#requirement-an-administrator-keeps-the-advisory-bodies-on-the-advanced-tab
 */

/** How many bodies the card shows at once; a search brings the rest up. */
export const ADVISORY_BODIES_SHOWN = 5

/**
 * The specialisations of a body as a clean list.
 *
 * @param {object} body The `advisoryBody` object.
 * @return {Array<string>} The specialisations, trimmed, without empties.
 */
function specialisationsOf(body) {
	const raw = body?.specializations
	const list = Array.isArray(raw) ? raw : String(raw ?? '').split(',')
	return list.map((s) => String(s ?? '').trim()).filter((s) => s !== '')
}

/**
 * Where a body lands for a search: a specialisation that matches first, then
 * a name that matches, then the rest. No body drops out, so every body stays
 * to be chosen.
 *
 * @param {object} body The body.
 * @param {string} query The search, lower case and trimmed.
 * @return {number} 0, 1 or 2.
 */
function rankOf(body, query) {
	if (query === '') {
		return 0
	}
	if (specialisationsOf(body).some((s) => s.toLowerCase().includes(query))) {
		return 0
	}
	return String(body?.name ?? '')
		.toLowerCase()
		.includes(query)
		? 1
		: 2
}

/**
 * The bodies in the order the card shows them for a search, by name within
 * each rank.
 *
 * @param {Array<object>} bodies The bodies.
 * @param {string} search What the administrator typed.
 * @return {Array<object>} The bodies, reordered; none left out.
 * @spec openspec/changes/archive/2026-12-07-advisory-bodies-in-the-admin-settings/specs/admin-settings/spec.md#requirement-an-administrator-keeps-the-advisory-bodies-on-the-advanced-tab
 */
export function orderAdvisoryBodies(bodies, search) {
	const query = String(search ?? '')
		.trim()
		.toLowerCase()
	return (Array.isArray(bodies) ? bodies : [])
		.map((body) => ({ body, rank: rankOf(body, query) }))
		.sort(
			(a, b) =>
				a.rank - b.rank
				|| String(a.body?.name ?? '').localeCompare(
					String(b.body?.name ?? ''),
				),
		)
		.map(({ body }) => body)
}

/**
 * How many bodies match a search on their specialisation.
 *
 * @param {Array<object>} bodies The bodies.
 * @param {string} search What the administrator typed.
 * @return {number} The count; 0 for an empty search.
 */
export function specialisationMatches(bodies, search) {
	const query = String(search ?? '')
		.trim()
		.toLowerCase()
	if (query === '') {
		return 0
	}
	return (Array.isArray(bodies) ? bodies : []).filter((body) =>
		specialisationsOf(body).some((s) => s.toLowerCase().includes(query)),
	).length
}

/** The cell text for a value that is empty. */
const DASH = '—'

/**
 * The words of one row: name, kind, contact group, address, specialisations.
 * An empty cell reads as a dash.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} body The body.
 * @return {{id: string, name: string, kind: string, group: string, email: string, specialisations: string, active: boolean}} The row.
 * @spec openspec/changes/archive/2026-12-07-advisory-bodies-in-the-admin-settings/specs/admin-settings/spec.md#requirement-an-administrator-keeps-the-advisory-bodies-on-the-advanced-tab
 */
export function advisoryBodyRow(t, body) {
	const specialisations = specialisationsOf(body)
	return {
		id: String(body?.id ?? body?.['@self']?.id ?? ''),
		name: textOrDash(body?.name),
		kind: kindLabel(t, body),
		group: textOrDash(body?.defaultGroup),
		email: textOrDash(body?.email),
		specialisations:
			specialisations.length > 0 ? specialisations.join(', ') : DASH,
		active: body?.active !== false,
	}
}

/**
 * The words for a body's kind; an unknown kind reads as itself, none as a dash.
 *
 * @param {(app: string, text: string) => string} t The app's translate.
 * @param {object} body The body.
 * @return {string} The kind.
 */
function kindLabel(t, body) {
	const kinds = {
		internal: t('dossiq', 'Internal department'),
		external: t('dossiq', 'External organisation'),
	}
	return kinds[body?.type] ?? (body?.type || DASH)
}

/**
 * A cell's text trimmed, or a dash when it is empty.
 *
 * @param {unknown} value The value.
 * @return {string} The text.
 */
function textOrDash(value) {
	return String(value ?? '').trim() || DASH
}

/**
 * The form's values for a body, or for a new one.
 *
 * @param {object|null} body The body being edited, or null for a new one.
 * @return {{name: string, type: string, defaultGroup: string, email: string, specializations: string, active: boolean}} The values.
 */
export function advisoryBodyForm(body) {
	return {
		name: String(body?.name ?? ''),
		type: body?.type === 'internal' ? 'internal' : 'external',
		defaultGroup: String(body?.defaultGroup ?? ''),
		email: String(body?.email ?? ''),
		specializations: specialisationsOf(body).join(', '),
		active: body ? body.active !== false : true,
	}
}

/**
 * What is wrong with the form, as one sentence, or '' when it can be saved.
 * The schema requires a name and a kind; an address, when given, must be one.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} form The form's values.
 * @return {string} The problem, or ''.
 * @spec openspec/changes/archive/2026-12-07-advisory-bodies-in-the-admin-settings/specs/admin-settings/spec.md#requirement-an-administrator-keeps-the-advisory-bodies-on-the-advanced-tab
 */
export function advisoryBodyProblem(t, form) {
	if (String(form?.name ?? '').trim() === '') {
		return t('dossiq', 'Give the advisory body a name.')
	}
	const email = String(form?.email ?? '').trim()
	if (email !== '' && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) === false) {
		return t('dossiq', 'The e-mail address is not an e-mail address.')
	}
	return ''
}

/**
 * The object the form saves: the six fields of `advisoryBody`, the
 * specialisations split on commas. An empty group or address is left out
 * rather than stored as an empty text; the card saves with PUT, so a field
 * left out is cleared on the stored body.
 *
 * @param {object} form The form's values.
 * @return {object} The `advisoryBody` fields.
 * @spec openspec/changes/archive/2026-12-07-advisory-bodies-in-the-admin-settings/specs/admin-settings/spec.md#requirement-an-administrator-keeps-the-advisory-bodies-on-the-advanced-tab
 */
export function advisoryBodyPayload(form) {
	const payload = {
		name: String(form?.name ?? '').trim(),
		type: form?.type === 'internal' ? 'internal' : 'external',
		specializations: specialisationsOf({
			specializations: String(form?.specializations ?? ''),
		}),
		active: form?.active !== false,
	}
	const group = String(form?.defaultGroup ?? '').trim()
	const email = String(form?.email ?? '').trim()
	if (group !== '') {
		payload.defaultGroup = group
	}
	if (email !== '') {
		payload.email = email
	}
	return payload
}
