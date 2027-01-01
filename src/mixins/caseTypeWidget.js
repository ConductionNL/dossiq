/*!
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

/**
 * A case type widget that saves: keeps `busy`, `error` and `savedNote` while
 * one write runs.
 *
 * @spec exclude shared save state of the case type page widgets, no behaviour of its own
 */
export const caseTypeSaver = {
	data() {
		return {
			busy: false,
			error: '',
			savedNote: '',
		}
	},

	methods: {
		/**
		 * Run one write: on success show the saved sentence, on a refusal the
		 * sentence the refusal reads as.
		 *
		 * @param {object} save The save.
		 * @param {function(): Promise<void>} save.write The write, which applies its own answer.
		 * @param {string} save.saved The sentence shown once it is saved.
		 * @param {function(object): string} save.refusal The sentence a failed write shows.
		 * @return {Promise<void>}
		 * @spec exclude shared save state of the case type page widgets
		 */
		async saveWith({ write, saved, refusal }) {
			this.busy = true
			this.error = ''
			this.savedNote = ''
			try {
				await write()
				this.savedNote = saved
			} catch (error) {
				this.error = refusal(error)
			} finally {
				this.busy = false
			}
		},
	},
}
