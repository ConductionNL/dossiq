/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Read `src/manifest.json` the way the app boots it: with its page instances
 * expanded into concrete pages.
 *
 * Since organisation-register-profile-adoption 2.1, OrganisationDetail is an
 * instance of nextcloud-vue's `cn:organisation-detail` (`pageInstances[]`), so
 * it is not in the raw file's `pages[]`. The library's `buildManifest` expands
 * instances at boot through `expandPageTemplates`; these helpers run that same
 * function, so a spec reads the page the user is shown and not a raw file a
 * template has to be applied to first. An instance that does not expand
 * throws, naming the instance, rather than leaving a page a spec silently
 * cannot find.
 *
 * @spec openspec/changes/archive/2026-12-01-organisation-register-profile-adoption/tasks.md
 */

import { expandPageTemplates } from '@conduction/nextcloud-vue/src/utils/expandPageTemplates.js'
import fs from 'fs'
import path from 'path'

const ROOT = path.resolve(__dirname, '../../..')

/**
 * Expand a manifest's page instances into its `pages[]`.
 *
 * @param {object} manifest A manifest, raw as written.
 * @return {object} A new manifest with every instance a concrete page.
 * @spec openspec/changes/archive/2026-12-01-organisation-register-profile-adoption/tasks.md
 */
export function expandManifest(manifest) {
	return expandPageTemplates(manifest, { throwOnError: true }).manifest
}

/**
 * `src/manifest.json`, expanded.
 *
 * @return {object} The manifest with every page instance a concrete page.
 * @spec openspec/changes/archive/2026-12-01-organisation-register-profile-adoption/tasks.md
 */
export function expandedManifest() {
	return expandManifest(
		JSON.parse(fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8')),
	)
}
