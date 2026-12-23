/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The notice-of-default client: register a notice on its case, prepare a
 * payout, and read a refusal as a sentence the handler can act on.
 *
 * @spec openspec/changes/archive/2026-11-25-notice-of-default-from-the-case/specs/ingebrekestelling/spec.md#requirement-a-handler-registers-a-notice-of-default-on-the-case-req-ing-case-01
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { post: (...a) => mockPost(...a) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (_, k) => String(vars[k] ?? `{${k}}`)),
}))

const { noticeRefusal, preparePayout, registerNotice } =
	await import('../../src/services/noticeOfDefaultApi.js')

describe('noticeOfDefaultApi', () => {
	beforeEach(() => mockPost.mockReset())

	it('registers the notice with its case', async () => {
		mockPost.mockResolvedValueOnce({ data: { id: 'n-1' } })

		expect(await registerNotice('case-1', { receivedOn: '2026-12-01' })).toEqual(
			{ id: 'n-1' },
		)
		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/notices-of-default',
			{
				caseId: 'case-1',
				receivedOn: '2026-12-01',
			},
		)
	})

	it('prepares a payout on the encoded accruing amount', async () => {
		mockPost.mockResolvedValueOnce({ data: { prepared: true } })

		expect(await preparePayout('aa/1', { iban: 'NL00BANK0123456789' })).toEqual({
			prepared: true,
		})
		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/accruing-amounts/aa%2F1/payout',
			{
				iban: 'NL00BANK0123456789',
			},
		)
	})
})

describe('noticeRefusal', () => {
	it('names the day the running term ends', () => {
		const error = {
			response: { data: { refusal: 'term-running', termEnds: '2027-01-15' } },
		}

		expect(noticeRefusal(error, 'fallback')).toBe(
			'The decision term runs until 2027-01-15. A notice of default only counts once the term has passed.',
		)
	})

	it('says the term has not passed when it does not know the end', () => {
		expect(
			noticeRefusal(
				{ response: { data: { refusal: 'term-running' } } },
				'fallback',
			),
		).toBe(
			'The decision term has not passed yet. A notice of default only counts once it has.',
		)
	})

	it("repeats the server's own sentence, then its error, then the fallback", () => {
		expect(
			noticeRefusal(
				{ response: { data: { message: 'Niet toegestaan', error: 'x' } } },
				'fb',
			),
		).toBe('Niet toegestaan')
		expect(
			noticeRefusal({ response: { data: { error: 'Geen zaak' } } }, 'fb'),
		).toBe('Geen zaak')
		expect(noticeRefusal({ response: { data: { message: '' } } }, 'fb')).toBe(
			'fb',
		)
		expect(noticeRefusal(new Error('network'), 'fb')).toBe('fb')
	})
})
