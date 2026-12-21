/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Saving an address on a case as a `case-location`, and reading the BAG
 * address designation and the cadastral parcel reference out of a PDOK
 * Locatieserver result. A result comes either in integriq's normalised shape
 * (`bagAddressId`, `parcel`) or in PDOK's own field names
 * (`nummeraanduiding_id`, `gekoppeld_perceel`); both are read.
 *
 * @spec openspec/specs/case-dashboard-view/spec.md
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The BAG address designation (nummeraanduiding id) of a PDOK result:
 * integriq's `bagAddressId`, else PDOK's own `nummeraanduiding_id`.
 *
 * @param {object|null|undefined} result A PDOK lookup result.
 * @return {string|null} The address designation, or null when the result names none.
 * @spec openspec/specs/case-dashboard-view/spec.md
 */
export function designationOf(result) {
	const id = result?.bagAddressId || result?.nummeraanduiding_id
	return typeof id === 'string' && id !== '' ? id : null
}

/**
 * The coordinates of a chosen address: what the address search emitted, else
 * the GeoJSON point integriq's normalised result carries (`location`, as
 * `[lng, lat]`), so a pick that came with no coordinates still centres the map
 * and saves its position (dossiq#6052).
 *
 * @param {{result?: object|null, coordinates?: object|null}|null|undefined} chosen What the address search emitted.
 * @return {{lat: number, lng: number}|null} The coordinates, or null when neither names them.
 * @spec openspec/specs/case-dashboard-view/spec.md
 */
export function coordinatesOf(chosen) {
	const emitted = chosen?.coordinates
	if (emitted && Number.isFinite(emitted.lat) && Number.isFinite(emitted.lng)) {
		return { lat: emitted.lat, lng: emitted.lng }
	}
	const point = chosen?.result?.location
	const pair = point?.type === 'Point' ? point.coordinates : null
	if (
		Array.isArray(pair)
		&& Number.isFinite(pair[0])
		&& Number.isFinite(pair[1])
	) {
		return { lat: pair[1], lng: pair[0] }
	}
	return null
}

/**
 * The parts of a parcel reference such as `ZDR00-K-1234`: integriq's
 * `parcel`, else PDOK's own `gekoppeld_perceel`.
 *
 * @param {object|null} result A PDOK lookup result.
 * @return {{kadastraleGemeenteCode: string, sectie: string, perceelnummer: string, label: string}|null} The parcel, or null when the result names none.
 * @spec openspec/specs/case-dashboard-view/spec.md
 */
export function parcelOf(result) {
	const raw = linkedParcelText(result)
	const match = raw === null ? null : raw.match(/^([A-Z0-9]+)-([A-Z]+)-(\d+)$/i)
	if (match === null) {
		return null
	}
	return {
		kadastraleGemeenteCode: match[1],
		sectie: match[2],
		perceelnummer: match[3],
		label: raw,
	}
}

/**
 * The `case-location` record for an address chosen from the PDOK search, or
 * typed in while the search does not answer. A chosen address carries its BAG
 * address designation, so it is saved as `bag` and the BAG check applies; a
 * typed one has none and is saved as `free`.
 *
 * @param {string} caseId The case the location belongs to.
 * @param {{result: object|null, coordinates: object|null, address: string, manual?: object}} chosen What the address search (CnAddressSearch) emitted.
 * @param {string} [description] What is at the location, in the handler's words; left out when empty.
 * @return {object} The record to save.
 * @spec openspec/specs/case-dashboard-view/spec.md
 */
export function caseLocationRecord(caseId, chosen, description = '') {
	const result = chosen?.result || {}
	const coordinates = coordinatesOf(chosen) || {}
	const address = addressText(chosen, result)
	return {
		case: caseId,
		label: address,
		formattedAddress: address,
		latitude: coordinateOf(coordinates.lat),
		longitude: coordinateOf(coordinates.lng),
		...bagFields(result),
		...descriptionField(description),
	}
}

/**
 * The description field of a location, or nothing when none was typed.
 *
 * @param {unknown} description What the handler typed.
 * @return {{description?: string}} The field.
 */
function descriptionField(description) {
	const text = String(description ?? '').trim()
	return text === '' ? {} : { description: text }
}

/**
 * The year built of an address: the WOZ object's `bouwjaar`, else the PDOK
 * result's own `bouwjaar` or `oorspronkelijkBouwjaar`.
 *
 * @param {object|null|undefined} woz The WOZ object.
 * @param {object|null|undefined} result The PDOK lookup result.
 * @return {number|null} The year, or null when neither names one.
 * @spec openspec/specs/bag-location-save-validation/spec.md#requirement-the-location-dialog-shows-the-bag-check-state
 */
export function yearBuiltOf(woz, result) {
	for (const value of [
		woz?.bouwjaar,
		result?.bouwjaar,
		result?.oorspronkelijkBouwjaar,
	]) {
		const year = Number.parseInt(value, 10)
		if (Number.isFinite(year) && year > 0) {
			return year
		}
	}
	return null
}

/**
 * Whether a saved location is checked against the BAG: `on`, `off`, or
 * `unavailable` when the check is on but integriq cannot read the BAG.
 * An unanswered read counts as `off`: the server still guards the save.
 *
 * @return {Promise<{state: string, reason: string}>} The check state.
 * @spec openspec/specs/bag-location-save-validation/spec.md#requirement-the-location-dialog-shows-the-bag-check-state
 */
export async function fetchBagCheck() {
	try {
		const { data } = await axios.get(
			generateUrl('/apps/dossiq/api/locations/bag-check'),
		)
		const state = ['on', 'off', 'unavailable'].includes(data?.state)
			? data.state
			: 'off'
		return { state, reason: String(data?.reason ?? '') }
	} catch {
		return { state: 'off', reason: '' }
	}
}

/**
 * The address as the reader saw it: what the search emitted, else the
 * result's own name.
 *
 * @param {object|null|undefined} chosen What the address search emitted.
 * @param {object} result The PDOK lookup result.
 * @return {string} The address, or ''.
 */
function addressText(chosen, result) {
	return chosen?.address || result.weergavenaam || ''
}

/**
 * A coordinate, or null when it is not a finite number.
 *
 * @param {unknown} value The coordinate.
 * @return {number|null} The coordinate.
 */
function finiteOrNull(value) {
	return Number.isFinite(value) ? value : null
}

/**
 * A WGS84 coordinate at the 6 decimals OpenRegister stores (about 10 cm), or
 * null. PDOK answers with 8 or more, which the store refuses rather than round.
 *
 * @param {unknown} value The coordinate.
 * @return {number|null} The coordinate.
 */
function coordinateOf(value) {
	const coordinate = finiteOrNull(value)
	return coordinate === null ? null : Math.round(coordinate * 1e6) / 1e6
}

/**
 * The BAG fields of a location: its address designation and parcel, and
 * whether it is a BAG address at all.
 *
 * @param {object} result The PDOK lookup result.
 * @return {{addressDesignationId: string|null, parcelId: string|null, source: string}} The fields.
 */
function bagFields(result) {
	const parcel = parcelOf(result)
	const designation = designationOf(result)
	return {
		addressDesignationId: designation,
		parcelId: parcel ? parcel.label : null,
		source: designation ? 'bag' : 'free',
	}
}

/**
 * Save a location on a case.
 *
 * @param {object} record The `case-location` record.
 * @return {Promise<object>} The saved object.
 * @spec openspec/specs/case-dashboard-view/spec.md
 */
export async function saveCaseLocation(record) {
	const { data } = await axios.post(
		generateUrl('/apps/openregister/api/objects/dossiq/case-location'),
		record,
	)
	return data
}

/**
 * The parcel text a lookup result links, the first when it links several.
 *
 * @param {object|null} result The lookup result.
 * @return {string|null} The parcel text, or null when it links none.
 * @spec openspec/specs/case-location/spec.md
 */
function linkedParcelText(result) {
	const linked = result?.parcel || result?.gekoppeld_perceel
	const raw = Array.isArray(linked) ? linked[0] : linked
	return typeof raw === 'string' ? raw : null
}
