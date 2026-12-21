/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * No breadcrumb leaves the app for Nextcloud's admin page (dossiq #6336):
 * that page has no way back to case types, object types, organisations or
 * departments. The "Settings" crumb stays as text, as the boards draw it.
 *
 * @spec exclude the page header and its breadcrumb are specified in nextcloud-vue (page-header); this test pins dossiq's use of it.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const files = [
	'src/manifest.json',
	'src/menu-layout.simple.json',
	...fs
		.readdirSync(path.join(ROOT, 'src/manifest.d'))
		.filter((name) => name.endsWith('.json'))
		.map((name) => `src/manifest.d/${name}`),
]

/**
 * Every breadcrumb in a JSON tree.
 *
 * @param {*} node A JSON value.
 * @param {Array<object>} found Collected crumbs.
 * @return {Array<object>} The crumbs.
 */
function crumbsIn(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((entry) => crumbsIn(entry, found))
	} else if (node && typeof node === 'object') {
		for (const [key, value] of Object.entries(node)) {
			if (key === 'breadcrumb' && value) {
				found.push(...[].concat(value))
			} else {
				crumbsIn(value, found)
			}
		}
	}
	return found
}

describe('breadcrumbs', () => {
	it.each(files)('%s has no crumb that opens the Nextcloud admin page', (file) => {
		const crumbs = crumbsIn(
			JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8')),
		)
		expect(
			crumbs.filter((crumb) =>
				String(crumb?.href ?? '').includes('/settings/admin/'),
			),
		).toEqual([])
	})
})
