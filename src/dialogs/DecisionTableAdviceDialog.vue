<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!--
	Advice from a decision table, a case page header action.

	GENERIC (decision 182). The case type names the decision table
	(`caseType.adviceDecisionTable`); the inputs, their options and the
	outcomes come from that table through the route, so the same dialog serves
	any procedure with a stored decision table. The handler fills in the
	inputs, asks for advice, and saves either the recommendation or another
	outcome with a reason. The server asks the table again on save, so what is
	recorded as the recommendation is never what the browser sent.

	@spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
-->
<template>
	<NcDialog
		:name="heading"
		data-testid="decision-table-advice-dialog"
		@closing="$emit('close')">
		<div class="decision-advice">
			<p v-if="loading" role="status">
				{{ t('dossiq', 'Reading the decision table') }}
			</p>

			<template v-else-if="saved === null && table !== null">
				<NcSelect
					v-for="input in table.inputs"
					:key="input.name"
					v-model="values[input.name]"
					:data-testid="`decision-table-advice-input-${input.name}`"
					:options="input.options"
					:inputLabel="labelFor(input.name)"
					:clearable="false"
					@update:modelValue="recommendation = null" />

				<NcButton
					data-testid="decision-table-advice-ask"
					:disabled="!canAsk"
					@click="ask">
					{{ t('dossiq', 'Ask for advice') }}
				</NcButton>

				<template v-if="recommendation !== null">
					<p
						class="decision-advice__recommendation"
						data-testid="decision-table-advice-recommendation">
						{{
							t('dossiq', 'The table advises: {outcome}', {
								outcome: recommendation,
							})
						}}
					</p>

					<NcSelect
						v-model="outcome"
						data-testid="decision-table-advice-outcome"
						:options="table.outcomes"
						:inputLabel="t('dossiq', 'Outcome')"
						:clearable="false" />

					<NcTextArea
						v-if="overridden"
						v-model="reason"
						data-testid="decision-table-advice-reason"
						:label="
							t('dossiq', 'Reason for choosing another outcome')
						" />
				</template>
			</template>

			<p
				v-else-if="saved !== null"
				role="status"
				data-testid="decision-table-advice-done">
				{{ t('dossiq', 'The advice is recorded on the case.') }}
			</p>

			<p
				v-if="error"
				class="decision-advice__error"
				role="alert"
				data-testid="decision-table-advice-error">
				{{ error }}
			</p>
		</div>

		<template #actions>
			<template v-if="saved === null">
				<NcButton
					data-testid="decision-table-advice-cancel"
					@click="$emit('close')">
					{{ t('dossiq', 'Cancel') }}
				</NcButton>
				<NcButton
					variant="primary"
					data-testid="decision-table-advice-save"
					:disabled="!canSave"
					@click="save">
					{{ t('dossiq', 'Save') }}
				</NcButton>
			</template>
			<NcButton
				v-else
				data-testid="decision-table-advice-close"
				@click="$emit('close')">
				{{ t('dossiq', 'Close') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script>
import axios from '@nextcloud/axios'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'

const PAGE_REFRESH = 'cn:page:refresh'

/**
 * The message a failed request carries, or the fallback.
 *
 * @param {object} failure The axios failure.
 * @param {string} fallback The sentence when the server gave none.
 * @return {string} The message.
 */
function messageOf(failure, fallback) {
	const data = failure?.response?.data

	return t('dossiq', String(data?.message || data?.error || fallback))
}

export default {
	name: 'DecisionTableAdviceDialog',

	components: {
		NcButton,
		NcDialog,
		NcSelect,
		NcTextArea,
	},

	props: {
		/**
		 * The case. Arrives as the unresolved `@objectId` token from an
		 * `open-modal` action, so the route answers instead.
		 */
		caseId: {
			type: String,
			default: '',
		},

		/** What the dialog is called. */
		title: {
			type: String,
			default: 'Advice from the decision table',
		},

		/** Labels for the table's inputs, by input name; an input without one shows its name. */
		inputLabels: {
			type: Object,
			default: () => ({}),
		},
	},

	emits: ['close'],

	data() {
		return {
			loading: true,
			table: null,
			values: {},
			recommendation: null,
			outcome: null,
			reason: '',
			busy: false,
			error: '',
			saved: null,
		}
	},

	computed: {
		/** @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01 */
		targetCaseId() {
			const given = String(this.caseId || '')
			if (given !== '' && given.startsWith('@') === false) {
				return given
			}

			return String(this.$route?.params?.id ?? '')
		},

		/** @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01 */
		heading() {
			return t('dossiq', this.title)
		},

		/** @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01 */
		canAsk() {
			return (
				this.busy === false
				&& this.table !== null
				&& this.table.inputs.every(
					(input) => String(this.values[input.name] ?? '') !== '',
				)
			)
		},

		/** @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01 */
		overridden() {
			return (
				this.recommendation !== null
				&& this.outcome !== null
				&& this.outcome !== this.recommendation
			)
		},

		/** @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01 */
		canSave() {
			return (
				this.busy === false
				&& this.recommendation !== null
				&& this.outcome !== null
			)
		},
	},

	async mounted() {
		try {
			const { data } = await axios.get(this.url(''))
			this.table = {
				inputs: Array.isArray(data?.inputs) ? data.inputs : [],
				outcomes: Array.isArray(data?.outcomes) ? data.outcomes : [],
			}
		} catch (failure) {
			this.error = messageOf(
				failure,
				t('dossiq', 'The decision table could not be read.'),
			)
		} finally {
			this.loading = false
		}
	},

	methods: {
		t,

		/**
		 * The route under the case's decision advice.
		 *
		 * @param {string} tail The path after `decision-advice`.
		 * @return {string} The URL.
		 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
		 */
		url(tail) {
			return generateUrl(
				`/apps/dossiq/api/cases/${encodeURIComponent(this.targetCaseId)}/decision-advice${tail}`,
			)
		},

		/**
		 * The label of one input.
		 *
		 * @param {string} name The input name.
		 * @return {string} The label.
		 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
		 */
		labelFor(name) {
			return t('dossiq', String(this.inputLabels?.[name] || name))
		},

		/**
		 * Ask the table for its recommendation and preselect it as the outcome.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
		 */
		async ask() {
			this.busy = true
			this.error = ''
			try {
				const { data } = await axios.post(this.url('/recommend'), {
					inputs: this.values,
				})
				this.recommendation = String(data?.recommendation ?? '')
				this.outcome = this.recommendation
				this.reason = ''
			} catch (failure) {
				this.error = messageOf(
					failure,
					t('dossiq', 'The decision table could not give advice.'),
				)
			} finally {
				this.busy = false
			}
		},

		/**
		 * Save the chosen outcome. Another outcome than the advice needs a reason.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
		 */
		async save() {
			this.error = ''
			if (this.overridden && this.reason.trim() === '') {
				this.error = t(
					'dossiq',
					'Give a reason for choosing another outcome',
				)
				return
			}

			this.busy = true
			try {
				const { data } = await axios.post(this.url(''), {
					inputs: this.values,
					outcome: this.outcome,
					reason: this.reason.trim(),
				})
				this.saved = data || {}
				emit(PAGE_REFRESH, {})
			} catch (failure) {
				this.error = messageOf(
					failure,
					t('dossiq', 'This could not be saved.'),
				)
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.decision-advice {
	display: flex;
	flex-direction: column;
	gap: 12px;

	p {
		margin: 0;
	}

	&__recommendation {
		font-weight: bold;
	}

	&__error {
		color: var(--color-error-text);
	}
}
</style>
