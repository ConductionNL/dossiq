/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * scripts/check-single-dexie.js reads the Dexie version a built chunk carries.
 * From dexie 4.4.7 on the minified chunk holds `semVer:Jt` with `Jt="4.4.7"`
 * elsewhere, so the guard follows the identifier to its literal; without that
 * every `npm run build` failed its postbuild step.
 */

import { describe, expect, it } from 'vitest'
const { chunkVersions } = require('../../scripts/check-single-dexie.js')

describe('check-single-dexie chunkVersions', () => {
	it('reads a semVer string literal (dexie up to 4.4.6)', () => {
		const chunk = 'x={semVer:"4.4.6",version:4}'
		expect([...chunkVersions(chunk)]).toEqual(['4.4.6'])
	})

	it('follows a hoisted semVer identifier to its literal (dexie 4.4.7)', () => {
		const chunk =
			'var bn="4.4.7",gn=String.fromCharCode(65535);Le={semVer:bn,maxKey:gn}'
		expect([...chunkVersions(chunk)]).toEqual(['4.4.7'])
	})

	it('does not take a property of the same name for the identifier', () => {
		const chunk = 'o.bn="9.9.9";var bn="4.4.7";Le={semVer:bn}'
		expect([...chunkVersions(chunk)]).toEqual(['4.4.7'])
	})

	it('finds nothing in a chunk without a version marker', () => {
		expect(chunkVersions('Two different versions of Dexie').size).toBe(0)
	})
})
