/**
 * The registration form buildiq serves for a case type, and what a create writes from it.
 *
 * buildiq answers the app-local leaf `buildiq-registration-form` on the case
 * type object (OpenRegister's integration route); dossiq asks, buildiq never
 * writes the case. The desk asks as the signed-in handler with the
 * `internal` audience (buildiq's form audiences are `client`, `internal` and
 * `supplier`; REQ-OBRF-006) and the `balie` channel; the channel's own forms
 * come first, so `items[0]` is the one this create files under.
 *
 * A channel is a value of the case's own `intakeChannel` enum: buildiq checks
 * a form's channel against the property its `channelProperty` names, so the
 * desk is `balie` here, not the word `desk`. A served channel outside that
 * enum (a form that names no channel property is not checked) is not
 * written, because OpenRegister would refuse the whole case for it.
 *
 * 🔴 OPTIONAL BY DESIGN. Without buildiq, with no form for the case type, or
 * with a read that failed, the answer is null and the case is saved exactly
 * as the manifest form built it. A gemeente must be able to open cases
 * whether or not a form builder is installed or reachable.
 *
 * Hidden presets travel only in `presets[]` (buildiq removes them from
 * `fields[]` so they never reach the page) and are written here, on save.
 * They fill what the handler left empty and never replace an answer the
 * handler gave in the visible form: a value someone typed is the better
 * statement of fact than a default an administrator set for everyone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** The leaf id, equal on both halves so the leaf gate can pair them. */
export const REGISTRATION_FORM_LEAF = 'buildiq-registration-form'

/** The case field the served form's channel is written to. */
export const FIELD_INTAKE_CHANNEL = 'intakeChannel'

/**
 * The values `case.intakeChannel` accepts, as lib/Settings/dossiq_register.json
 * declares them (a vitest keeps the two in step).
 */
export const INTAKE_CHANNELS = Object.freeze([
	'manual',
	'balie',
	'phone',
	'email',
	'post',
	'website',
	'forms',
	'other',
	'zgw-api',
])

/**
 * The schema default of `intakeChannel`: what a form holds when nobody chose,
 * so a served channel may replace it.
 */
export const DEFAULT_INTAKE_CHANNEL = 'manual'

/** Who asks from the desk, and on which channel. */
export const DESK_ASK = Object.freeze({ audience: 'internal', channel: 'balie' })

/**
 * The form buildiq serves for a case type on a channel.
 *
 * @param {string} caseTypeId The chosen case type's id.
 * @param {{audience?: string, channel?: string}} [ask] Who asks, on which channel.
 * @return {Promise<object|null>} The served form (`items[0]`), or null when nothing answers.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export async function fetchServedRegistrationForm(caseTypeId, ask = DESK_ASK) {
	return firstForm(await fetchServedAnswer(caseTypeId, ask))
}

/**
 * Reads of the leaf still in flight, by case type and ask, so the layout and
 * the draft the create dialog asks for on one pick share a single request.
 */
const inFlight = new Map()

/**
 * The leaf's whole answer for a case type on a channel: `{items, drafts, ...}`.
 *
 * @param {string} caseTypeId The chosen case type's id.
 * @param {{audience?: string, channel?: string}} ask Who asks, on which channel.
 * @return {Promise<object|null>} The answer, or null when nothing answers.
 */
function fetchServedAnswer(caseTypeId, ask) {
	if (typeof caseTypeId !== 'string' || caseTypeId === '') {
		return Promise.resolve(null)
	}
	const params = askParams(ask)
	const token = `${caseTypeId}?${new URLSearchParams(params).toString()}`
	if (inFlight.has(token)) {
		return inFlight.get(token)
	}
	const read = axios
		.get(
			generateUrl(
				`/apps/openregister/api/objects/dossiq/caseType/${encodeURIComponent(caseTypeId)}/integrations/${REGISTRATION_FORM_LEAF}`,
			),
			{ params },
		)
		.then(
			({ data }) => (data && typeof data === 'object' ? data : null),
			() => {
				// Not installed (unknown leaf), no access or unreachable: the
				// manifest form stands, as it does on an instance without buildiq.
				return null
			},
		)
		.finally(() => inFlight.delete(token))
	inFlight.set(token, read)
	return read
}

/**
 * The leaf's query: the non-empty `audience` and `channel` of an ask.
 *
 * @param {{audience?: string, channel?: string}} ask Who asks, on which channel.
 * @return {object} The query parameters.
 */
function askParams(ask) {
	const params = {}
	for (const key of ['audience', 'channel']) {
		const value = ask?.[key]
		if (typeof value === 'string' && value !== '') {
			params[key] = value
		}
	}
	return params
}

/**
 * The first served form of a leaf answer.
 *
 * @param {object} data The leaf's `{items, total, ...}` answer.
 * @return {object|null} `items[0]`, or null.
 */
function firstForm(data) {
	const first = Array.isArray(data?.items) ? data.items[0] : null
	return first && typeof first === 'object' ? first : null
}

/**
 * Whether a candidate field holds an answer.
 *
 * @param {unknown} value The field's value.
 * @return {boolean} True when the handler filled it.
 */
function isAnswered(value) {
	if (value === undefined || value === null) {
		return false
	}
	if (typeof value === 'string') {
		return value.trim() !== ''
	}
	return !(Array.isArray(value) && value.length === 0)
}

/**
 * The candidate with what the served form writes on save.
 *
 * Writes each hidden preset where the handler left the field empty, and the
 * form's channel to `intakeChannel` where the handler left it empty or at its
 * schema default. A null form returns the candidate unchanged.
 *
 * @param {object} candidate The case to save.
 * @param {object|null} form The served form, or null.
 * @return {object} The case to save.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function withServedForm(candidate, form) {
	if (!form || typeof form !== 'object') {
		return candidate
	}
	const written = { ...candidate }
	writePresets(written, form.presets)
	writeChannel(written, form.channel)
	return written
}

/**
 * Write each hidden preset onto the candidate where the field is still empty.
 *
 * @param {object} written The candidate being written (mutated).
 * @param {Array<object>|undefined} presets The served presets, when an array.
 * @return {void}
 */
function writePresets(written, presets) {
	for (const preset of Array.isArray(presets) ? presets : []) {
		const key = nameOf(preset, 'field')
		if (key !== '' && presetFills(written, { key, value: preset.value })) {
			written[key] = preset.value
		}
	}
}

/**
 * Whether a preset value may fill a still-empty field.
 *
 * @param {object} written The candidate being written.
 * @param {object} preset The preset to apply.
 * @param {string} preset.key The case field.
 * @param {unknown} preset.value The preset's value.
 * @return {boolean} True when the field is empty and the value is answered and fits.
 */
function presetFills(written, { key, value }) {
	return isAnswered(value) && !isAnswered(written[key]) && fits(key, value)
}

/**
 * Write the form's channel where the candidate has none or still the default.
 *
 * @param {object} written The candidate being written (mutated).
 * @param {unknown} channel The served form's channel.
 * @return {void}
 */
function writeChannel(written, channel) {
	const current = written[FIELD_INTAKE_CHANNEL]
	if (
		fits(FIELD_INTAKE_CHANNEL, channel)
		&& (!isAnswered(current) || current === DEFAULT_INTAKE_CHANNEL)
	) {
		written[FIELD_INTAKE_CHANNEL] = channel
	}
}

/**
 * Whether a value may be written to a case field: `intakeChannel` takes only
 * its enum, every other field is left to the server's own validation.
 *
 * @param {string} key The case field.
 * @param {unknown} value The value to write.
 * @return {boolean} True when the value may be written.
 */
function fits(key, value) {
	if (key !== FIELD_INTAKE_CHANNEL) {
		return true
	}
	return typeof value === 'string' && INTAKE_CHANNELS.includes(value)
}

/**
 * The name an entry of the served form goes by. buildiq names a field and a
 * section by `name` and a preset by `field`; `key` / `id` are read first so a
 * consumer-side shape keeps working.
 *
 * @param {object} entry A served field, section or preset.
 * @param {string} served The property buildiq names it by.
 * @return {string} The name, or ''.
 */
function nameOf(entry, served) {
	for (const prop of ['key', 'id', served]) {
		const value = entry?.[prop]
		if (typeof value === 'string' && value !== '') {
			return value
		}
	}
	return ''
}

/**
 * The first order a served field gets: below every order the case schema
 * authors, so the served fields come before the ones the form leaves out.
 */
export const SERVED_ORDER_FROM = -10000

/**
 * Where the served form puts its fields: the order the administrator arranged
 * and the section each field sits in, as per-field overrides the create
 * dialog lays over the manifest's own (nextcloud-vue `layoutFrom`).
 *
 * The served fields come first, in the served order, each under the label of
 * its section; a field the form does not serve keeps its manifest place after
 * them. A key into an object (`a.b`) is left out, because an override on a
 * dotted key would bring that nested field onto the form.
 *
 * @param {object|null} form The served form, or null.
 * @return {object|null} The overrides by field key, or null when the form serves no fields.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function servedFormLayout(form) {
	const fields = Array.isArray(form?.fields) ? form.fields : []
	const sections = sectionLabels(form?.sections)
	const layout = {}
	fields.forEach((field) => {
		const key = nameOf(field, 'name')
		if (key === '' || key.includes('.') || Object.hasOwn(layout, key)) {
			return
		}
		layout[key] = overrideOf(field, {
			sections,
			index: Object.keys(layout).length,
		})
	})
	return Object.keys(layout).length > 0 ? layout : null
}

/**
 * The layout override of one served field: its order and, when it sits in a
 * known section, that section's label.
 *
 * @param {object} field The served field.
 * @param {object} placement Where the field sits.
 * @param {Map<string, string>} placement.sections The section label per section name.
 * @param {number} placement.index How many fields were placed before this one.
 * @return {{order: number, section?: string}} The override.
 */
function overrideOf(field, { sections, index }) {
	const override = { order: SERVED_ORDER_FROM + index }
	const section =
		typeof field.section === 'string' ? sections.get(field.section) : undefined
	if (section !== undefined) {
		override.section = section
	}
	return override
}

/**
 * The label each served section goes by, keyed by the section's name.
 *
 * @param {Array<object>|undefined} list The served sections, when an array.
 * @return {Map<string, string>} The label per section name (the name when unlabelled).
 */
function sectionLabels(list) {
	const sections = new Map()
	for (const section of Array.isArray(list) ? list : []) {
		const id = nameOf(section, 'name')
		if (id !== '') {
			sections.set(id, labelOr(section.label, id))
		}
	}
	return sections
}

/**
 * A label when it is a non-empty string, otherwise the fallback.
 *
 * @param {unknown} label The served label.
 * @param {string} fallback The name to use instead.
 * @return {string} The label or the fallback.
 */
function labelOr(label, fallback) {
	return typeof label === 'string' && label !== '' ? label : fallback
}

/**
 * The create dialog's `layoutFrom` handler: the served layout of the picked
 * case type, or null (the manifest form stands) when nothing answers.
 *
 * @param {string} caseTypeId The picked case type's id.
 * @return {Promise<object|null>} The overrides by field key, or null.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export async function caseTypeServedLayout(caseTypeId) {
	return servedFormLayout(await fetchServedRegistrationForm(caseTypeId))
}

/**
 * The caller's newest draft of the served form, as the create dialog offers
 * it (nextcloud-vue `draftFrom`): `{values, updated}`, or null.
 *
 * buildiq answers only the caller's own drafts beside the form; a draft of
 * another form is left out. The driving `caseType` and keys into an object
 * (`a.b`) are not offered, so restoring never changes the picked type or
 * brings a nested field onto the form.
 *
 * @param {object|null} answer The leaf's `{items, drafts}` answer.
 * @return {{values: object, updated: string}|null} The draft to offer, or null.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function servedDraft(answer) {
	const form = firstForm(answer)
	if (form === null || nameOrEmpty(form.id) === '') {
		return null
	}
	const newest = newestDraftOf(answer?.drafts, form.id)
	if (newest === null) {
		return null
	}
	const values = offeredDraftValues(newest.values)
	return Object.keys(values).length > 0
		? { values, updated: newest.updated }
		: null
}

/**
 * A value when it is a string, otherwise the empty string.
 *
 * @param {unknown} value Anything.
 * @return {string} The string, or ''.
 */
function nameOrEmpty(value) {
	return typeof value === 'string' ? value : ''
}

/**
 * Whether a served draft belongs to the form and carries a values object.
 *
 * @param {object|null|undefined} draft One entry of the leaf's `drafts`.
 * @param {string} formId The served form's id.
 * @return {boolean} True when the draft can be offered.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
function isDraftOfForm(draft, formId) {
	if (
		!draft
		|| typeof draft !== 'object'
		|| String(draft.registrationFormId ?? '') !== formId
	) {
		return false
	}
	return isValuesObject(draft.values)
}

/**
 * Whether a value is a plain values object (not null, not an array).
 *
 * @param {unknown} value The draft's values.
 * @return {boolean} True for a non-array object.
 */
function isValuesObject(value) {
	return Boolean(value) && typeof value === 'object' && !Array.isArray(value)
}

/**
 * The newest draft of the form among the served drafts, by `updatedAt`.
 *
 * @param {Array<object>|undefined} drafts The leaf's `drafts`, when an array.
 * @param {string} formId The served form's id.
 * @return {{values: object, updated: string}|null} The newest draft, or null.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
function newestDraftOf(drafts, formId) {
	let newest = null
	for (const draft of Array.isArray(drafts) ? drafts : []) {
		if (isDraftOfForm(draft, formId)) {
			newest = newerDraft(newest, {
				values: draft.values,
				updated: nameOrEmpty(draft.updatedAt),
			})
		}
	}
	return newest
}

/**
 * The later of two offered drafts; the first one wins a tie.
 *
 * @param {{values: object, updated: string}|null} current The newest so far.
 * @param {{values: object, updated: string}} candidate The draft to compare.
 * @return {{values: object, updated: string}} The newer of the two.
 */
function newerDraft(current, candidate) {
	return current === null || candidate.updated > current.updated
		? candidate
		: current
}

/**
 * The answered top-level values of a draft, without the driving `caseType`.
 *
 * @param {object} draftValues The draft's values.
 * @return {object} The values the create dialog may restore.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
function offeredDraftValues(draftValues) {
	const values = {}
	for (const [key, value] of Object.entries(draftValues)) {
		if (key !== 'caseType' && !key.includes('.') && isAnswered(value)) {
			values[key] = value
		}
	}
	return values
}

/**
 * The create dialog's `draftFrom` handler: the caller's draft of the form
 * served for the picked case type, or null when there is none.
 *
 * @param {string} caseTypeId The picked case type's id.
 * @return {Promise<{values: object, updated: string}|null>} The draft, or null.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export async function caseTypeServedDraft(caseTypeId) {
	return servedDraft(await fetchServedAnswer(caseTypeId, DESK_ASK))
}
