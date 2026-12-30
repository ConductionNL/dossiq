/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/document-assessment/spec.md
 */

import { describe, expect, it } from 'vitest'
import { responseSentence } from '../../src/utils/responseSentence.js'

describe('responseSentence', () => {
	it('reads the message first, then the error', () => {
		expect(
			responseSentence(
				{ response: { data: { message: 'Niet toegestaan', error: 'x' } } },
				'Fallback',
			),
		).toBe('Niet toegestaan')
		expect(
			responseSentence(
				{ response: { data: { error: 'not-found' } } },
				'Fallback',
			),
		).toBe('not-found')
	})

	it('falls back when the body says nothing', () => {
		expect(
			responseSentence({ response: { data: { message: '' } } }, 'Fallback'),
		).toBe('Fallback')
		expect(responseSentence(new Error('Network Error'), 'Fallback')).toBe(
			'Fallback',
		)
		expect(responseSentence(undefined, 'Fallback')).toBe('Fallback')
	})
})
