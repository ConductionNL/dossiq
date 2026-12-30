/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pin the structure profile a spec was written against, and put the
 * instance's own back afterwards.
 *
 * The suite's baseline is the full profile (`ci-seed.sh` sets
 * `menu_structure=full`), but a fresh instance gets the simple one
 * (src/utils/structureProfile.js). A spec that asserts what one profile
 * draws therefore goes red on a rig that skipped the seed, and the red
 * reads as a missing widget rather than as the wrong layout. Pinning the
 * profile in the spec itself says which layout it proves.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect } from '@playwright/test'
import { REGISTER } from './fixtures.ts'

/** dossiq's settings route, which reads and writes `menu_structure`. */
const SETTINGS_API = `/index.php/apps/${REGISTER}/api/settings`

/**
 * Set the structure profile and answer the one the instance had.
 *
 * @param api   A request context signed in as an administrator.
 * @param token Its request token.
 * @param value `full` or `simple`.
 * @return The profile before, `simple` when none was stored.
 */
export async function pinMenuStructure(
	api: APIRequestContext,
	token: string,
	value: 'full' | 'simple',
): Promise<'full' | 'simple'> {
	const current = await api.get(SETTINGS_API, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(current.ok(), `GET ${SETTINGS_API} -> ${current.status()}`).toBeTruthy()
	const body = await current.json()
	const before =
		String((body.config ?? body).menu_structure ?? '') === 'full'
			? 'full'
			: 'simple'
	await saveMenuStructure(api, token, value)
	return before
}

/**
 * Store a structure profile.
 *
 * @param api   A request context signed in as an administrator.
 * @param token Its request token.
 * @param value `full` or `simple`.
 */
export async function saveMenuStructure(
	api: APIRequestContext,
	token: string,
	value: 'full' | 'simple',
): Promise<void> {
	const saved = await api.post(SETTINGS_API, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data: { menu_structure: value },
	})
	expect(saved.status(), `POST ${SETTINGS_API} menu_structure=${value}`).toBe(200)
}
