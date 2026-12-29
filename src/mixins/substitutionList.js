// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

/**
 * The substitution list both the personal settings and the coordinator admin
 * show: it loads every substitution the caller may see and revokes one. A
 * failure is logged under the component's name and leaves an empty list.
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */
import logger from '../logger.js'
import {
	listSubstitutions,
	revokeSubstitution,
} from '../services/substitutionApi.js'

export const substitutionList = {
	data() {
		return {
			loading: true,
			substitutions: [],
		}
	},

	methods: {
		/** @spec openspec/specs/handler-vervanging-waarneming/spec.md */
		async load() {
			this.loading = true
			try {
				this.substitutions = await listSubstitutions()
			} catch (err) {
				logger.error(`[${this.$options.name}] load failed`, { error: err })
				this.substitutions = []
			} finally {
				this.loading = false
			}
		},

		/**
		 * @param {string} id The substitution to revoke.
		 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
		 */
		async revoke(id) {
			try {
				await revokeSubstitution(id)
				await this.load()
			} catch (err) {
				logger.error(`[${this.$options.name}] revoke failed`, { error: err })
			}
		},
	},
}
