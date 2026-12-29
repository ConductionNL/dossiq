/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Withdrawing a case type from New case, and restoring it, from a row of the
 * Case types list (dossiq#5834). The server act already exists
 * (CaseTypeRetirementService, /api/starter/case-types/{id}/retire|restore);
 * these are the row handlers that call it, kept out of `registry.js` so they
 * can be tested without mounting the app.
 *
 * A FUNCTION handler, because an index row action can only be `navigate`,
 * `open-page` or a handler name: `api-call` is not in the row dispatcher's
 * vocabulary. The server decides whether the act is allowed (a draft or an
 * already withdrawn case type is refused with 409); the refusal reads in words.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */

import { dispatchObjectsChanged } from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { restoreCaseType, retireCaseType } from '../services/starterApi.js'

/**
 * Why the server refused, in words.
 *
 * @param {string} reason The refusal code the service answers with.
 * @return {string} The sentence.
 */
export function refusalText(reason) {
	const texts = {
		is_draft: t(
			'dossiq',
			'A draft takes no cases yet, so there is nothing to withdraw.',
		),
		already_retired: t('dossiq', 'This case type is already withdrawn.'),
		not_retired: t(
			'dossiq',
			'This case type is not withdrawn, so there is nothing to restore.',
		),
		not_found: t('dossiq', 'This case type no longer exists.'),
	}
	return texts[reason] ?? t('dossiq', 'This did not work. Try again.')
}

/**
 * @param {object} item The row.
 * @return {string} The case type's id, or ''.
 */
function caseTypeId(item) {
	return String(item?.id ?? item?.['@self']?.id ?? '')
}

/**
 * Tell the open lists the case type changed, so the Status column follows.
 *
 * @param {string} id The case type's id.
 * @return {void}
 */
function announce(id) {
	dispatchObjectsChanged({ register: 'dossiq', schema: 'caseType', id })
	emit('cn:page:refresh')
}

/**
 * Run one act and say how it went.
 *
 * @param {object} item The row.
 * @param {{act: (id: string) => Promise<object>, done: (title: string) => string}} how
 *   The service call and the success sentence.
 * @return {Promise<boolean>} True when the server took the act.
 */
async function run(item, { act, done }) {
	const id = caseTypeId(item)
	if (id === '') {
		return false
	}
	try {
		await act(id)
		showSuccess(done(String(item?.title ?? '')))
		announce(id)
		return true
	} catch (err) {
		showError(refusalText(refusalReason(err)))
		return false
	}
}

/**
 * The reason the server gave for refusing an act, or ''.
 *
 * @param {unknown} err The thrown error.
 * @return {string} The reason.
 */
function refusalReason(err) {
	return String(err?.response?.data?.reason ?? '')
}

/**
 * Row action: take a case type out of New case. Its running cases stay
 * readable and can be finished.
 *
 * @param {{item: object}} scope The row the action was used on.
 * @return {Promise<boolean>} True when withdrawn.
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */
export function withdrawCaseType({ item }) {
	return run(item, {
		act: retireCaseType,
		done: (title) =>
			t(
				'dossiq',
				'{title} is withdrawn. It no longer appears under New case; its running cases stay readable and can be finished.',
				{ title: title || t('dossiq', 'The case type') },
				undefined,
				{ escape: false },
			),
	})
}

/**
 * Row action: offer a withdrawn case type under New case again.
 *
 * @param {{item: object}} scope The row the action was used on.
 * @return {Promise<boolean>} True when restored.
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */
export function restoreWithdrawnCaseType({ item }) {
	return run(item, {
		act: restoreCaseType,
		done: (title) =>
			t(
				'dossiq',
				'{title} is restored and appears under New case again.',
				{ title: title || t('dossiq', 'The case type') },
				undefined,
				{ escape: false },
			),
	})
}
