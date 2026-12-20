/**
 * Marking a case read or unread from a list row.
 *
 * Kept out of `registry.js` for the reason `caseClaim.js` gives: that file
 * imports every surviving custom page and tab, so importing it in a unit test
 * pulls the whole component tree in behind one function. The `kind: 'handler'`
 * entries are still declared there, which is what the manifest resolves
 * against.
 *
 * An index row action can only be `navigate`, `open-page` or a handler NAME
 * out of this registry. `api-call` is not in the row dispatcher's vocabulary
 * at all, so a declarative entry would render a menu item that does nothing
 * when clicked.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-management/spec.md
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { markRead, markUnread } from '../services/readStateApi.js'
import { announceCasesChanged } from './casesChanged.js'

/**
 * The case uuid of a list row.
 *
 * @param {object} item The row.
 * @return {string} The uuid, or the empty string when the row carries none.
 */
function caseIdOf(item) {
	return String(item?.id ?? item?.['@self']?.id ?? '')
}

/**
 * The signal the case lists listen for, so a row that changed repaints.
 *
 * The read state is not a field of the case, so no object-changed event
 * carries it and the row would keep its old badge until the next navigation.
 */

/**
 * Row-action handler: put this case back to unread.
 *
 * @param {{actionId: string, item: object}} scope The row the action was used on.
 * @return {Promise<void>}
 *
 * @spec openspec/specs/case-management/spec.md
 */
export async function markCaseUnread({ item }) {
	await markCase(item, {
		write: markUnread,
		done: t('dossiq', 'You will see this as unread again.'),
	})
}

/**
 * Row-action handler: mark this case read without opening it.
 *
 * The same write the case page makes on open, offered from the list, because a
 * handler reading a queue of four hundred knows which rows they do not need to
 * open. It clears the notifications about the case as well: there is one act,
 * and a dossiq-side dismissal beside it would be a second answer to whether
 * somebody has dealt with this.
 *
 * @param {{actionId: string, item: object}} scope The row the action was used on.
 * @return {Promise<void>}
 *
 * @spec openspec/specs/case-management/spec.md
 */
export async function markCaseRead({ item }) {
	await markCase(item, {
		write: markRead,
		done: t('dossiq', 'You have marked this case read.'),
	})
}

/**
 * Write one read state for the row's case, then say so or show the refusal.
 *
 * @param {object} item The row the action was used on.
 * @param {{write: function(string): Promise, done: string}} act The write, and what to say once it landed.
 * @return {Promise<void>}
 *
 * @spec openspec/specs/case-management/spec.md
 */
async function markCase(item, act) {
	const caseId = caseIdOf(item)
	if (caseId === '') {
		return
	}

	try {
		await act.write(caseId)
		showSuccess(act.done)
		announceCasesChanged(caseId)
	} catch (err) {
		showError(refusalOf(err))
	}
}

/**
 * What to show when a read-state write was refused: the platform's own
 * sentence, or a plain try-again when it gave none.
 *
 * @param {Error} err The failure.
 * @return {string} The sentence to show.
 *
 * @spec openspec/specs/case-management/spec.md
 */
function refusalOf(err) {
	const refusal = String(err?.response?.data?.message ?? '')
	return refusal !== '' ? refusal : t('dossiq', 'This did not work. Try again.')
}
