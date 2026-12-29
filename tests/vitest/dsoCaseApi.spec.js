/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The DSO case client: forward a case or start a collaboration under the
 * fields the routes read, and say in words why the DSO refused.
 *
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { post: (...a) => mockPost(...a) } }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (u, params = {}) =>
		u.replace(/{(\w+)}/g, (_, k) => encodeURIComponent(params[k])),
}))
vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))

const { dsoCaseUrl, dsoErrorOf, forwardCase, startCollaboration } =
	await import('../../src/services/dsoCaseApi.js')

describe('dsoCaseApi', () => {
	beforeEach(() => mockPost.mockReset())

	it('builds the route of a case action', () => {
		expect(dsoCaseUrl('case-1', 'doorsturen')).toBe(
			'/apps/dossiq/api/dso/cases/case-1/doorsturen',
		)
	})

	it('forwards a case to another competent authority, with the reason', async () => {
		mockPost.mockResolvedValueOnce({ data: { forwarded: true } })

		expect(
			await forwardCase('case-1', {
				authority: 'gm0363',
				note: 'Niet bevoegd',
			}),
		).toEqual({
			forwarded: true,
		})
		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/dso/cases/case-1/doorsturen',
			{
				targetBevoegdGezag: 'gm0363',
				reason: 'Niet bevoegd',
			},
		)
	})

	it('starts a collaboration with the authority it asks, and why', async () => {
		mockPost.mockResolvedValueOnce({ data: { started: true } })

		expect(
			await startCollaboration('case-2', {
				authority: 'pv27',
				note: 'Provinciaal belang',
			}),
		).toEqual({ started: true })
		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/dso/cases/case-2/samenwerking',
			{
				requestedCompetentAuthority: 'pv27',
				rationale: 'Provinciaal belang',
			},
		)
	})

	it('says why the DSO refused, by status', () => {
		expect(dsoErrorOf({ response: { status: 403 } })).toBe(
			'You may not change this case.',
		)
		expect(dsoErrorOf({ response: { status: 404 } })).toBe(
			'This case could not be found.',
		)
		expect(dsoErrorOf(new Error('timeout'))).toBe(
			'The DSO could not be reached. Nothing was sent; try again later.',
		)
	})
})
