// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type declares its transition buttons. The case page reads the case
 * type's `transitionActions` through nextcloud-vue `transitionActionsFrom`, so
 * the case type's `headerActions` and `primaryAction` can name them, and the
 * case type editor offers the field in its Case page card.
 *
 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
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
const page = (manifest, id) => manifest.pages.find((entry) => entry.id === id).config
const property = readJson(
	'lib',
	'Settings',
	'register.d',
	'92-case-type-transition-actions.json',
).components.schemas.caseType.properties.transitionActions

describe('a case type declares its transition buttons', () => {
	it('reads the buttons from the case type, in both structures', () => {
		for (const manifest of [simple, full]) {
			expect(page(manifest, 'CaseDetail').transitionActionsFrom).toBe(
				'@context.caseType.transitionActions',
			)
		}
	})

	it('declares transitionActions as an optional list of buttons with an id and a label', () => {
		expect(property).toMatchObject({
			type: 'array',
			items: { type: 'object', required: ['id', 'label'] },
			default: [],
		})
		expect(Object.keys(property.items.properties)).toEqual(
			expect.arrayContaining(['id', 'label', 'to', 'transition', 'reason']),
		)
	})

	it("offers the buttons in the case type's Case page card", () => {
		for (const manifest of [simple, full]) {
			const card = page(manifest, 'CaseTypeDetail').widgets.find(
				(widget) => widget.id === 'case-type-case-page',
			)
			expect(card.content.include).toContain('transitionActions')
		}
	})
})
