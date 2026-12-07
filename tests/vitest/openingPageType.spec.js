// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The page type the app opens on loads before the mount; the other list or
// dashboard type stays lazy, so a list page does not evaluate the dashboard
// grid and charts, nor a dashboard the list page.

import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { openingPageTypeOf } from '../../src/utils/openingPageType.js'

const manifest = {
	pages: [
		{ id: 'MyWorkHome', route: '/', type: 'dashboard' },
		{ id: 'Cases', route: '/cases', type: 'index' },
		{ id: 'CaseDetail', route: '/cases/:id', type: 'detail' },
	],
}
const Stub = { render: () => null }

/**
 * A router over the manifest's pages, as main.js builds one.
 *
 * @param {string} base The router base.
 * @return {object} The router.
 */
function routerFor(base) {
	return createRouter({
		history: createMemoryHistory(base),
		routes: [
			...manifest.pages.map((p) => ({ path: p.route, name: p.id, component: Stub })),
			{ path: '/:pathMatch(.*)*', component: Stub },
		],
	})
}

describe('openingPageTypeOf', () => {
	const base = '/index.php/apps/dossiq'

	it('names the type of the page the address opens', () => {
		const router = routerFor(base)
		expect(openingPageTypeOf(router, manifest, { pathname: base + '/cases', search: '?caseType=x' })).toBe('index')
		expect(openingPageTypeOf(router, manifest, { pathname: base + '/' })).toBe('dashboard')
		expect(openingPageTypeOf(router, manifest, { pathname: base })).toBe('dashboard')
		expect(openingPageTypeOf(router, manifest, { pathname: base + '/cases/42' })).toBe('detail')
	})

	it('names none for an unknown page or an address outside the base', () => {
		const router = routerFor(base)
		expect(openingPageTypeOf(router, manifest, { pathname: base + '/nowhere' })).toBeNull()
		expect(openingPageTypeOf(router, manifest, { pathname: '/apps/files/' })).toBeNull()
	})

	it('names none when the router cannot resolve', () => {
		expect(openingPageTypeOf({ resolve: () => { throw new Error('x') } }, manifest, { pathname: '/' })).toBeNull()
	})
})
