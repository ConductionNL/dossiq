/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * A panel that is about one case: the host binds the case uuid as `objectId`
 * (the route's `id` stands in when it is empty), and the component supplies
 * `load()`, which runs again whenever the case changes.
 *
 * It is a watcher rather than `mounted()` because the tab host mounts a panel
 * before the route has settled on some paths: read once at mount and the id
 * can still be empty.
 *
 * @spec exclude shared panel plumbing, no behaviour of its own
 */
export const caseIdLoader = {
	props: {
		/** The case this panel belongs to, bound by the tab host. */
		objectId: {
			type: [String, Number],
			default: '',
		},
	},

	computed: {
		/**
		 * The case this panel is about.
		 *
		 * @return {string} The case uuid, or the empty string.
		 */
		caseId() {
			return String(this.objectId || this.$route?.params?.id || '')
		},
	},

	watch: {
		caseId: {
			immediate: true,

			/**
			 * Read whichever case the panel is now about.
			 *
			 * @return {void}
			 */
			handler() {
				this.load()
			},
		},
	},
}
