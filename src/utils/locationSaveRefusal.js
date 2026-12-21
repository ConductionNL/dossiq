/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Why saving a location was refused, as the banner board DqCaseLocation draws
 * above the buttons: an address the BAG does not know, a BAG check that could
 * not run, or the server's own sentence for anything else.
 *
 * @spec openspec/specs/bag-location-save-validation/spec.md
 */

import { translate as t } from '@nextcloud/l10n'
import { dialogNotice } from './dialogNotice.js'

/**
 * The notice for an address the BAG does not know, naming it when we have its id.
 *
 * @param {string} id The address designation, or ''.
 * @return {object} The notice.
 */
function unknownAddressNotice(id) {
	return dialogNotice(
		'error',
		t('dossiq', 'Save refused: this address is not in the BAG'),
		unknownAddressText(id),
	)
}

/**
 * The text of the unknown address notice, naming the designation when there is one.
 *
 * @param {string} id The address designation, or ''.
 * @return {string} The text.
 */
function unknownAddressText(id) {
	if (id === '') {
		return t(
			'dossiq',
			'The address was not found. Choose an address from the list or check the house number.',
		)
	}
	return t(
		'dossiq',
		'Address designation {id} was not found. Choose an address from the list or check the house number.',
		{ id },
	)
}

/**
 * The notice for one refused save.
 *
 * @param {object|undefined} body The error response body.
 * @return {object} The notice.
 * @spec openspec/specs/bag-location-save-validation/spec.md
 */
export function locationSaveRefusal(body) {
	const code = String(body?.code ?? '')
	if (code === 'bag-address-unknown') {
		return unknownAddressNotice(String(body?.addressId ?? ''))
	}
	return code === 'bag-check-unavailable'
		? checkUnavailableNotice()
		: unsavedNotice(body)
}

/**
 * The notice for a BAG check that could not run at all.
 *
 * @return {object} The notice.
 */
function checkUnavailableNotice() {
	return dialogNotice(
		'warning',
		t('dossiq', 'The check itself could not run'),
		t(
			'dossiq',
			'The address could not be checked in the BAG: integriq has to be updated or installed for this check. Saving waits until that is done.',
		),
	)
}

/**
 * The notice for any other refused save, with the server's own words.
 *
 * @param {object|undefined} body The error response body.
 * @return {object} The notice.
 */
function unsavedNotice(body) {
	return dialogNotice(
		'error',
		t('dossiq', 'The location could not be saved.'),
		String(body?.message ?? body?.error ?? ''),
	)
}
