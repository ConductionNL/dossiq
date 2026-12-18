<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2
-->
<!--
	Deviate from a calculated recommendation with a reason (#6061). A
	recommendation is an audit record: what was advised and by whom never
	changes. This dialog only records the outcome actually chosen and why,
	posting to the endpoint the manifest names, which checks the reason and
	the caller's right to handle the case. Nothing here is named after a
	procedure: the endpoint and the outcomes come from the manifest.

	@spec openspec/specs/enforcement-lhs/spec.md
-->
<template>
	<CnDialog
		width="confirm"
		:open="true"
		:name="t('dossiq', 'Deviate with a reason')"
		data-testid="record-deviation-dialog"
		@update:open="
			(v) => {
				if (!v) $emit('close')
			}
		">
		<div class="record-deviation">
			<p class="record-deviation__note">
				{{
					t(
						'dossiq',
						'The recommendation stays as it was calculated. You record the outcome you choose instead and why.',
					)
				}}
			</p>

			<NcSelect
				v-model="outcome"
				data-testid="record-deviation-outcome"
				:inputLabel="t('dossiq', 'Outcome you choose')"
				:options="outcomeOptions"
				:reduce="(option) => option.value"
				label="label"
				:clearable="false" />

			<NcTextArea
				v-model="reason"
				data-testid="record-deviation-reason"
				:label="t('dossiq', 'Reason for the deviation')"
				:helperText="reasonHelp"
				resize="vertical" />

			<p
				v-if="error"
				class="record-deviation__error"
				role="alert"
				data-testid="record-deviation-error">
				{{ error }}
			</p>
		</div>

		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('dossiq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				data-testid="record-deviation-save"
				:disabled="!canSave"
				@click="save">
				{{ t('dossiq', 'Record the deviation') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'

/** The shortest reason the endpoint accepts. */
const MIN_REASON = 20

export default {
	name: 'RecordDeviationDialog',

	components: { CnDialog, NcButton, NcSelect, NcTextArea },

	props: {
		/** The recommendation deviated from. */
		recommendationId: { type: String, required: true },
		/** The app-relative endpoint that records the deviation, e.g. `/api/lhs/override`. */
		endpoint: { type: String, required: true },
		/** The outcomes to choose from, as `{ value: label }`. */
		outcomes: { type: Object, default: () => ({}) },
	},

	emits: ['close'],

	data() {
		return {
			outcome: null,
			reason: '',
			busy: false,
			error: '',
		}
	},

	computed: {
		/** @spec openspec/specs/enforcement-lhs/spec.md */
		outcomeOptions() {
			return Object.entries(this.outcomes).map(([value, label]) => ({
				value,
				label: t('dossiq', label),
			}))
		},

		/** @spec openspec/specs/enforcement-lhs/spec.md */
		reasonHelp() {
			return t('dossiq', 'At least {count} characters.', { count: MIN_REASON })
		},

		/** @spec openspec/specs/enforcement-lhs/spec.md */
		canSave() {
			return (
				this.busy === false
				&& Boolean(this.outcome)
				&& this.reason.trim().length >= MIN_REASON
			)
		},
	},

	methods: {
		t,

		/**
		 * Record the deviation; the server checks the reason and the right to do it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/enforcement-lhs/spec.md
		 */
		async save() {
			if (!this.canSave) {
				return
			}

			this.busy = true
			this.error = ''
			try {
				await axios.post(generateUrl(`/apps/dossiq${this.endpoint}`), {
					recommendationId: this.recommendationId,
					intervention: this.outcome,
					justification: this.reason.trim(),
				})
				emit('cn:page:refresh')
				this.$emit('close')
			} catch (error) {
				this.error =
					error?.response?.data?.error
					|| t('dossiq', 'The deviation could not be recorded.')
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.record-deviation {
	display: flex;
	flex-direction: column;
	gap: 12px;
	min-width: 360px;

	&__note {
		margin: 0;
	}

	&__error {
		margin: 0;
		color: var(--color-error-text, var(--color-error));
	}
}
</style>
