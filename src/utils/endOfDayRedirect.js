// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Where dossiq's old end-of-day page now lives: Humaniq's close-day page.
 * Humaniq builds the day from what the reader actually touched, cases included.
 */
export const HUMANIQ_CLOSE_DAY_PATH = '/apps/humaniq/mijn/dag-afsluiten'

/**
 * The route that replaces the retired `/end-of-day` page. With Humaniq enabled
 * it sends the reader to Humaniq's close-day page; without it, to the dashboard.
 *
 * @param {object} [options] Injection points, for tests.
 * @param {object} [options.roots] The app web roots; defaults to `OC.appswebroots`.
 * @param {(url: string) => void} [options.assign] Leaves the app for a URL; defaults to `window.location.assign`.
 * @param {(path: string) => string} [options.generate] Builds a Nextcloud URL; defaults to an identity function.
 *
 * @return {object} A vue-router route record for `/end-of-day`.
 *
 * @spec openspec/specs/end-of-day-manifest/spec.md
 */
export function endOfDayRedirectRoute({
	roots = globalThis.OC?.appswebroots,
	assign = (url) => window.location.assign(url),
	generate = (path) => path,
} = {}) {
	return {
		path: '/end-of-day',
		name: 'EndOfDay',
		component: { render: () => null },
		beforeEnter: () => {
			if (roots && Object.hasOwn(roots, 'humaniq')) {
				assign(generate(HUMANIQ_CLOSE_DAY_PATH))
				return false
			}
			return { path: '/', replace: true }
		},
	}
}
