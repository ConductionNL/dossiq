/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { subscribe, unsubscribe } from '@nextcloud/event-bus'

/** The signal a save anywhere on the page raises so its widgets read again. */
const PAGE_REFRESH = 'cn:page:refresh'

/**
 * Reads what the widget shows once it is mounted and again on every page
 * refresh signal; the component supplies `load()`.
 *
 * @spec exclude shared lifecycle of the case type page widgets, no behaviour of its own
 */
export const readsOnPageRefresh = {
	/**
	 * @return {Promise<void>} When the first read has finished.
	 */
	async mounted() {
		subscribe(PAGE_REFRESH, this.load)
		await this.load()
	},

	beforeUnmount() {
		unsubscribe(PAGE_REFRESH, this.load)
	},
}
