// @vitest-environment jsdom
/**
 * The admin form answers the page's settings reads in its own request
 * (lib/Settings/AdminSettingsReads.php); the page reads them from its initial
 * state, the settings store takes the settings answer without a GET, and the
 * admin page starts its first load from it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */

import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const state = { settingsReads: undefined, throws: false }

vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) => {
		if (key !== 'settingsReads') {
			return fallback
		}
		if (state.throws) {
			throw new Error('Could not find initial state settingsReads of dossiq')
		}
		return state.settingsReads === undefined ? fallback : state.settingsReads
	},
}))

const { adminBootReads, SETTINGS_PATH } =
	await import('../../src/services/adminBootReads.js')
const { useSettingsStore } = await import('../../src/store/modules/settings.js')

beforeEach(() => {
	state.settingsReads = undefined
	state.throws = false
	setActivePinia(createPinia())
	axios.get.mockReset()
})

describe('adminBootReads', () => {
	it('answers the reads the form provided, by path', () => {
		state.settingsReads = { [SETTINGS_PATH]: { config: { register: 'dossiq' } } }
		expect(adminBootReads()).toEqual({
			'/apps/dossiq/api/settings': { config: { register: 'dossiq' } },
		})
	})

	it('is an empty map off the admin page, for an empty PHP array, or when the state cannot be read', () => {
		expect(adminBootReads()).toEqual({})
		state.settingsReads = []
		expect(adminBootReads()).toEqual({})
		state.settingsReads = null
		expect(adminBootReads()).toEqual({})
		state.throws = true
		expect(adminBootReads()).toEqual({})
	})
})

describe('the settings store with an answer the page already has', () => {
	it('takes the answer without sending a GET', async () => {
		const store = useSettingsStore()
		await store.fetchSettings({
			config: { register: 'boot' },
			openRegisters: true,
			isAdmin: true,
		})
		expect(axios.get).not.toHaveBeenCalled()
		expect([
			store.config,
			store.openRegisters,
			store.isAdmin,
			store.initialized,
		]).toEqual([{ register: 'boot' }, true, true, true])
	})

	it('reads the settings when it has no answer', async () => {
		axios.get.mockResolvedValueOnce({ data: { config: { register: 'read' } } })
		const store = useSettingsStore()
		await store.fetchSettings()
		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(store.config).toEqual({ register: 'read' })
	})
})
