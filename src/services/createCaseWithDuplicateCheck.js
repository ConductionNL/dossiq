/**
 * File a case, after asking whether one like it already exists.
 *
 * Registered as the `new-case` action's `createOverride`, so it owns the persist
 * where `objectStore.saveObject` used to. That seam is the one the library
 * offers: the create dialog is `CnAdvancedFormDialog`, mounted by
 * `CnActionButtons`, and dossiq cannot reach inside it to disable its Create
 * button or to draw a panel between its fields.
 *
 * 🔴 SO THE WARNING LANDS ON THE PRESS, NOT ON THE KEYSTROKE, AND THE SPEC ASKS
 * FOR THE KEYSTROKE. What the handler gets is the same decision at the same
 * moment: the case does not exist yet, the matches are named, and Cancel goes
 * back to the form with everything still typed. What they do not get is a Create
 * button that greys out while they type. Closing that gap is a
 * `@conduction/nextcloud-vue` change (a `beforeConfirm` hook on the form dialog),
 * not a dossiq one, and it is filed as such rather than worked around here with
 * a second form dossiq would then have to keep in step with the manifest.
 *
 * Nothing is compared here. OpenRegister scores the candidate, dossiq's own
 * `DuplicatePolicy` says what the case type does about it, and this function
 * renders the two answers and carries the handler's decision into the write.
 * The write is refused server-side when it should be, so a caller that skips
 * this path entirely is refused all the same.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md
 */

import {
	candidateWithoutBlanks,
	duplicateAffordances,
	openDuplicateWarning,
	useObjectStore,
} from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { checkForDuplicates, fetchMatchedCases } from './duplicateCheckApi.js'
import { initiatorChoice } from './initiatorSearch.js'
import { fetchIntakeRequirements } from './intakeTriageApi.js'
import {
	fetchServedRegistrationForm,
	withServedForm,
} from './servedRegistrationForm.js'

/** The case field carrying why a case was filed over a warning. */
export const FIELD_REASON = 'duplicateOverrideReason'

/** The case field listing what it was filed over. */
export const FIELD_OVER = 'duplicateOverrideOf'

/**
 * The headline of the duplicate warning, by the number of matches.
 *
 * @param {number} count How many open cases look alike.
 * @return {string} The headline.
 */
function duplicateHeadline(count) {
	return n(
		'dossiq',
		'%n open case looks like this one.',
		'%n open cases look like this one.',
		count,
	)
}

/**
 * Ask the handler what to do about the matches, in the library's duplicate
 * warning, worded for a case. It is mounted from code because the create
 * flow is the library's create-override, not a page that hosts a dialog.
 *
 * @param {object} state What to show.
 * @param {Array<object>} state.matches The scored matches.
 * @param {Array<object>} state.cases The matched cases that could be read.
 * @param {string} state.policy What the case type declared.
 * @param {boolean} state.mayOverride Whether this account may file anyway.
 * @return {Promise<{reason: string, over: Array<string>}|null>} The decision, or null.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md
 */
export function askAboutDuplicates(state) {
	return openDuplicateWarning({
		matches: state.matches,
		records: state.cases,
		policy: state.policy,
		mayOverride: state.mayOverride,
		recordUrl: '/apps/dossiq/cases/{uuid}',
		rowMeta: duplicateRowMeta(),
		...duplicateWarningTexts(),
		fieldLabels: duplicateFieldLabels(),
		headline: duplicateHeadline(state.matches.length),
	})
}

/**
 * The row meta templates, richest first.
 *
 * @return {Array<string>} The templates.
 */
function duplicateRowMeta() {
	return [
		t(
			'dossiq',
			'{identifier} · {caseType.title} · {initiatorDisplayName} · received {receivedAt|date}',
		),
		'{identifier} · {caseType.title}',
		'{identifier}',
	]
}

/**
 * The words of the duplicate warning, worded for a case.
 *
 * @return {object} The texts.
 */
function duplicateWarningTexts() {
	return {
		...duplicateWarningTextsPart1(),
		...duplicateWarningTextsPart2(),
	}
}

/**
 * Part of what duplicateWarningTexts returns.
 *
 * @return {object} The part.
 */
function duplicateWarningTextsPart1() {
	return {
		matchedText: t('dossiq', 'Found on {fields} ({percentage}%)'),
		eyebrow: t('dossiq', 'New case · possible duplicate'),
		reasonHint: t(
			'dossiq',
			'The case type asks for a reason. The reason is written on the new case.',
		),
		footnote: t(
			'dossiq',
			'If the case type does not allow a second case, File it anyway is not offered: open the case it matches or ask a coordinator. Cancel takes you back to the form, with everything you filled in still there.',
		),
		title: t('dossiq', 'This case may already exist'),
	}
}

/**
 * Part of what duplicateWarningTexts returns.
 *
 * @return {object} The part.
 */
function duplicateWarningTextsPart2() {
	return {
		blockedText: t(
			'dossiq',
			'This case type does not let the same case be filed twice. Open the case it matches, or ask a coordinator.',
		),
		reasonLabel: t('dossiq', 'Why file this case anyway'),
		continueLabel: t('dossiq', 'File it anyway'),
	}
}

/**
 * The labels of the fields a match is found on.
 *
 * @return {Record<string, string>} The labels by field.
 */
function duplicateFieldLabels() {
	return {
		requester: t('dossiq', 'Requester'),
		title: t('dossiq', 'Subject'),
		permitApplicationRef: t('dossiq', 'Permit reference'),
		caseType: t('dossiq', 'Case type'),
	}
}

/**
 * What the case type says about duplicates, for the case type just chosen.
 *
 * Reuses the intake requirements read the create flow already has, so choosing
 * a case type asks one question rather than two. A read that failed answers the
 * default, which is `warn`: the write path is what refuses, and it does not
 * depend on this call.
 *
 * @param {string} caseTypeId The chosen case type.
 * @return {Promise<{policy: string, mayOverride: boolean}>} The declaration.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md
 */
export async function duplicatePolicyFor(caseTypeId) {
	// fetchIntakeRequirements answers the normalised declaration already. A
	// second normalisation reads `duplicatePolicy` (now the string 'block') as
	// the raw `{ policy }` block and turned every block into warn.
	const declaration = await fetchIntakeRequirements(caseTypeId)

	return {
		policy: declaration.duplicatePolicy,
		mayOverride: declaration.mayOverrideDuplicates,
	}
}

/**
 * The form's payload with the picked party as the fields a case carries for
 * its requester. The form's `requesterChoice` never reaches the case, and a
 * contact with no party in OpenRegister leaves `requester` out: the field holds
 * uuids, and the projection names the contact.
 *
 * @param {object} payload The form's payload.
 * @return {Promise<object>} The case to save.
 * @spec openspec/specs/initiator-selection/spec.md
 */
async function withRequester(payload) {
	const { requesterChoice, ...fields } = payload
	if (!requesterChoice) {
		return fields
	}
	const candidate = {
		...fields,
		...(await initiatorChoice(requesterChoice.source, requesterChoice.row)),
	}
	if (!candidate.requester) {
		delete candidate.requester
	}
	return candidate
}

/**
 * The create-override itself.
 *
 * @param {object} payload The form's values.
 * @param {object} context The library's `{ register, schema, type }`.
 * @return {Promise<object>} The saved case.
 * @throws {Error} When the handler cancelled, so the dialog stays open.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export async function createCaseWithDuplicateCheck(payload, context) {
	// 🔴 THE LIBRARY'S STORE, NOT DOSSIQ'S. `CnActionButtons` resolved
	// `context.type` against `useObjectStore()` from
	// `@conduction/nextcloud-vue` (pinia id `conduction-objects`), and dossiq's
	// own store is a SECOND store under the id `object` with its own type
	// registry. Saving the library's type through dossiq's store is a lookup in
	// the wrong registry, which answers "not registered" rather than failing
	// somewhere a reader would look.
	const store = useObjectStore()
	const type = context?.type || 'case'
	// The form buildiq serves for the case type (if any) is read beside the
	// requester, so filing waits on one round trip, not two.
	const [withParty, served] = await Promise.all([
		withRequester(payload),
		fetchServedRegistrationForm(payload?.caseType),
	])
	const candidate = withServedForm(withParty, served)
	const verdict = await duplicateVerdict(candidate)
	if (verdict.affordances.show === false) {
		return store.saveObject(type, candidate)
	}

	return store.saveObject(type, withDecision(candidate, await decisionOn(verdict)))
}

/**
 * What OpenRegister found like the candidate, what its case type says about it, and what the warning may offer.
 *
 * @param {object} candidate The case to file.
 * @return {Promise<{matches: Array<object>, policy: {policy: string, mayOverride: boolean}, affordances: object}>} The verdict.
 */
async function duplicateVerdict(candidate) {
	const [{ matches, checked }, policy] = await Promise.all([
		checkForDuplicates(candidateWithoutBlanks(candidate)),
		duplicatePolicyFor(candidate.caseType),
	])
	const affordances = duplicateAffordances({
		matches,
		checked,
		policy: policy.policy,
		mayOverride: policy.mayOverride,
	})

	return { matches, policy, affordances }
}

/**
 * The handler's decision about the matches, after reading the matched cases.
 *
 * @param {{matches: Array<object>, policy: {policy: string, mayOverride: boolean}}} verdict The verdict.
 * @return {Promise<{reason: string, over: Array<string>}>} The decision.
 * @throws {Error} When the handler cancelled, so the dialog stays open.
 */
async function decisionOn(verdict) {
	const cases = await fetchMatchedCases(verdict.matches.map((match) => match.uuid))
	const decision = await askAboutDuplicates({
		matches: verdict.matches,
		cases,
		policy: verdict.policy.policy,
		mayOverride: verdict.policy.mayOverride,
	})
	if (decision === null) {
		// The library turns a throw into the dialog's error line and keeps the
		// form open with everything still typed, which is what Cancel means
		// here: go back and look at the case that already exists.
		throw new Error(t('dossiq', 'The case was not filed.'))
	}
	return decision
}

/**
 * The candidate carrying why it was filed over a warning, and what it was filed over.
 *
 * @param {object} candidate The case to file.
 * @param {{reason: string, over: Array<string>}} decision The handler's decision.
 * @return {object} The case to save.
 */
function withDecision(candidate, decision) {
	if (decision.reason !== '') {
		candidate[FIELD_REASON] = decision.reason
	}
	candidate[FIELD_OVER] = decision.over
	return candidate
}
