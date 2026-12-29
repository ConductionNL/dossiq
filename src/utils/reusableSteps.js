/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Deleting a reusable process step from the Reusable steps list (dossiq#5840).
 * The server act exists (ReusableProcessStepService::delete, DELETE
 * /api/starter/steps/{id}) and refuses a step a case type still uses; this row
 * handler calls it so that refusal is kept, where the list's built-in Delete
 * would remove the object straight from OpenRegister. Kept out of
 * `registry.js` so it can be tested without mounting the app.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
 */

import { dispatchObjectsChanged } from '@conduction/nextcloud-vue'
import { showConfirmation, showError, showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { deleteStep } from '../services/starterApi.js'

/**
 * Why the server refused, in words.
 *
 * @param {object} answer The server's answer (`reason`, `usedBy`).
 * @param {string} name The step's name.
 * @return {string} The sentence.
 */
export function deleteRefusalText(answer, name) {
	const reason = String(answer?.reason ?? '')
	if (reason === 'in_use') {
		return t(
			'dossiq',
			'Not deleted: {name} is used by {caseType}. Take the step out there first.',
			{ name, caseType: String(answer?.usedBy ?? '') },
			undefined,
			{ escape: false },
		)
	}
	if (reason === 'not_found') {
		return t('dossiq', 'This step no longer exists.')
	}
	return t('dossiq', 'This did not work. Try again.')
}

/**
 * Ask in a Nextcloud dialog whether to delete; closing the dialog counts as no.
 *
 * @param {string} question The question to show.
 * @return {Promise<boolean>} True when the user confirmed.
 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
 */
async function askToDelete(question) {
	try {
		return await showConfirmation({
			name: t('dossiq', 'Delete step'),
			text: question,
			labelConfirm: t('dossiq', 'Delete'),
			labelReject: t('dossiq', 'Cancel'),
			severity: 'warning',
		})
	} catch {
		return false
	}
}

/**
 * Row action: delete a reusable step, unless a case type still uses it.
 *
 * @param {{item: object}} scope The row the action was used on.
 * @param {(question: string) => boolean|Promise<boolean>} [confirmFn] Asks before deleting; defaults to a Nextcloud confirmation dialog.
 * @return {Promise<boolean>} True when deleted.
 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
 */
export async function deleteReusableStep({ item }, confirmFn = askToDelete) {
	const id = stepIdOf(item)
	if (id === '') {
		return false
	}
	const name = String(item?.name ?? '')
	if (
		!(await confirmFn(
			t('dossiq', 'Delete the reusable step {name}?', { name }, undefined, {
				escape: false,
			}),
		))
	) {
		return false
	}
	return deleteConfirmedStep(id, name)
}

/**
 * The id of a step row: its own, else its `@self` id; '' without one.
 *
 * @param {object} item The row.
 * @return {string} The id.
 */
function stepIdOf(item) {
	return String(item?.id ?? item?.['@self']?.id ?? '')
}

/**
 * Delete a step the admin confirmed, and say how it went.
 *
 * @param {string} id The step's id.
 * @param {string} name The step's name, for the refusal sentence.
 * @return {Promise<boolean>} True when it was deleted.
 */
async function deleteConfirmedStep(id, name) {
	try {
		await deleteStep(id)
		showSuccess(t('dossiq', 'Step deleted.'))
		dispatchObjectsChanged({ register: 'dossiq', schema: 'reusableStep', id })
		emit('cn:page:refresh')
		return true
	} catch (err) {
		showError(deleteRefusalText(err?.response?.data, name))
		return false
	}
}
