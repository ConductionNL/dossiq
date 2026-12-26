/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The shared read and in-place update of the case-panel stores: a list that
 * lost the object while it was being saved keeps its other objects.
 *
 * @spec openspec/specs/vth-module/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const objectStore = { fetchCollection: vi.fn(), saveObject: vi.fn() }

vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => objectStore,
}))

const { fetchListed, saveListedChange } =
	await import('../../src/store/modules/listedObjects.js')

beforeEach(() => {
	vi.clearAllMocks()
})

describe('saveListedChange', () => {
	it('leaves the list alone when the object left it during the save', async () => {
		const list = [{ id: 'a' }, { id: 'b' }]
		objectStore.saveObject.mockImplementation(async () => {
			list.splice(0, 1)
			return { id: 'a', status: 'done' }
		})

		const saved = await saveListedChange(list, {
			schema: 's',
			id: 'a',
			changes: () => ({ status: 'done' }),
		})

		expect(saved).toEqual({ id: 'a', status: 'done' })
		expect(list).toEqual([{ id: 'b' }])
	})

	it('saves the current object with the changes on top', async () => {
		const list = [{ id: 'a', status: 'open', note: 'n' }]
		objectStore.saveObject.mockImplementation(async (schema, object) => ({
			...object,
			saved: schema,
		}))

		await saveListedChange(list, {
			schema: 's',
			id: 'a',
			changes: (current) => ({ status: `${current.status}-closed` }),
		})

		expect(list).toEqual([
			{ id: 'a', status: 'open-closed', note: 'n', saved: 's' },
		])
	})
})

describe('fetchListed', () => {
	it('asks for at most 100 objects matching the filter', async () => {
		objectStore.fetchCollection.mockResolvedValue(null)

		expect(await fetchListed('s', { case: 'c1' })).toEqual([])
		expect(objectStore.fetchCollection).toHaveBeenCalledWith('s', {
			case: 'c1',
			limit: 100,
		})
	})
})
