// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A page an administrator adds in buildiq edit mode arrives with the saved
 * edits, after the router was built from the bundled manifest. It gets a route
 * with the same permission meta as a bundled page, once the edits land.
 *
 * @spec openspec/changes/archive/2026-12-01-buildiq-pages-get-routes/specs/case-management/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import {
	followManifestPages,
	manifestRouteOptions,
} from '../../src/utils/manifestRoutes.js'

const Renderer = { name: 'RoutePageRenderer' }
const ADDED = {
	id: 'CompanyQueue',
	route: '/company-queue',
	type: 'index',
	permission: 'admin',
}

describe('followManifestPages', () => {
	it('adds the routes of the edited manifest once the saved edits land, and holds unmatched links until then', async () => {
		const router = {}
		const syncManifestRoutes = vi.fn(() => ['CompanyQueue'])
		const holdUnmatchedNavigation = vi.fn()
		let manifest = { pages: [] }
		let land
		const landed = new Promise((resolve) => {
			land = resolve
		})
		const options = manifestRouteOptions(Renderer)

		followManifestPages(router, () => manifest, landed, options, {
			syncManifestRoutes,
			holdUnmatchedNavigation,
		})
		expect(holdUnmatchedNavigation).toHaveBeenCalledTimes(1)
		expect(syncManifestRoutes).not.toHaveBeenCalled()

		manifest = { pages: [ADDED] }
		land()
		await holdUnmatchedNavigation.mock.calls[0][1]

		expect(syncManifestRoutes).toHaveBeenCalledWith(router, manifest, options)
	})

	it('still adds the routes when loading the edits failed', async () => {
		const syncManifestRoutes = vi.fn(() => [])
		const holdUnmatchedNavigation = vi.fn()
		followManifestPages(
			{},
			() => ({ pages: [] }),
			Promise.reject(new Error('buildiq is down')),
			{},
			{ syncManifestRoutes, holdUnmatchedNavigation },
		)

		await holdUnmatchedNavigation.mock.calls[0][1]

		expect(syncManifestRoutes).toHaveBeenCalledTimes(1)
	})

	it('returns a function that adds the routes of the pages there are now', () => {
		const syncManifestRoutes = vi.fn(() => [])
		const add = followManifestPages(
			{},
			() => ({ pages: [ADDED] }),
			new Promise(() => {}),
			{},
			{ syncManifestRoutes },
		)

		add()

		expect(syncManifestRoutes).toHaveBeenCalledWith({}, { pages: [ADDED] }, {})
	})

	it('does nothing with a library that predates the helpers', () => {
		expect(
			followManifestPages(
				{},
				() => ({ pages: [] }),
				Promise.resolve(),
				{},
				{},
			),
		).toBeNull()
	})

	it('gives a late page the same permission meta as a bundled one', () => {
		const { decorate } = manifestRouteOptions(Renderer)
		const record = decorate(ADDED, {
			name: ADDED.id,
			path: ADDED.route,
			meta: { cnPageId: ADDED.id },
		})

		expect(record.meta.permission).toBe('admin')
		expect(record.props).toBe(false)
	})
})
