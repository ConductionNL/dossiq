/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OpenRegister API paths as the browser sends them.
 *
 * Since nextcloud-vue 2.248 the library maps every unversioned OpenRegister
 * call (`/apps/openregister/api/objects/...`) to its `/api/v1/` successor once
 * the instance's OpenRegister publishes one (`openRegisterApiPath`), and
 * OpenRegister main does. A matcher that names only the unversioned path then
 * misses every request: a stub is never hit, a waitForResponse times out, and
 * a 404 the app answers as data is counted as an app error. Every matcher on
 * an OpenRegister path goes through here, so it holds against both.
 */

/** The OpenRegister API root, with or without a version segment. */
const OR_API = '/apps/openregister/api/(?:v[0-9]{1,3}/)?'

/**
 * Escape a literal path fragment for use inside a RegExp.
 *
 * @param text The literal text.
 */
function escapeRegExp(text: string): string {
	return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

/**
 * A RegExp for an OpenRegister API path, versioned or not.
 *
 * @param rest The path below `api/`, as a RegExp source (e.g. `objects/.+/timeline`).
 */
export function orApiPattern(rest: string): RegExp {
	return new RegExp(OR_API + rest)
}

/**
 * Whether a URL (or pathname) is the OpenRegister API path `api/<rest>`, versioned or not.
 *
 * @param url  The request URL or pathname.
 * @param rest The literal path below `api/` (e.g. `objects/dossiq/case`).
 */
export function isOrApiPath(url: string, rest: string): boolean {
	return orApiPattern(escapeRegExp(rest)).test(url)
}
