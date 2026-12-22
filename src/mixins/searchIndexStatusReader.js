/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { searchIndexStatus } from '../services/searchIndexApi.js'

/**
 * Reads what OpenRegister says about its search index into the component's
 * `loading`, `error` and `status` data.
 *
 * @spec exclude shared read of the index status, no behaviour of its own
 */
export const searchIndexStatusReader = {
	methods: {
		/**
		 * Read the index status.
		 *
		 * @return {Promise<void>} When the read has finished.
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				this.status = await searchIndexStatus()
			} catch (e) {
				this.error = String(e?.message ?? e)
			} finally {
				this.loading = false
			}
		},
	},
}
