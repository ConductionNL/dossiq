// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * dossiq#6344: the "Colour and icon" pill on the case type's facts card shows
 * the case type's own icon before its name (`iconPath`, nextcloud-vue
 * CnFactsWidget), toned by its colour. A case type without an icon shows the
 * pill as before; the library leaves the icon out when the value is empty.
 *
 * @spec openspec/specs/case-type-overview-cards/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const page = readJson('src', 'menu-layout.simple.json').pages.find(
	(entry) => entry.id === 'CaseTypeDetail',
)
const facts = page.config.sideColumn.find(
	(card) => card.id === 'side-case-type-facts',
).content.fields

describe('the Colour and icon pill', () => {
	it('reads the case type icon beside its colour', () => {
		const pill = facts.find(
			(field) => field.as === 'pill' && field.path === 'colour',
		)
		expect(pill.iconPath).toBe('icon')
		expect(pill.template).toBe('{title}')
		expect(pill.variantMap.teal).toBe('info')
	})
})
