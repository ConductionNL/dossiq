// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case types overview shows its rows in one section per package, and a
 * section counts the rows on the page. A 20-row page split a package's case
 * types over pages, so the overview reads the whole catalogue on one page, in
 * both structures.
 *
 * @spec openspec/changes/archive/2026-12-01-case-types-by-package/specs/case-types/spec.md#requirement-the-case-types-overview-shows-the-case-types-per-package
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))
const simple = buildProfiledManifest(
	buildManifest,
	readJson('src', 'manifest.json'),
	fragments,
	readJson('src', 'menu-layout.simple.json'),
)
const full = readJson('src', 'manifest.json')
function page(manifest) {
	return manifest.pages.find((entry) => entry.id === 'CaseTypes').config
}

describe('the case types overview reads the whole catalogue', () => {
	it.each([
		['simple', simple],
		['full', full],
	])(
		'groups by package on one page of at least 200 rows (%s)',
		(_name, manifest) => {
			expect(page(manifest).rowGroups.field).toBe('package')
			expect(page(manifest).pagination.limit).toBeGreaterThanOrEqual(200)
		},
	)
})
