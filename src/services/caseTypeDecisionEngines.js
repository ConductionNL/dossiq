/**
 * Which engine renders each decision a case type issues, read and written.
 *
 * A case type's `decisionDocuments` holds, per kind of decision, the template
 * it is written from and the `engine` that renders it: `filinq` (the default)
 * or `vendor:<source>` for a document vendor reached through integriq
 * (decision 153). The engines on offer are the ones filinq reports at
 * `GET /apps/filinq/api/templates/engines`: filinq itself and one per active
 * vendor source. Kept pure apart from the two requests, so the shapes are
 * tested without mounting anything.
 *
 * A stored engine filinq no longer reports stays visible and selected, marked
 * unavailable, so opening and saving the editor never changes it silently.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The engine a decision renders with when it names none.
 *
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
 */
export const DEFAULT_ENGINE = 'filinq'

/** The shape the register fragment allows for an engine. */
const ENGINE_PATTERN = /^(filinq|vendor:[a-z0-9][a-z0-9_-]*)$/

/**
 * A string, trimmed, or the empty string.
 *
 * @param {unknown} value The value.
 * @return {string} The text.
 */
function text(value) {
	return typeof value === 'string' ? value.trim() : ''
}

/**
 * The engines filinq reports, or null when filinq did not answer.
 *
 * @return {Promise<Array<{id: string, name: string, type: string}>|null>} The engines.
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
 */
export async function fetchEngines() {
	try {
		const { data } = await axios.get(
			generateUrl('/apps/filinq/api/templates/engines'),
		)
		return enginesFrom(data)
	} catch {
		return null
	}
}

/**
 * The engines in filinq's answer, keeping only well-formed ids.
 *
 * @param {object} answer The answer: `{results: [{id, name, type}]}`.
 * @return {Array<{id: string, name: string, type: string}>|null} The engines, null for an answer without a list.
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
 */
export function enginesFrom(answer) {
	if (!Array.isArray(answer?.results)) {
		return null
	}
	const out = []
	for (const row of answer.results) {
		const id = text(row?.id)
		if (ENGINE_PATTERN.test(id) && !out.some((engine) => engine.id === id)) {
			out.push({ id, name: text(row?.name) || id, type: text(row?.type) })
		}
	}
	return out
}

/**
 * One editor row per kind of decision the case type issues.
 *
 * @param {object} caseType The case type as OpenRegister answers it.
 * @return {Array<{kind: string, label: string, template: string, engine: string}>} The rows, by kind.
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
 */
export function decisionRowsFrom(caseType = {}) {
	const documents = caseType?.decisionDocuments
	if (
		documents === null
		|| typeof documents !== 'object'
		|| Array.isArray(documents)
	) {
		return []
	}
	return Object.keys(documents)
		.sort()
		.map((kind) => {
			const entry = documents[kind] ?? {}
			return {
				kind,
				label: text(entry.decisionKind) || kind,
				template: text(entry.template),
				engine: text(entry.engine) || DEFAULT_ENGINE,
			}
		})
}

/**
 * The engines a row may choose: what filinq reports, plus the row's stored
 * engine when filinq does not report it (marked unavailable).
 *
 * Without an answer from filinq only `filinq` and the stored engine are
 * offered: a vendor engine cannot be checked, so none is invented.
 *
 * @param {Array<object>|null} engines What filinq reports, null when it did not answer.
 * @param {string} stored The row's engine.
 * @return {Array<{id: string, name: string, available: boolean}>} The choices.
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
 */
export function engineOptions(engines, stored = DEFAULT_ENGINE) {
	const reported = Array.isArray(engines)
		? engines.map((engine) => ({
				id: engine.id,
				name: engine.name,
				available: true,
			}))
		: [{ id: DEFAULT_ENGINE, name: 'Filinq', available: Array.isArray(engines) }]
	const current = text(stored) || DEFAULT_ENGINE
	if (!reported.some((option) => option.id === current)) {
		reported.push({ id: current, name: current, available: false })
	}
	return reported
}

/**
 * The PATCH body: the stored `decisionDocuments` with each row's template and
 * engine, every other key of each kind kept as stored.
 *
 * @param {object} caseType The case type as read.
 * @param {Array<{kind: string, template: string, engine: string}>} rows The edited rows.
 * @return {{decisionDocuments: object}} The body.
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
 */
export function decisionDocumentsPayload(caseType, rows) {
	const stored = caseType?.decisionDocuments ?? {}
	const out = {}
	for (const kind of Object.keys(stored)) {
		out[kind] = { ...stored[kind] }
	}
	for (const row of rows) {
		const engine = text(row.engine) || DEFAULT_ENGINE
		if (!ENGINE_PATTERN.test(engine)) {
			throw new Error(
				`Engine "${engine}" is neither filinq nor vendor:<source>`,
			)
		}
		const entry = { ...(out[row.kind] ?? {}), engine }
		const template = text(row.template)
		if (template !== '') {
			entry.template = template
		} else {
			delete entry.template
		}
		out[row.kind] = entry
	}
	return { decisionDocuments: out }
}

/**
 * Write the rows onto the case type.
 *
 * @param {string} id The case type id.
 * @param {object} caseType The case type as read.
 * @param {Array<object>} rows The edited rows.
 * @return {Promise<object>} The case type as stored.
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
 */
export async function saveDecisionEngines(id, caseType, rows) {
	const { data } = await axios.patch(
		generateUrl(
			`/apps/openregister/api/objects/dossiq/caseType/${encodeURIComponent(id)}`,
		),
		decisionDocumentsPayload(caseType, rows),
	)
	return data?.object ?? data ?? {}
}
