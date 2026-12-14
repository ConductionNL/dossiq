// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Page edits an administrator saves in buildiq edit mode are stored in
 * buildiq's app-override store and come back for every user
 * (dashboard-layout-is-the-administrators task 6). Before, dossiq passed no
 * persistManifestDelta to CnAppRoot, so Save page sent nothing and the added
 * widget was gone on the next load, for the administrator and everyone else.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-layout-is-the-administrators/tasks.md#task-6
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
const mockPut = vi.fn()
const mockDelete = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...a) => mockGet(...a),
		put: (...a) => mockPut(...a),
		delete: (...a) => mockDelete(...a),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

const enabled = { buildiq: true, openbuild: false }
vi.mock('@conduction/nextcloud-vue', async (importOriginal) => ({
	...(await importOriginal()),
	useAppStatus: (id) => ({ enabled: { value: Boolean(enabled[id]) } }),
}))

const {
	applyOverrides,
	cumulativeDelta,
	editBase,
	loadPersistedOverrides,
	persistOverrides,
} = await import('../../src/services/persistedOverrides.js')

const URL = '/apps/buildiq/api/app-overrides/dossiq'

/**
 * A built manifest with one dashboard page holding one widget.
 *
 * @return {object}
 */
function built() {
	return {
		version: '1.0.0',
		pages: [
			{
				id: 'Dashboard',
				type: 'dashboard',
				config: {
					widgets: [{ id: 'stuck', type: 'list', title: 'Stuck cases' }],
				},
			},
			{ id: 'Cases', type: 'index', config: {} },
		],
	}
}

const followed = { id: 'followed-2', type: 'list', title: 'Cases you follow' }
const addFollowed = { pages: [{ id: 'Dashboard', config: { widgets: [followed] } }] }

describe('persistedOverrides', () => {
	beforeEach(() => {
		mockGet.mockReset()
		mockPut.mockReset().mockResolvedValue({ data: {} })
		mockDelete.mockReset().mockResolvedValue({ data: {} })
		enabled.buildiq = true
		enabled.openbuild = false
	})

	it('loads the stored delta from buildiq', async () => {
		mockGet.mockResolvedValue({ data: addFollowed })
		await expect(loadPersistedOverrides()).resolves.toEqual(addFollowed)
		expect(mockGet).toHaveBeenCalledWith(URL, { timeout: 8000 })
	})

	it('asks nothing when buildiq is not enabled for the user', async () => {
		enabled.buildiq = false
		await expect(loadPersistedOverrides()).resolves.toBeNull()
		expect(mockGet).not.toHaveBeenCalled()
	})

	it('falls back to the shipped pages on a failure or an empty answer', async () => {
		mockGet.mockRejectedValueOnce({ response: { status: 404 } })
		await expect(loadPersistedOverrides()).resolves.toBeNull()
		mockGet.mockRejectedValueOnce(new Error('timeout'))
		await expect(loadPersistedOverrides()).resolves.toBeNull()
		mockGet.mockResolvedValueOnce({ data: {} })
		await expect(loadPersistedOverrides()).resolves.toBeNull()
		mockGet.mockResolvedValueOnce({ data: [] })
		await expect(loadPersistedOverrides()).resolves.toBeNull()
	})

	it('applies a stored widget to the Dashboard and leaves the base untouched', () => {
		const base = built()
		const merged = applyOverrides(base, addFollowed)
		expect(merged.pages[0].config.widgets.map((w) => w.title)).toEqual([
			'Stuck cases',
			'Cases you follow',
		])
		expect(base.pages[0].config.widgets).toHaveLength(1)
		expect(applyOverrides(base, null)).toBe(base)
	})

	it('stores the edit against the built manifest and keeps earlier edits', async () => {
		const base = built()
		const stored = { pages: [{ id: 'Cases', config: { title: 'All cases' } }] }
		const next = await persistOverrides(base, stored, addFollowed)
		expect(mockPut).toHaveBeenCalledWith(URL, next)
		const shown = applyOverrides(base, next)
		expect(shown.pages[0].config.widgets.map((w) => w.id)).toEqual([
			'stuck',
			'followed-2',
		])
		expect(shown.pages[1].config.title).toBe('All cases')
	})

	it('records a removed widget as a remove marker', () => {
		const edit = {
			pages: [
				{
					id: 'Dashboard',
					config: { widgets: [{ id: 'stuck', $op: 'remove' }] },
				},
			],
		}
		const next = cumulativeDelta(built(), null, edit)
		expect(applyOverrides(built(), next).pages[0].config.widgets).toEqual([])
	})

	it('clears the store when every edit is undone', async () => {
		const undo = {
			pages: [
				{
					id: 'Dashboard',
					config: { widgets: [{ id: 'followed-2', $op: 'remove' }] },
				},
			],
		}
		const next = await persistOverrides(built(), addFollowed, undo)
		expect(next).toEqual({})
		expect(mockPut).not.toHaveBeenCalled()
		expect(mockDelete).toHaveBeenCalledWith(URL)
	})

	it('keeps a pristine base, because the editor edits the shown manifest in place', async () => {
		const base = built()
		const pristine = editBase(base)
		// The shown manifest shares the Dashboard page with the built one (the
		// keyed merge copies only what it changes), so an in-place edit of it
		// reaches the built manifest too.
		const shown = applyOverrides(base, {
			pages: [{ id: 'Cases', config: { title: 'All cases' } }],
		})
		shown.pages[0].config.widgets.push({ ...followed })
		expect(base.pages[0].config.widgets).toHaveLength(2)
		const next = await persistOverrides(pristine, null, addFollowed)
		expect(mockPut).toHaveBeenCalledWith(URL, next)
		expect(
			applyOverrides(built(), next).pages[0].config.widgets.map((w) => w.id),
		).toEqual(['stuck', 'followed-2'])
	})

	it('copies nothing when buildiq is not enabled', () => {
		enabled.buildiq = false
		expect(editBase(built())).toBeNull()
	})

	it('throws when the store refuses, so the editor keeps the edit', async () => {
		mockPut.mockRejectedValueOnce(new Error('403'))
		await expect(persistOverrides(built(), null, addFollowed)).rejects.toThrow(
			'403',
		)
	})
})
