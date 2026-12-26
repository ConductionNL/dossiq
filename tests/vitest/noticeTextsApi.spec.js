/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The notice-texts settings client: one route per notice key, and only the
 * fields the route reads are sent.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
const mockPut = vi.fn()
const mockPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...a) => mockGet(...a),
		put: (...a) => mockPut(...a),
		post: (...a) => mockPost(...a),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

const { listNoticeTexts, previewNoticeText, restoreNoticeText, saveNoticeText } =
	await import('../../src/services/noticeTextsApi.js')

const BASE = '/apps/dossiq/api/settings/notice-texts'

describe('noticeTextsApi', () => {
	beforeEach(() => {
		mockGet.mockReset()
		mockPut.mockReset()
		mockPost.mockReset()
	})

	it('lists the notices, and an answer without a list as none', async () => {
		mockGet.mockResolvedValueOnce({ data: { notices: [{ key: 'a' }] } })
		expect(await listNoticeTexts()).toEqual([{ key: 'a' }])
		expect(mockGet).toHaveBeenCalledWith(BASE)

		mockGet.mockResolvedValueOnce({ data: { notices: 'x' } })
		expect(await listNoticeTexts()).toEqual([])
	})

	it('saves only the subject and body, under the encoded key', async () => {
		mockPut.mockResolvedValueOnce({ data: { saved: true } })

		expect(
			await saveNoticeText('status changed', {
				subject: 'S',
				body: 'B',
				extra: 1,
			}),
		).toEqual({ saved: true })
		expect(mockPut).toHaveBeenCalledWith(`${BASE}/status%20changed`, {
			subject: 'S',
			body: 'B',
		})
	})

	it('restores a text on its restore route', async () => {
		mockPost.mockResolvedValueOnce({ data: { restored: true } })

		expect(await restoreNoticeText('decision')).toEqual({ restored: true })
		expect(mockPost).toHaveBeenCalledWith(`${BASE}/decision/restore`)
	})

	it('previews a text for a case number', async () => {
		mockPost.mockResolvedValueOnce({ data: { body: 'Zaak 7' } })

		expect(
			await previewNoticeText('decision', {
				subject: 'S',
				body: 'B',
				caseNumber: '2026-7',
			}),
		).toEqual({ body: 'Zaak 7' })
		expect(mockPost).toHaveBeenCalledWith(`${BASE}/decision/preview`, {
			subject: 'S',
			body: 'B',
			caseNumber: '2026-7',
		})
	})
})
