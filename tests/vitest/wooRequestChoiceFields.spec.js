/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DqNewCase: the Woo request asks the requester's kind and the form of
 * delivery as choices, as the board draws them (Gewenste vorm "Digitaal",
 * Soort verzoeker "Burger"), not as free text.
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

function read(p) {
	return JSON.parse(readFileSync(new URL('../../' + p, import.meta.url), 'utf8'))
}
/**
 * Every object in a document that names a field, keyed by that name.
 *
 * Read as data rather than matched as text: a field's title is a language
 * map ({ nl, en }), so a pattern that stops at the first `}` never reaches
 * the field's type.
 *
 * @param {object} doc A register fragment or template.
 * @return {object} The field definitions by name.
 */
function fields(doc) {
	const out = {}
	const walk = (node) => {
		if (Array.isArray(node)) {
			node.forEach(walk)
			return
		}
		if (node && typeof node === 'object') {
			if (typeof node.name === 'string' && node.propertyType !== undefined) {
				out[node.name] = node
			}
			Object.values(node).forEach(walk)
		}
	}
	walk(doc)
	return out
}
const SOURCES = [
	'lib/Settings/register.d/81-woo-verzoek-version-2.json',
	'lib/Settings/register.d/81-woo-verzoek.json',
	'lib/Settings/templates/woo-verzoek.json',
]

describe('the Woo request choice fields', () => {
	it.each(SOURCES)(
		'%s offers the delivery form and the requester kind as choices',
		(p) => {
			const byName = fields(read(p))
			expect(byName.gewensteVorm).toMatchObject({
				propertyType: 'enum',
				enumValues: ['papier', 'digitaal', 'inzage'],
			})
			expect(byName.verzoekerType).toMatchObject({
				propertyType: 'enum',
				enumValues: ['burger', 'journalist', 'organisatie'],
			})
		},
	)
})
