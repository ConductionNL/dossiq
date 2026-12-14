// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import {
	diffManifest,
	mergeManifestDelta,
	useAppStatus,
} from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import logger from '../logger.js'

/**
 * The buildiq store that keeps dossiq's shared manifest edits (ADR-041): one
 * delta per instance, written by an administrator in buildiq edit mode and
 * read back by every user's boot.
 *
 * @return {string} The endpoint URL.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-layout-is-the-administrators/tasks.md#task-6
 */
function overrideUrl() {
	return generateUrl('/apps/buildiq/api/app-overrides/dossiq')
}

/**
 * Whether buildiq (or its old id openbuild), the store behind the edits, is
 * enabled for the current user. Without it there is nothing to ask, so no
 * request is sent (the same keys the library's useBuildiqEditAvailability
 * reads).
 *
 * @return {boolean}
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-layout-is-the-administrators/tasks.md#task-6
 */
function isBuildiqAvailable() {
	return Boolean(
		useAppStatus('buildiq').enabled.value
		|| useAppStatus('openbuild').enabled.value,
	)
}

/**
 * A copy of the built manifest to take saved edits against, or null when
 * buildiq is not enabled (nothing can be edited then, so nothing is copied).
 *
 * A copy, because the editor edits the shown manifest IN PLACE, and the shown
 * manifest shares its nested objects with the built one (the keyed merge does
 * not copy what it leaves alone). Measured live: without the copy the built
 * manifest already held the new widget at Save, the delta came out empty and
 * the stored edits were cleared instead of written.
 *
 * @param {object} built The built manifest.
 * @return {object|null} A deep copy, or null.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-layout-is-the-administrators/tasks.md#task-6
 */
export function editBase(built) {
	return isBuildiqAvailable() ? JSON.parse(JSON.stringify(built)) : null
}

/**
 * Whether a value is a delta that changes something: a plain object with at
 * least one key.
 *
 * @param {unknown} data The answer.
 * @return {boolean}
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-layout-is-the-administrators/tasks.md#task-6
 */
export function isNonEmptyDelta(data) {
	return (
		data !== null
		&& typeof data === 'object'
		&& !Array.isArray(data)
		&& Object.keys(data).length > 0
	)
}

/**
 * Load the stored delta. Fail-soft: buildiq missing, a 404, a timeout or a
 * malformed answer all give null, so an edit can never keep dossiq from
 * booting. It is not awaited before the mount; the pages re-render when it
 * lands.
 *
 * @return {Promise<object|null>} The stored delta, or null when there is none.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-layout-is-the-administrators/tasks.md#task-6
 */
export async function loadPersistedOverrides() {
	if (!isBuildiqAvailable()) {
		return null
	}
	try {
		const { data } = await axios.get(overrideUrl(), { timeout: 8000 })
		return isNonEmptyDelta(data) ? data : null
	} catch (error) {
		// A 404 is the ordinary "no store here" answer, not a fault.
		if (error?.response?.status !== 404) {
			logger.warn(
				'Could not load the saved page edits; showing the shipped pages.',
				{ error },
			)
		}
		return null
	}
}

/**
 * Apply a stored delta over a manifest. Returns the manifest itself when
 * there is no delta.
 *
 * @param {object} manifest The manifest to apply it to.
 * @param {object|null} delta The stored delta.
 * @return {object} The manifest with the edits applied.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-layout-is-the-administrators/tasks.md#task-6
 */
export function applyOverrides(manifest, delta) {
	if (!isNonEmptyDelta(delta)) {
		return manifest
	}
	const { manifest: merged, orphanedDeltaPaths } = mergeManifestDelta(
		manifest,
		delta,
	)
	if (orphanedDeltaPaths.length > 0) {
		logger.warn(
			'Saved page edits name parts the shipped pages no longer have.',
			{ orphanedDeltaPaths },
		)
	}
	return merged
}

/**
 * The delta to store after an edit: everything that differs from the built
 * manifest, so earlier edits survive the save. buildiq REPLACES the stored
 * delta on a PUT, and the editor only hands over what changed since Edit
 * page, so storing that alone would drop every earlier edit.
 *
 * The per-user `/api/manifest` delta is not in it: the editor's delta is
 * taken between two states that both carry it, so it cancels out.
 *
 * @param {object} base The built manifest (no stored edits).
 * @param {object|null} stored The delta stored so far.
 * @param {object} edit The delta of this edit.
 * @return {object} The delta to store.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-layout-is-the-administrators/tasks.md#task-6
 */
export function cumulativeDelta(base, stored, edit) {
	const edited = applyOverrides(applyOverrides(base, stored), edit)
	return diffManifest(base, edited) || {}
}

/**
 * Store an edit (CnAppRoot's persistManifestDelta). A failed PUT throws, so
 * the editor keeps the edit and the administrator can save again.
 *
 * @param {object} base The built manifest.
 * @param {object|null} stored The delta stored so far.
 * @param {object} edit The delta of this edit.
 * @return {Promise<object>} The delta now stored.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-layout-is-the-administrators/tasks.md#task-6
 */
export async function persistOverrides(base, stored, edit) {
	const next = cumulativeDelta(base, stored, edit)
	if (isNonEmptyDelta(next)) {
		await axios.put(overrideUrl(), next)
	} else {
		// Every edit undone: clear the store rather than send an empty delta.
		await axios.delete(overrideUrl())
	}
	return next
}
