// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * dossiq#5839: the case type's handling block (default group, teams, who a
 * case falls to, automatic messages, intake screen) can be changed in the
 * case type's Edit form: groups from Nextcloud groups, the handler from users,
 * the messages as words. Before, only `handling.teams` was reachable.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const manifest = read('src/manifest.json')
const nl = read('l10n/source/nl.json').translations
const { includeFields, fieldOverrides } = manifest.pages.find(
	(p) => p.id === 'CaseTypeDetail',
).config
const KEYS = [
	'handling.defaultGroup',
	'handling.teams',
	'handling.defaultHandler',
	'handling.automaticMessages',
	'handling.intakeScreen',
]

/**
 * The handling block of the case type schema.
 *
 * @return {object} The block's properties.
 */
function handlingProperties() {
	const found = []
	const walk = (node) => {
		if (node && typeof node === 'object') {
			if (node.handling && node.handling.properties) {
				found.push(node.handling.properties)
			}
			Object.values(node).forEach(walk)
		}
	}
	walk(read('lib/Settings/register.d/48-starter-content.json'))
	return found[0]
}

describe('the handling switches in the case type Edit form', () => {
	it('offers all five, next to each other', () => {
		for (const key of KEYS) {
			expect(includeFields).toContain(key)
		}
		const orders = KEYS.map((key) => fieldOverrides[key].order)
		expect([...orders].sort((a, b) => a - b)).toEqual(orders)
	})

	it('binds each to a property of the handling block', () => {
		const properties = handlingProperties()
		for (const key of KEYS) {
			expect(properties[key.split('.')[1]], key).toBeDefined()
		}
	})

	it('picks groups and the handler from Nextcloud', () => {
		expect(fieldOverrides['handling.defaultGroup'].widget).toBe('group')
		expect(fieldOverrides['handling.teams'].widget).toBe('group-multiselect')
		expect(fieldOverrides['handling.defaultHandler'].widget).toBe('user')
	})

	it('names every automatic message in words, in Dutch too', () => {
		const labels = fieldOverrides['handling.automaticMessages'].enumLabels
		expect(Object.keys(labels).sort()).toEqual(
			[...handlingProperties().automaticMessages.items.enum].sort(),
		)
		for (const label of Object.values(labels)) {
			expect(nl[label], label).toBeTruthy()
			expect(nl[label]).not.toBe(label)
		}
	})
})
