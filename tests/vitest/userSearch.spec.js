/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The user and group pickers read Nextcloud's sharee search: nothing under two
 * characters, exact matches first, only entries of the type asked for, and an
 * empty list rather than an error when the search fails.
 *
 * @spec openspec/specs/advice-management/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const get = vi.fn()
let failWith = null

vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => (failWith ? Promise.reject(failWith) : get(...args)) } }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (path) => `/ocs/${path}` }))

const { searchGroups, searchUsers } = await import('../../src/services/userSearch.js')

const entry = (shareType, shareWith, label) => ({ label, value: { shareType, shareWith } })

beforeEach(() => {
	get.mockReset()
	failWith = null
})

describe('searchUsers', () => {
	it('asks for nothing under two characters', async () => {
		expect(await searchUsers('a')).toEqual([])
		expect(await searchUsers('  b ')).toEqual([])
		expect(await searchUsers(undefined)).toEqual([])
		expect(get).not.toHaveBeenCalled()
	})

	it('asks the sharee search for users with the trimmed term', async () => {
		get.mockResolvedValue({ data: { ocs: { data: {} } } })
		await searchUsers('  an ')
		expect(get).toHaveBeenCalledWith('/ocs/apps/files_sharing/api/v1/sharees', {
			params: { search: 'an', itemType: 'file', perPage: 20, shareType: [0], format: 'json' },
		})
	})

	it('lists exact matches first, keeps only users with an id, and labels by id when unnamed', async () => {
		get.mockResolvedValue({
			data: {
				ocs: {
					data: {
						exact: { users: [entry(0, 'anouk', 'Anouk Bakker')] },
						users: [entry(0, 'jan', ''), entry(1, 'group-a', 'A group'), entry(0, '', 'No id'), null],
					},
				},
			},
		})
		expect(await searchUsers('an')).toEqual([
			{ id: 'anouk', label: 'Anouk Bakker' },
			{ id: 'jan', label: 'jan' },
		])
	})

	it('finds nobody when the answer has no data or the search fails', async () => {
		get.mockResolvedValue({ data: null })
		expect(await searchUsers('an')).toEqual([])
		failWith = new Error('503')
		expect(await searchUsers('an')).toEqual([])
	})
})

describe('searchGroups', () => {
	it('asks for groups and keeps only group entries', async () => {
		get.mockResolvedValue({
			data: { ocs: { data: { exact: { groups: [entry(1, 'woo', 'Woo')] }, groups: [entry(1, 'zaken', ''), entry(0, 'anouk', 'Anouk')], users: [entry(0, 'x', 'X')] } } },
		})
		expect(await searchGroups('wo')).toEqual([
			{ id: 'woo', label: 'Woo' },
			{ id: 'zaken', label: 'zaken' },
		])
		expect(get.mock.calls[0][1].params.shareType).toEqual([1])
	})

	it('asks for nothing under two characters and finds nobody on a failed search', async () => {
		expect(await searchGroups('w')).toEqual([])
		expect(get).not.toHaveBeenCalled()
		failWith = new Error('503')
		expect(await searchGroups('wo')).toEqual([])
	})
})
