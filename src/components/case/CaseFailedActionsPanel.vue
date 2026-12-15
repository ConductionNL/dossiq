<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="case-failed-actions cn-rule-above" data-testid="case-failed-actions">
		<NcLoadingIcon v-if="loading" :size="24" />

		<p v-else-if="failed" class="case-failed-actions__quiet">
			{{
				t(
					'dossiq',
					'We could not read the failed actions of this case. Try again in a moment.',
				)
			}}
		</p>

		<p
			v-else-if="lines.length === 0"
			class="case-failed-actions__quiet"
			data-testid="case-failed-actions-empty">
			{{ t('dossiq', 'Nothing failed on this case.') }}
		</p>

		<template v-else>
			<ul class="case-failed-actions__list">
				<li
					v-for="line in lines"
					:key="line.key"
					class="case-failed-actions__line"
					:data-kind="line.kind">
					<CnStatusBadge
						class="case-failed-actions__tag"
						:label="line.tag"
						:variant="line.kind === 'duty' ? 'warning' : 'error'"
						size="small" />
					<span class="case-failed-actions__body">
						<span class="case-failed-actions__what">{{
							line.what
						}}</span>
						<span v-if="line.meta" class="case-failed-actions__meta">{{
							line.meta
						}}</span>
						<span class="case-failed-actions__meta">{{
							t('dossiq', 'The requester does not see this line.')
						}}</span>
					</span>
					<NcButton
						v-if="line.kind === 'run'"
						variant="secondary"
						:disabled="retrying === line.uuid"
						@click="retry(line)">
						{{ t('dossiq', 'Try again') }}
					</NcButton>
				</li>
			</ul>
			<p v-if="retryError" class="case-failed-actions__error" role="alert">
				{{ retryError }}
			</p>
			<p v-if="retried" class="case-failed-actions__quiet" role="status">
				{{
					t(
						'dossiq',
						'The action runs again. Its new run shows on the Flows card.',
					)
				}}
			</p>
			<p class="case-failed-actions__quiet">
				{{
					t(
						'dossiq',
						'The handler gets a notice of every failed action; the line stays here until the action succeeds.',
					)
				}}
			</p>
		</template>
	</div>
</template>

<script>
import { CnStatusBadge } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import {
	readFailedActions,
	readUnmetAcknowledgement,
	retryFailedAction,
} from '../../services/caseFailedActions.js'

/**
 * The History tab's last card (board DqZaakHistorie, "Mislukte automatische
 * acties op de tijdlijn"): every automatic action that failed on this case,
 * with the rule, when and why, a retry for a failed run, and an unmet Awb 4:3a
 * acknowledgement duty as an open duty.
 *
 * @spec openspec/specs/automatic-actions/spec.md
 */
export default {
	name: 'CaseFailedActionsPanel',

	components: {
		CnStatusBadge,
		NcButton,
		NcLoadingIcon,
	},

	props: {
		/** The case this card belongs to, bound by CnTabsWidget. */
		objectId: {
			type: [String, Number],
			default: '',
		},
	},

	data() {
		return {
			loading: true,
			failed: false,
			runs: [],
			duty: null,
			/** The run whose retry is in flight. */
			retrying: '',
			retryError: '',
			retried: false,
		}
	},

	computed: {
		/**
		 * The case this card is about.
		 *
		 * @return {string} The case uuid, or the empty string.
		 * @spec openspec/specs/automatic-actions/spec.md
		 */
		caseId() {
			return String(this.objectId || this.$route?.params?.id || '')
		},

		/**
		 * One line per failed run, then the open duty.
		 *
		 * @return {object[]} The lines.
		 * @spec openspec/specs/automatic-actions/spec.md
		 */
		lines() {
			const lines = this.runs.map((run) => ({
				key: 'run-' + run.uuid,
				kind: 'run',
				uuid: run.uuid,
				tag: t('dossiq', 'Failed'),
				what: run.flowName,
				meta: [
					this.momentOf(run.created),
					run.reason
						? t(
								'dossiq',
								'reason: {reason}',
								{ reason: run.reason },
								undefined,
								{ escape: false },
							)
						: '',
				]
					.filter(Boolean)
					.join(' · '),
			}))
			if (this.duty) {
				lines.push({
					key: 'duty',
					kind: 'duty',
					tag: t('dossiq', 'Duty open'),
					what: t(
						'dossiq',
						'Confirmation of receipt not sent: the duty of Awb 4:3a is not met yet',
					),
					meta: this.duty.lastError
						? t(
								'dossiq',
								'reason: {reason}',
								{ reason: this.duty.lastError },
								undefined,
								{ escape: false },
							)
						: '',
				})
			}
			return lines
		},
	},

	watch: {
		caseId: {
			immediate: true,

			/**
			 * Read the failed actions of whichever case this card is now about.
			 *
			 * @return {void}
			 * @spec openspec/specs/automatic-actions/spec.md
			 */
			handler() {
				this.load()
			},
		},
	},

	methods: {
		t,

		/**
		 * Read the failed runs and the duty; a duty that cannot be read leaves
		 * the runs standing.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/automatic-actions/spec.md
		 */
		async load() {
			if (!this.caseId) {
				return
			}
			this.loading = true
			this.failed = false
			try {
				const [runs, duty] = await Promise.all([
					readFailedActions(this.caseId),
					readUnmetAcknowledgement(this.caseId).catch(() => null),
				])
				this.runs = runs
				this.duty = duty
			} catch (error) {
				// eslint-disable-next-line no-console
				console.error(
					'dossiq: could not read the failed actions of the case',
					error,
				)
				this.failed = true
			} finally {
				this.loading = false
			}
		},

		/**
		 * Queue a fresh run of a failed one and read the card again.
		 *
		 * @param {object} line The run's line.
		 * @return {Promise<void>}
		 * @spec openspec/specs/automatic-actions/spec.md
		 */
		async retry(line) {
			this.retrying = line.uuid
			this.retryError = ''
			this.retried = false
			try {
				await retryFailedAction(line.uuid)
				this.retried = true
			} catch (error) {
				this.retryError =
					error?.response?.data?.error
					|| t('dossiq', 'The action could not be started again.')
			} finally {
				this.retrying = ''
			}
		},

		/**
		 * A stored moment as a short date and time, or the empty string.
		 *
		 * @param {string} raw The stored moment.
		 * @return {string} The moment in words.
		 * @spec openspec/specs/automatic-actions/spec.md
		 */
		momentOf(raw) {
			if (!raw) {
				return ''
			}
			const moment = new Date(raw)
			if (Number.isNaN(moment.getTime())) {
				return ''
			}
			return moment.toLocaleString(undefined, {
				day: 'numeric',
				month: 'short',
				hour: '2-digit',
				minute: '2-digit',
			})
		},
	},
}
</script>

<style scoped>
.case-failed-actions__list {
	list-style: none;
	margin: 0;
	padding: 0;
}

.case-failed-actions__line {
	display: flex;
	align-items: flex-start;
	gap: 12px;
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border);
}

.case-failed-actions__body {
	display: flex;
	flex: 1;
	flex-direction: column;
	min-width: 0;
}

.case-failed-actions__what {
	font-weight: 600;
}

.case-failed-actions__meta,
.case-failed-actions__quiet {
	color: var(--color-text-maxcontrast);
}

.case-failed-actions__error {
	color: var(--color-error-text);
}
</style>
