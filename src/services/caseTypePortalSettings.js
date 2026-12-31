/*!
 * What a case type opens to its applicant in the portal, read and written.
 *
 * The case type editor's Portal section draws a form; this module turns the
 * stored case type into that form's state and the state back into the four
 * properties portaliq reads (`portalWritable`, `portalAmendmentWindow`,
 * `portalDocumentWindow`, `portalWithdrawal`, design D3 of
 * portal-citizen-writes-on-the-case). Kept pure apart from the one PATCH, so
 * the shapes are tested without mounting anything.
 *
 * 🔴 NOTHING IS WRITTEN AS NULL. The four properties are typed `object` and
 * `array` in the register fragment, and OpenRegister refuses a null where the
 * schema says object. A closed window is an empty list of open statuses, and
 * a withdrawal that is switched off is an empty object: portaliq reads both as
 * "nothing is open", which is the safe state.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The fields a case type may open to its applicant: the ceiling of the
 * `amendCase` action (design D1). Whatever a case type opens, portaliq narrows
 * it to this list, so offering more here would be a checkbox that does nothing.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
export const WRITABLE_CEILING = ['description']

/**
 * The portal audiences `amendCase` is served to (design D1).
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
export const PORTAL_AUDIENCES = ['client', 'citizen', 'supplier']

/**
 * The ids in a list, trimmed, without blanks or repeats.
 *
 * @param {Array<string|object>|undefined} value A list of ids or rows.
 * @return {string[]} The ids.
 * @spec openspec/specs/portal-contribution/spec.md
 */
function ids(value) {
	if (!Array.isArray(value)) {
		return []
	}
	const out = []
	for (const id of value.map(idOfEntry)) {
		if (id !== '' && !out.includes(id)) {
			out.push(id)
		}
	}
	return out
}

/**
 * The id one entry names: the string itself, or the object's `id`.
 *
 * @param {string|object} entry The entry.
 * @return {string} The id, or ''.
 */
function idOfEntry(entry) {
	return typeof entry === 'string' ? entry.trim() : String(entry?.id ?? '').trim()
}

/**
 * A string, trimmed, or the empty string.
 *
 * @param {string|undefined} value The value.
 * @return {string} The text.
 * @spec openspec/specs/portal-contribution/spec.md
 */
function text(value) {
	return typeof value === 'string' ? value.trim() : ''
}

/**
 * A window block as form state.
 *
 * @param {object|undefined} block The stored window.
 * @return {{openStatuses: string[], closedReason: string}} The state.
 * @spec openspec/specs/portal-contribution/spec.md
 */
function windowState(block) {
	return {
		openStatuses: ids(block?.openStatuses),
		closedReason: text(block?.closedReason),
	}
}

/**
 * The form state for a stored case type.
 *
 * @param {object} caseType The case type as OpenRegister answers it.
 * @return {object} The state: `writable` per ceiling field, `amendment`, `documents`, `withdrawal`.
 * @spec openspec/specs/portal-contribution/spec.md
 */
export function portalStateFrom(caseType = {}) {
	const stored = Array.isArray(caseType?.portalWritable)
		? caseType.portalWritable
		: []
	const writable = {}
	for (const field of WRITABLE_CEILING) {
		writable[field] = writableState(stored.find((row) => row?.field === field))
	}

	return {
		writable,
		amendment: windowState(caseType?.portalAmendmentWindow),
		documents: windowState(caseType?.portalDocumentWindow),
		withdrawal: withdrawalState(caseType?.portalWithdrawal ?? {}),
	}
}

/**
 * The audiences a writable field is offered to: its own, else every portal audience.
 *
 * @param {unknown} audiences The stored audiences.
 * @return {Array<string>} The audiences.
 */
function audiencesOr(audiences) {
	return ids(audiences).length > 0 ? ids(audiences) : [...PORTAL_AUDIENCES]
}

/**
 * The form state of one ceiling field.
 *
 * @param {object|undefined} entry Its stored row, or undefined when it is not writable.
 * @return {object} The state.
 */
function writableState(entry) {
	return {
		enabled: entry !== undefined,
		openStatuses: ids(entry?.openStatuses),
		closedReason: text(entry?.closedReason),
		audiences: entry ? audiencesOr(entry.audiences) : [...PORTAL_AUDIENCES],
	}
}

/**
 * The form state of the withdrawal block.
 *
 * @param {object} withdrawal The stored block.
 * @return {object} The state.
 */
function withdrawalState(withdrawal) {
	return {
		enabled: text(withdrawal.targetStatus) !== '',
		openStatuses: ids(withdrawal.openStatuses),
		targetStatus: text(withdrawal.targetStatus),
		closedReason: text(withdrawal.closedReason),
		confirmText: text(withdrawal.confirmText),
	}
}

/**
 * A property holding a text, or none when the text is empty.
 *
 * @param {string} name The property name.
 * @param {unknown} value The value.
 * @return {object} `{[name]: text}` or `{}`.
 */
function optionalText(name, value) {
	return text(value) !== '' ? { [name]: text(value) } : {}
}

/**
 * The four properties to write for a form state.
 *
 * @param {object} state The state `portalStateFrom` returns, after editing.
 * @return {object} The body of the PATCH.
 * @spec openspec/specs/portal-contribution/spec.md
 */
export function portalPayload(state) {
	const portalWritable = []
	for (const field of WRITABLE_CEILING) {
		const entry = state?.writable?.[field]
		if (entry?.enabled) {
			portalWritable.push(writableRow(field, entry))
		}
	}

	return {
		portalWritable,
		portalAmendmentWindow: windowBlock(state?.amendment),
		portalDocumentWindow: windowBlock(state?.documents),
		portalWithdrawal: withdrawalBlock(state?.withdrawal ?? {}),
	}
}

/**
 * The stored row of one writable field.
 *
 * @param {string} field The field.
 * @param {object} entry Its form state.
 * @return {object} The row.
 */
function writableRow(field, entry) {
	return {
		field,
		audiences: audiencesOr(entry.audiences),
		openStatuses: ids(entry.openStatuses),
		...optionalText('closedReason', entry.closedReason),
	}
}

/**
 * The stored block of an amendment or document window.
 *
 * @param {object|undefined} block Its form state.
 * @return {object} The block.
 */
function windowBlock(block) {
	return {
		openStatuses: ids(block?.openStatuses),
		...optionalText('closedReason', block?.closedReason),
	}
}

/**
 * The stored withdrawal block: empty unless it is enabled and names a target.
 *
 * @param {object} withdrawal Its form state.
 * @return {object} The block.
 */
function withdrawalBlock(withdrawal) {
	if (!withdrawal.enabled || text(withdrawal.targetStatus) === '') {
		return {}
	}
	return {
		openStatuses: ids(withdrawal.openStatuses),
		targetStatus: text(withdrawal.targetStatus),
		...optionalText('closedReason', withdrawal.closedReason),
		...optionalText('confirmText', withdrawal.confirmText),
	}
}

/**
 * Write the Portal section to the case type.
 *
 * OpenRegister runs dossiq's pre-save guard on this write, so a withdrawal the
 * workflow cannot reach comes back as a refusal carrying the sentence.
 *
 * @param {string} id The case type's id.
 * @param {object} state The form state.
 * @return {Promise<object>} The saved case type.
 * @spec openspec/specs/portal-contribution/spec.md
 */
export async function savePortalSettings(id, state) {
	const { data } = await axios.patch(
		generateUrl(
			`/apps/openregister/api/objects/dossiq/caseType/${encodeURIComponent(id)}`,
		),
		portalPayload(state),
	)
	return data?.object ?? data ?? {}
}

/**
 * The ways in a case type admits, as the editor shows them
 * (portal-case-list-declarations D4).
 *
 * An account is the way in for every case type. A case number with an e-mail
 * address stays disabled whatever the case type stored: portaliq does not yet
 * check the address against the case, so admitting it would let anyone who
 * knows a case number read that case. The editor never writes
 * `portalIdentityKind`.
 *
 * @param {object} caseType The case type as OpenRegister stores it.
 * @return {Array<{id: string, checked: boolean, disabled: boolean, reason: string}>} One entry per kind.
 * @spec openspec/specs/portal-contribution/spec.md
 */
export function identityKinds(caseType = {}) {
	const stored = ids(caseType?.portalIdentityKind)
	return [
		{ id: 'account', checked: true, disabled: true, reason: '' },
		{
			id: 'reference',
			checked: stored.includes('reference'),
			disabled: true,
			reason: 'address-not-checked',
		},
	]
}

/**
 * The case type as OpenRegister stores it.
 *
 * @param {string} id The case type's id.
 * @return {Promise<object>} The case type.
 * @spec openspec/specs/portal-contribution/spec.md
 */
export async function readCaseType(id) {
	const { data } = await axios.get(
		generateUrl(
			`/apps/openregister/api/objects/dossiq/caseType/${encodeURIComponent(id)}`,
		),
	)
	return data?.object ?? data ?? {}
}

/**
 * The refusal sentence a save came back with, if it carries one.
 *
 * @param {Error|object} error The rejected request.
 * @return {string} The sentence, or the empty string.
 * @spec openspec/specs/portal-contribution/spec.md
 */
export function refusalSentence(error) {
	const body = error?.response?.data
	return text(body?.errors?.message ?? body?.message ?? '')
}
