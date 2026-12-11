<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  A user's own email-to-case matching: which of their Mail accounts is read,
  whether it is read at all, and what the last check did. Everything here is
  the caller's own; the server takes the user from the session and refuses an
  account that is not theirs.

  @spec openspec/specs/email-case-matching/spec.md
-->
<template>
	<div class="case-email-match">
		<NcLoadingIcon v-if="loading" :size="32" />

		<template v-else>
			<NcNoteCard
				v-if="!instanceEnabled"
				type="info"
				data-testid="case-email-match-instance-off">
				{{
					t(
						'dossiq',
						'Your administrator has not switched this on yet. Your choice is saved and takes effect once they do.',
					)
				}}
			</NcNoteCard>

			<NcNoteCard
				v-if="accounts.length === 0"
				type="warning"
				data-testid="case-email-match-no-accounts">
				{{ t('dossiq', 'Add a mail account in the Mail app first.') }}
			</NcNoteCard>

			<NcSelect
				v-model="accountOption"
				:inputLabel="t('dossiq', 'Mail account')"
				:options="accountOptions"
				:disabled="saving || accounts.length === 0"
				:clearable="false"
				data-testid="case-email-match-account" />

			<NcCheckboxRadioSwitch
				:modelValue="enabled"
				type="switch"
				:disabled="saving || account === 0"
				data-testid="case-email-match-enabled"
				@update:modelValue="onToggle">
				{{ t('dossiq', 'Link mail from this account to my cases') }}
			</NcCheckboxRadioSwitch>

			<p class="case-email-match__help">
				{{
					t(
						'dossiq',
						'Only the subject and the start of each message are read. Only cases you work on are linked.',
					)
				}}
			</p>

			<p
				v-if="saving"
				class="case-email-match__saving"
				data-testid="case-email-match-saving">
				<NcLoadingIcon :size="16" />
				{{ t('dossiq', 'Saving…') }}
			</p>

			<NcNoteCard
				v-if="feedback"
				:type="feedback.type"
				data-testid="case-email-match-feedback">
				{{ feedback.message }}
			</NcNoteCard>

			<p
				class="case-email-match__status"
				data-testid="case-email-match-status">
				{{ statusText }}
			</p>
		</template>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import {
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
} from '@nextcloud/vue'
import { loadOnMount } from '../../mixins/loadOnMount.js'

/**
 * The endpoint for the caller's own settings.
 *
 * @type {string}
 */
const SETTINGS_URL = '/apps/dossiq/api/settings/email-case-matching'

/**
 * What each refusal code the matcher records means to the user.
 *
 * @spec openspec/specs/email-case-matching/spec.md
 * @return {{[key: string]: string}} The messages, by code.
 */
export function refusalMessages() {
	return {
		account_not_owned: t(
			'dossiq',
			'The chosen account is not yours, so nothing was read.',
		),
		pattern_invalid: t(
			'dossiq',
			'The case number pattern is broken. Ask your administrator to fix it.',
		),
		register_unconfigured: t(
			'dossiq',
			'Cases are not set up yet. Ask your administrator.',
		),
		openregister_unavailable: t(
			'dossiq',
			'Cases could not be reached. The next check tries again.',
		),
		scope_unavailable: t(
			'dossiq',
			'Your access could not be checked, so nothing was linked.',
		),
		email_leaf_unavailable: t(
			'dossiq',
			'Mail linking is not available here. Ask your administrator.',
		),
		run_failed: t(
			'dossiq',
			'The last check failed. The next check tries again.',
		),
	}
}

export default {
	name: 'CaseEmailMatchSettings',
	components: {
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
	},

	mixins: [loadOnMount],

	data() {
		return {
			loading: true,
			saving: false,
			instanceEnabled: false,
			enabled: false,
			account: 0,
			accounts: [],
			status: null,
			feedback: null,
			confirmed: null,
		}
	},

	computed: {
		/**
		 * The caller's Mail accounts as select options.
		 *
		 * @spec openspec/specs/email-case-matching/spec.md
		 * @return {Array<object>} The options.
		 */
		accountOptions() {
			return this.accounts.map((a) => ({
				id: a.id,
				label: a.email ? `${a.name} (${a.email})` : a.name,
			}))
		},

		/**
		 * The chosen account as an option, or null.
		 *
		 * @spec openspec/specs/email-case-matching/spec.md
		 */
		accountOption: {
			/**
			 * @spec openspec/specs/email-case-matching/spec.md
			 * @return {object|null} The option.
			 */
			get() {
				return this.accountOptions.find((o) => o.id === this.account) || null
			},

			/**
			 * Choosing an account saves it straight away, like every other
			 * personal setting (#5343).
			 *
			 * @spec openspec/specs/email-case-matching/spec.md
			 * @param {object|null} option The option.
			 * @return {void}
			 */
			set(option) {
				const account = option ? option.id : 0
				if (account === this.account) {
					return
				}
				this.account = account
				if (account !== 0) {
					this.save()
				}
			},
		},

		/**
		 * One line saying what the last check did, or why it did nothing.
		 *
		 * @spec openspec/specs/email-case-matching/spec.md
		 * @return {string} The line.
		 */
		statusText() {
			if (!this.status || !this.status.lastRunAt) {
				return t(
					'dossiq',
					'Not checked yet. The first check starts at your newest mail, so older mail is not linked.',
				)
			}
			if (this.status.error) {
				return (
					refusalMessages()[this.status.error]
					|| t(
						'dossiq',
						'The last check failed. The next check tries again.',
					)
				)
			}
			return t(
				'dossiq',
				'Last check: {when}. Messages read: {scanned}. Links made: {linked}.',
				{
					when: new Date(this.status.lastRunAt).toLocaleString(),
					scanned: this.status.scanned,
					linked: this.status.linked,
				},
			)
		},
	},

	methods: {
		/**
		 * Take the server's answer as the state on screen.
		 *
		 * @spec openspec/specs/email-case-matching/spec.md
		 * @param {object} data The settings payload.
		 * @return {void}
		 */
		apply(data) {
			this.instanceEnabled = data.instanceEnabled === true
			this.enabled = data.enabled === true
			this.account = Number(data.account) || 0
			this.accounts = Array.isArray(data.accounts) ? data.accounts : []
			this.status = data.status || null
			this.confirmed = { enabled: this.enabled, account: this.account }
		},

		/**
		 * Read the caller's settings, accounts and last run.
		 *
		 * @spec openspec/specs/email-case-matching/spec.md
		 * @return {Promise<void>}
		 */
		async load() {
			this.loading = true
			try {
				const { data } = await axios.get(generateUrl(SETTINGS_URL))
				this.apply(data)
			} catch {
				this.feedback = {
					type: 'error',
					message: t(
						'dossiq',
						'Could not load your settings. Reload the page to try again.',
					),
				}
			} finally {
				this.loading = false
			}
		},

		/**
		 * Flipping the switch saves straight away (#5343).
		 *
		 * @spec openspec/specs/email-case-matching/spec.md
		 * @param {boolean} value The new switch state.
		 * @return {Promise<void>}
		 */
		onToggle(value) {
			this.enabled = value === true
			return this.save()
		},

		/**
		 * Save the caller's choice. A refused save puts the screen back on
		 * what the server last confirmed, so it never shows an unsaved state.
		 *
		 * @spec openspec/specs/email-case-matching/spec.md
		 * @return {Promise<void>}
		 */
		async save() {
			this.saving = true
			this.feedback = null
			const confirmed = this.confirmed
			try {
				const { data } = await axios.put(generateUrl(SETTINGS_URL), {
					enabled: this.enabled,
					account: this.account,
				})
				this.apply(data)
				this.feedback = {
					type: 'success',
					message: t(
						'dossiq',
						'Saved. New mail is checked every five minutes.',
					),
				}
			} catch (error) {
				const status = error?.response?.status
				let message = t('dossiq', 'Could not save. Try again.')
				if (status === 403) {
					message = t('dossiq', 'That mail account is not yours.')
				} else if (status === 400) {
					message = t('dossiq', 'Choose a mail account first.')
				}
				this.feedback = { type: 'error', message }
				if (confirmed) {
					this.enabled = confirmed.enabled
					this.account = confirmed.account
				}
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.case-email-match {
	display: flex;
	flex-direction: column;
	gap: 12px;
	max-width: 600px;
}

.case-email-match__help,
.case-email-match__status {
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.case-email-match__saving {
	display: flex;
	align-items: center;
	gap: 6px;
	margin: 0;
	color: var(--color-text-maxcontrast);
}
</style>
