/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The settings reads the admin form answered in its own request
 * (lib/Settings/AdminSettingsReads.php), by the path a section names as its
 * url. The page seeds its sections with them and takes the settings answer
 * for its own first load, so a load starts no burst of settings GETs
 * (PERF-HANDOFF, admin-settings-tabs 2.3).
 *
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */

import { loadState } from '@nextcloud/initial-state'

/** The path of dossiq's own settings read. */
export const SETTINGS_PATH = '/apps/dossiq/api/settings'

/**
 * The answered reads, by path; an empty map off the admin page or when the
 * form sent none.
 *
 * @return {Record<string, unknown>} The body per path.
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */
export function adminBootReads() {
	let reads
	try {
		reads = loadState('dossiq', 'settingsReads', {})
	} catch {
		return {}
	}
	return reads && typeof reads === 'object' && !Array.isArray(reads) ? reads : {}
}
