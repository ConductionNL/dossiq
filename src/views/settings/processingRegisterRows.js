// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The three rows of board DqAdminAdvanced 'Verwerkingen (FG)', worked out from
 * what OpenRegister and dossiq answer (admin-processing-register).
 *
 * Pure functions, so the page only fetches and the counting is tested on its own.
 *
 * @spec openspec/changes/admin-processing-register/specs/admin-data-access/spec.md
 */

/**
 * The codes of the processing activities dossiq contributes to OpenRegister's
 * register, as lib/Settings/verwerkingsactiviteiten.json lists them and
 * SeedVerwerkingsactiviteiten upserts them. Limits the catalogue row to dossiq.
 */
export const DOSSIQ_ACTIVITY_CODES = [
	'zaakafhandeling',
	'behandelen-omgevingsvergunning',
	'behandelen-bezwaarschrift',
	'behandelen-woo-verzoek',
	'behandelen-klacht',
	'klantcontact-registratie',
	'zaak-archivering',
]

/**
 * The status OpenRegister gives an activity the DPO has confirmed.
 */
export const CONFIRMED_STATUS = 'published'

/**
 * Dossiq's activities among those OpenRegister answered.
 *
 * @param {Array<object>} activities The register's activities.
 * @return {{total: number, confirmed: number, lastChanged: string|null}} The catalogue's state.
 * @spec openspec/changes/admin-processing-register/specs/admin-data-access/spec.md#requirement-the-processing-register-shows-the-dpos-three-rows-req-fg-001
 */
export function catalogueState(activities) {
	const ours = (Array.isArray(activities) ? activities : [])
		.filter((activity) => DOSSIQ_ACTIVITY_CODES.includes(activity?.code))
	const changed = ours
		.map((activity) => activity.updated || activity.created || null)
		.filter(Boolean)
		.sort()
	return {
		total: ours.length,
		confirmed: ours.filter((activity) => activity.status === CONFIRMED_STATUS).length,
		lastChanged: changed.length > 0 ? changed[changed.length - 1] : null,
	}
}

/**
 * The case types that name no processing activity, so their cases are logged
 * under none: the processing still to classify.
 *
 * @param {Array<object>} caseTypes Dossiq's case types.
 * @return {Array<object>} The case types without an activity.
 * @spec openspec/changes/admin-processing-register/specs/admin-data-access/spec.md#requirement-the-processing-register-shows-the-dpos-three-rows-req-fg-001
 */
export function unclassifiedCaseTypes(caseTypes) {
	return (Array.isArray(caseTypes) ? caseTypes : [])
		.filter((caseType) => typeof caseType?.verwerkingsactiviteit !== 'string' || caseType.verwerkingsactiviteit.trim() === '')
}
