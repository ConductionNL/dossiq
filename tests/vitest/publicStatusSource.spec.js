/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The public status page reads an access link first and an older case token
 * after it, and reads both answers in one shape.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */

import { describe, expect, it } from 'vitest'
import { statusAnswer, statusSources } from '../../src/utils/publicStatusSource.js'

describe('statusSources', () => {
	it('tries an access link before the case token for a letters-and-digits token', () => {
		expect(statusSources('Ab12')).toEqual([
			{ kind: 'link', url: '/apps/openregister/api/public/links/Ab12' },
			{
				kind: 'case-token',
				url: '/apps/openregister/api/public/case-tokens/Ab12',
			},
		])
	})

	it('reads only the case token, encoded, for a token no access link can be', () => {
		expect(statusSources('a-b/c')).toEqual([
			{
				kind: 'case-token',
				url: '/apps/openregister/api/public/case-tokens/a-b%2Fc',
			},
		])
	})
})

describe('statusAnswer', () => {
	it('reads an access link answer as the case-token shape', () => {
		const timeline = [{ status: 'Ontvangen' }]

		expect(
			statusAnswer('link', {
				link: { label: 'Uw aanvraag' },
				subject: { id: 'c1' },
				timeline,
			}),
		).toEqual({
			object: { id: 'c1' },
			label: 'Uw aanvraag',
			timeline,
		})
	})

	it('fills what an access link answer leaves out', () => {
		expect(statusAnswer('link', null)).toEqual({
			object: {},
			label: '',
			timeline: undefined,
		})
	})

	it('keeps a case-token answer as it came, and an empty one as an object', () => {
		const body = { object: { id: 'c2' }, label: 'x' }

		expect(statusAnswer('case-token', body)).toBe(body)
		expect(statusAnswer('case-token', null)).toEqual({})
	})
})
