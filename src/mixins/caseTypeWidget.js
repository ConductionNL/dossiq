/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * A widget on a case type's detail page: the case type is the route's id.
 *
 * @spec exclude shared declaration of the case type page widgets, no behaviour of its own
 */
export const caseTypeWidget = {
	computed: {
		/**
		 * @return {string} The case type id from the route.
		 * @spec exclude shared declaration of the case type page widgets
		 */
		caseTypeId() {
			return String(this.$route?.params?.id ?? '')
		},
	},
}

/**
 * A case type widget that reads what it shows whenever the route's case type
 * changes: the component supplies `read()`, this supplies the loading and
 * failed flags around it.
 *
 * @spec exclude shared lifecycle of the case type page widgets, no behaviour of its own
 */
export const caseTypeReader = {
	mixins: [caseTypeWidget],

	data() {
		return {
			loading: true,
			failed: false,
		}
	},

	watch: {
		caseTypeId: {
			immediate: true,

			/**
			 * @return {void}
			 * @spec exclude shared lifecycle of the case type page widgets
			 */
			handler() {
				this.load()
			},
		},
	},

	methods: {
		/**
		 * Run the component's `read()` with the loading and failed flags kept.
		 *
		 * @return {Promise<void>} When the read has finished or failed.
		 * @spec exclude shared lifecycle of the case type page widgets
		 */
		async load() {
			if (this.caseTypeId === '') {
				this.loading = false
				return
			}

			this.loading = true
			this.failed = false
			try {
				await this.read()
			} catch {
				this.failed = true
			} finally {
				this.loading = false
			}
		},
	},
}
