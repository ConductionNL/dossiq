// @vitest-environment jsdom
/**
 * The settings store joins a settings read the admin page's sections still
 * have in flight, so one page load sends one GET /api/settings.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */

import { sharedSettingsRead } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))

const { useSettingsStore } = await import('../../src/store/modules/settings.js')

describe('settings store shared read', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		axios.get.mockReset()
	})

	it('joins the read already in flight instead of sending its own', async () => {
		let answer
		axios.get.mockImplementationOnce(
			() =>
				new Promise((resolve) => {
					answer = resolve
				}),
		)
		const sections = sharedSettingsRead(
			'/index.php/apps/dossiq/api/settings',
			() => axios.get('/index.php/apps/dossiq/api/settings'),
		)
		const store = useSettingsStore()
		const own = store.fetchSettings()
		await Promise.resolve()
		answer({ data: { config: { register: 'dossiq' }, isAdmin: true } })
		await Promise.all([sections, own])
		expect(axios.get).toHaveBeenCalledTimes(1)
		expect([store.config, store.isAdmin, store.initialized]).toEqual([
			{ register: 'dossiq' },
			true,
			true,
		])
	})

	it('sends a new read once the earlier one answered', async () => {
		axios.get.mockResolvedValue({ data: { config: { register: 'a' } } })
		const store = useSettingsStore()
		await store.fetchSettings()
		await store.fetchSettings()
		expect(axios.get).toHaveBeenCalledTimes(2)
	})
})
