/*!
 * The page carries the reader's teams (`me_team`), so `@myTeam` resolves
 * without GET /api/me/team; without it the two loaders share one request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/my-team/spec.md#requirement-the-team-queue-opens-on-the-readers-team
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const get = vi.fn()
let carried = null
vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => get(...args) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => `/index.php${url}` }))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) =>
		app === 'dossiq' && key === 'me_team' && carried !== null
			? carried
			: fallback,
}))

const { fetchMyTeam, fetchMyTeamName, readMyTeam } =
	await import('../../src/services/myTeamSource.js')

beforeEach(() => {
	get.mockReset()
	carried = null
})

describe("the reader's team from the page", () => {
	it('reads the team and its name from the initial state without a request', async () => {
		carried = {
			groupId: 'woo',
			name: 'Woo en informatie',
			groupIds: ['woo', 'vergunningen'],
			names: ['Woo en informatie', 'Vergunningen'],
		}
		await expect(fetchMyTeam()).resolves.toEqual(['woo', 'vergunningen'])
		await expect(fetchMyTeamName()).resolves.toBe(
			'Woo en informatie, Vergunningen',
		)
		expect(get).not.toHaveBeenCalled()
	})

	it('reads a user in no team from the initial state as no team', async () => {
		carried = { groupId: null, name: null, groupIds: [], names: [] }
		await expect(fetchMyTeam()).resolves.toBeNull()
		expect(get).not.toHaveBeenCalled()
	})

	it('asks the endpoint once for both loaders when the page carries nothing', async () => {
		let answer
		get.mockReturnValue(
			new Promise((resolve) => {
				answer = resolve
			}),
		)
		const team = fetchMyTeam()
		const name = fetchMyTeamName()
		answer({
			data: { groupId: 'woo', name: 'Woo', groupIds: ['woo'], names: ['Woo'] },
		})
		await expect(team).resolves.toBe('woo')
		await expect(name).resolves.toBe('Woo')
		expect(get).toHaveBeenCalledTimes(1)
		expect(get).toHaveBeenCalledWith('/index.php/apps/dossiq/api/me/team')
	})

	it('asks again after a failed read', async () => {
		get.mockRejectedValueOnce(new Error('503')).mockResolvedValueOnce({
			data: { groupId: 'woo' },
		})
		await expect(readMyTeam()).resolves.toBeNull()
		await expect(fetchMyTeam()).resolves.toBe('woo')
		expect(get).toHaveBeenCalledTimes(2)
	})
})
