/*!
 * The read and the in-place update the case-panel stores (advice,
 * enforcement, inspection) share for the objects they list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

import { useObjectStore } from './object.js'

/**
 * Read the objects of one schema that match a filter, at most 100.
 *
 * @param {string} schema The schema slug, e.g. `adviceRequestRecord`.
 * @param {object} filter What the objects must match, e.g. `{ case: caseId }`.
 * @return {Promise<Array>} The objects; an empty list when the answer holds none.
 * @spec openspec/specs/vth-module/spec.md
 */
export async function fetchListed(schema, filter) {
	const response = await useObjectStore().fetchCollection(schema, {
		...filter,
		limit: 100,
	})
	return response?.results || response || []
}

/**
 * Save a changed copy of one listed object and put the saved answer in its place.
 *
 * @param {Array} list The store's list that holds the object.
 * @param {{schema: string, id: string, changes: function(object): object}} change The schema, the object's id, and the fields to change given the current object.
 * @return {Promise<object|null>} The saved object, or null when the list does not hold it.
 * @spec openspec/specs/vth-module/spec.md
 */
export async function saveListedChange(list, change) {
	const current = list.find((item) => item.id === change.id)
	if (!current) {
		return null
	}
	const updated = await useObjectStore().saveObject(change.schema, {
		...current,
		...change.changes(current),
	})
	const index = list.findIndex((item) => item.id === change.id)
	if (index >= 0) {
		list.splice(index, 1, updated)
	}
	return updated
}
