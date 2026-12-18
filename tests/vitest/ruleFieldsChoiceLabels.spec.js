// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * dossiq#5321: a choice list's labels name its values in the rule editor.
 */
import { describe, expect, it } from 'vitest'
import { ruleFields } from '../../src/services/caseTypeRules.js'

describe('ruleFields and enumLabels', () => {
	it('labels each choice and keeps the stored value as its id', () => {
		const [field] = ruleFields({
			propertyDefinitions: [
				{
					name: 'stadsdeel',
					propertyType: 'string',
					enumValues: ['N', 'Z'],
					enumLabels: { N: 'Noord' },
				},
			],
		})
		expect(field.options).toEqual([
			{ id: 'N', label: 'Noord' },
			{ id: 'Z', label: 'Z' },
		])
	})

	it('shows the values as they are without labels', () => {
		const [field] = ruleFields({
			propertyDefinitions: [
				{ name: 'stadsdeel', propertyType: 'string', enumValues: ['Noord'] },
			],
		})
		expect(field.options).toEqual([{ id: 'Noord', label: 'Noord' }])
	})
})
