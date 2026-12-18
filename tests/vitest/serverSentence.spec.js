/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A dialog shows a refusal in the server's words (dossiq #5392), and knows
 * when Filinq is missing.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import { afterEach, describe, expect, it } from 'vitest'
import { appMissing, serverSentence } from '../../src/utils/serverSentence.js'

const FILINQ =
	'Generating a document needs the Filinq app. Ask your administrator to install and enable Filinq.'

describe('serverSentence', () => {
	it('shows the sentence an older endpoint puts in error', () => {
		expect(
			serverSentence({ response: { data: { error: FILINQ } } }, 'fallback'),
		).toBe(FILINQ)
	})

	it('prefers message over error', () => {
		expect(
			serverSentence(
				{
					response: {
						data: {
							message: 'No access to this case.',
							error: 'no-access',
						},
					},
				},
				'fallback',
			),
		).toBe('No access to this case.')
	})

	it('never shows a slug, and falls back when the server said nothing', () => {
		expect(
			serverSentence(
				{ response: { data: { error: 'remedy-no-decision' } } },
				'fallback',
			),
		).toBe('fallback')
		expect(serverSentence(new Error('Network Error'), 'fallback')).toBe(
			'fallback',
		)
		expect(serverSentence(undefined, 'fallback')).toBe('fallback')
	})

	it('reads a response body handed in directly', () => {
		expect(
			serverSentence({ message: 'The case is archived.' }, 'fallback'),
		).toBe('The case is archived.')
	})
})

describe('appMissing', () => {
	afterEach(() => {
		delete globalThis.OC
	})

	it('knows nothing is missing without the app list', () => {
		expect(appMissing('filinq')).toBe(false)
	})

	it('says an app is missing only when the list leaves it out', () => {
		globalThis.OC = { appswebroots: { dossiq: '/apps/dossiq' } }
		expect(appMissing('filinq')).toBe(true)
		globalThis.OC.appswebroots.filinq = '/apps/filinq'
		expect(appMissing('filinq')).toBe(false)
	})
})
