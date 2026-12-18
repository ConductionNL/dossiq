/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * No card button navigates to a `#<tab>` on its own page (dossiq #5844): a
 * router push changes the hash with pushState, fires no hashchange, and the
 * tab strip never moves. Such buttons use `{ type: 'open-tab', tab }`.
 *
 * @spec openspec/specs/case-type-overview-cards/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')

describe('card buttons that open another tab', () => {
	it.each(['src/menu-layout.simple.json', 'src/manifest.json'])(
		'%s has no navigate to a hash on the same page',
		(file) => {
			const source = fs.readFileSync(path.join(ROOT, file), 'utf8')
			expect(source).not.toMatch(/"target":\s*"[^"]*@objectId#\w+"/)
		},
	)
})
