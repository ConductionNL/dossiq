/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * What to tell the person when a case write was refused: the server's own
 * sentence, or a plain try-again when it gave none.
 *
 * @param {Error} err The failure.
 * @return {string} The sentence to show.
 *
 * @spec exclude shared message helper, no behaviour of its own
 */
export function refusalSentence(err) {
	const refusal = String(err?.response?.data?.message ?? '')
	return refusal !== '' ? refusal : t('dossiq', 'This did not work. Try again.')
}

/**
 * The message a refused call carries (`message`, else `error`), else the fallback.
 *
 * @param {Error} e The axios error.
 * @param {string} fallback What to say when the server said nothing.
 * @return {string}
 *
 * @spec exclude shared message helper, no behaviour of its own
 */
export function refusalOf(e, fallback) {
	return e?.response?.data?.message || e?.response?.data?.error || fallback
}
