import { sharedSettingsRead } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { defineStore } from 'pinia'
import { guarded, jsonAnswer, jsonRequest } from './storeRequest.js'

const SETTINGS = '/apps/dossiq/api/settings'

export const useSettingsStore = defineStore('settings', {
	state: () => ({
		config: null,
		openRegisters: false,
		isAdmin: false,
		loading: false,
		error: null,
		initialized: false,
	}),
	getters: {
		isLoading: (state) => state.loading,
		getError: (state) => state.error,
		isInitialized: (state) => state.initialized,
		getConfig: (state) => state.config,
		hasOpenRegisters: (state) => state.openRegisters,
		getIsAdmin: (state) => state.isAdmin,
	},
	actions: {
		/**
		 * Read the settings, joining an identical read still in flight (the
		 * admin page's settings sections and AdminRoot read the same address),
		 * so a page load sends one GET. An answer the page already has (the
		 * admin form's boot read) is taken as it is, without a read.
		 *
		 * @param {object} [answer] The settings body the page already has.
		 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-admin-settings/tasks.md
		 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
		 */
		async fetchSettings(answer) {
			return guarded(this, {
				work: async () => {
					const data =
						answer && typeof answer === 'object'
							? answer
							: await readSettings()
					keepSettings(this, data)

					return this.config
				},
				failed: (error) =>
					console.error('Error fetching Dossiq settings:', error),
			})
		},

		/**
		 * @param {object} settingsData The settings data.
		 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-admin-settings/tasks.md
		 */
		async saveSettings(settingsData) {
			return guarded(this, {
				work: async () => {
					const data = await jsonAnswer(
						await jsonRequest(SETTINGS, {
							method: 'POST',
							body: settingsData,
						}),
						'Failed to save settings',
					)
					this.config = data.config || data

					return this.config
				},
				failed: (error) =>
					console.error('Error saving Dossiq settings:', error),
			})
		},
	},
})

/**
 * Keep a settings answer in the store and mark it read.
 *
 * @param {object} store The settings store.
 * @param {object} data The settings answer.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */
function keepSettings(store, data) {
	store.config = data.config || data
	store.openRegisters = data.openRegisters ?? false
	store.isAdmin = data.isAdmin ?? false
	store.initialized = true
}

/**
 * GET dossiq's settings through the shared in-flight read; a refused answer
 * is the same error the store has always reported.
 *
 * @return {Promise<object>} The body.
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */
async function readSettings() {
	const url = generateUrl(SETTINGS)
	try {
		const response = await sharedSettingsRead(url, () => axios.get(url))
		return response?.data ?? {}
	} catch (error) {
		if (error?.response) {
			throw new Error(
				`Failed to fetch settings: ${error.response.statusText ?? ''}`,
				{ cause: error },
			)
		}
		throw error
	}
}
