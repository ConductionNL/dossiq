/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The rows of a package's Workflows table and its checklist preview (board
 * DqVthSettings, "Workflows, voorbeeldweergave en DSO-toewijzing"): each
 * flow the package installed with its version and whether it runs, and the
 * first active checklist as a phone shows it. Pure, so the admin tab only
 * fetches and draws.
 *
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * Whether a flow row runs: a published flow that is active. A row from before
 * the lifecycle enum carries only `isActive`.
 *
 * @param {object} flow The workflowTemplate object.
 * @return {boolean} Whether it is the active route.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
export function flowIsActive(flow) {
	if (flow?.lifecycleStatus) {
		return flow.lifecycleStatus === 'published' && flow.isActive !== false
	}
	return flow?.isActive === true
}

/**
 * The act a flow row offers: deactivate an active flow, activate (publish) a
 * draft; a deprecated version offers none (a new version starts as a clone).
 *
 * @param {object} flow The workflowTemplate object.
 * @return {''|'activate'|'deactivate'} The act.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
export function flowAct(flow) {
	if (flowIsActive(flow)) {
		return 'deactivate'
	}
	const draft = flow?.lifecycleStatus
		? flow.lifecycleStatus === 'draft'
		: flow?.isDraft === true
	return draft ? 'activate' : ''
}

/**
 * The Workflows table's rows: the package's flows in the order it listed
 * them, each with its title, version and state, for the ids found.
 *
 * @param {Array<{id: string, title?: string}>} listed The flows the package installed.
 * @param {Array<object>} objects The workflowTemplate objects read.
 * @return {Array<{id: string, title: string, version: string, active: boolean, state: string, act: string}>} The rows.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
export function workflowRows(listed, objects) {
	const byId = new Map(
		(Array.isArray(objects) ? objects : []).map((object) => [
			objectIdOf(object),
			object,
		]),
	)
	return (Array.isArray(listed) ? listed : [])
		.map((item) => workflowRow(item, byId))
		.filter(Boolean)
}

/**
 * The id of a read workflowTemplate object, in either of its shapes.
 *
 * @param {object} object The object.
 * @return {string} Its id, '' when it carries none.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
function objectIdOf(object) {
	return String(object?.id ?? object?.['@self']?.id ?? '')
}

/**
 * One listed flow's row, or null when its object was not read.
 *
 * @param {{id: string, title?: string}} item The flow as the package listed it.
 * @param {Map<string, object>} byId The read objects by id.
 * @return {object|null} The row.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
function workflowRow(item, byId) {
	const id = String(item?.id ?? '')
	const flow = byId.get(id)
	return flow ? flowRow(flow, { id, title: item.title }) : null
}

/**
 * The row of a read flow, titled from the flow, else from the listing, else by its id.
 *
 * @param {object} flow The workflowTemplate object.
 * @param {{id: string, title?: string}} listed The flow as the package listed it.
 * @return {object} The row.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
function flowRow(flow, listed) {
	const active = flowIsActive(flow)
	return {
		id: listed.id,
		title: flow.title || listed.title || listed.id,
		version: versionLabel(flow.version),
		active,
		state: active ? t('dossiq', 'Active') : t('dossiq', 'Not active'),
		act: flowAct(flow),
	}
}

/**
 * A flow's version as `v<n>`, or '' when it has no numeric one.
 *
 * @param {string|number|null|undefined} version The stored version.
 * @return {string} The label.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
function versionLabel(version) {
	return Number.isFinite(Number(version)) ? `v${Number(version)}` : ''
}

/**
 * The checklist the phone preview shows: the first active one the package
 * installed, in its listed order, else the first one found.
 *
 * @param {Array<{id: string}>} listed The checklists the package installed.
 * @param {Array<object>} objects The inspectionChecklistTemplate objects read.
 * @return {object|null} The checklist, or null.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
export function previewChecklist(listed, objects) {
	const byId = new Map(
		(Array.isArray(objects) ? objects : []).map((object) => [
			String(object?.id ?? ''),
			object,
		]),
	)
	const found = (Array.isArray(listed) ? listed : [])
		.map((item) => byId.get(String(item?.id ?? '')))
		.filter(Boolean)
	return found.find(checklistIsActive) || found[0] || null
}

/**
 * Whether a checklist is active, by its flag or its status.
 *
 * @param {object} checklist The checklist.
 * @return {boolean} True when it is.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
function checklistIsActive(checklist) {
	return checklist.active === true || checklist.status === 'active'
}

/**
 * The questions of a checklist as the phone lists them: numbered over all its
 * sections in order, each with its answer type, whether it is required, and
 * its help text.
 *
 * @param {object|null} checklist The checklist.
 * @return {Array<{number: number, label: string, kind: string, required: boolean, help: string}>} The questions.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
export function previewQuestions(checklist) {
	const kinds = answerKinds()
	return orderedItems(checklist).map((item, index) => ({
		number: index + 1,
		label: String(item?.label ?? ''),
		kind: kinds[item?.responseType] || String(item?.responseType ?? ''),
		required: item?.required === true,
		help: String(item?.helpText ?? ''),
	}))
}

/**
 * The answer types a checklist question can have, as the phone names them.
 *
 * @return {Object<string, string>} The name by response type.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
function answerKinds() {
	return {
		yes_no_na: t('dossiq', 'yes/no'),
		text: t('dossiq', 'text'),
		getal: t('dossiq', 'number'),
		meerkeuze: t('dossiq', 'choice'),
		photo: t('dossiq', 'photo'),
		meting: t('dossiq', 'measurement'),
	}
}

/**
 * A checklist's items over all its sections, sections and items each by their order.
 *
 * @param {object|null} checklist The checklist.
 * @return {Array<object>} The items.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
function orderedItems(checklist) {
	const sections = Array.isArray(checklist?.sections)
		? [...checklist.sections].sort(byOrder)
		: []
	return sections.flatMap((section) =>
		Array.isArray(section?.items) ? [...section.items].sort(byOrder) : [],
	)
}

/**
 * Compare two sections or items by their `order`, a missing one first.
 *
 * @param {object} a One.
 * @param {object} b The other.
 * @return {number} The comparison.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
function byOrder(a, b) {
	return (Number(a?.order) || 0) - (Number(b?.order) || 0)
}
