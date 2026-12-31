/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * dossiq#3189: a case type's publicRestrictionType (a decision registers a
 * WKPB restriction through integriq) is set on the case type form, not only
 * through the API.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const manifest = readJson('src', 'manifest.json')
const nl = readJson('l10n', 'source', 'nl.json').translations
const page = (id) => manifest.pages.find((p) => p.id === id).config

describe('the public restriction type on the case type', () => {
	it('is asked on the create and edit forms, with a label and a hint', () => {
		for (const config of [page('CaseTypes'), page('CaseTypeDetail')]) {
			expect(config.includeFields).toContain('publicRestrictionType')
			const override = config.fieldOverrides.publicRestrictionType
			expect(nl[override.label]).toBe('Publiekrechtelijke beperking (Wkpb)')
			expect(nl[override.description]).toBeTruthy()
		}
	})

	it('shows on the case type card', () => {
		const core = page('CaseTypeDetail').widgets.find(
			(widget) => widget.id === 'case-type-core',
		)
		expect(core.content.include).toContain('publicRestrictionType')
	})

	it('is a declared caseType property', () => {
		const fragment = readJson(
			'lib',
			'Settings',
			'register.d',
			'99-case-type-public-restriction.json',
		)
		expect(
			fragment.components.schemas.caseType.properties.publicRestrictionType
				.type,
		).toBe('string')
	})
})
