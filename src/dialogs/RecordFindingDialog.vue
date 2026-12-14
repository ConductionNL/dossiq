<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Record a finding on the case: a verdict its case type offers and the
  motivation for it.

  The dialog reads `GET /api/cases/{caseId}/findings` for the verdicts the
  case type declares (`findingVerdicts`) and posts the chosen one with its
  motivation to the same path. A finding is its own record on the case; it
  does not close the case, whose result is still picked at close.

  @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
-->
<template>
	<CnDialog
		width="form"
		:name="t('dossiq', 'Record finding')"
		data-testid="record-finding"
		@closing="$emit('close')">
		<div class="record-finding">
			<p v-if="loading" data-testid="record-finding-loading">
				{{ t('dossiq', 'Loading the verdicts of this case type …') }}
			</p>
			<p
				v-else-if="verdicts.length === 0 && error === ''"
				data-testid="record-finding-empty">
				{{ t('dossiq', 'This case type offers no verdicts to record.') }}
			</p>
			<template v-else-if="verdicts.length > 0">
				<NcSelect
					v-model="verdict"
					data-testid="record-finding-verdict"
					:inputLabel="t('dossiq', 'Verdict')"
					:options="verdicts"
					:reduce="(option) => option.key"
					label="label" />
				<NcTextArea
					v-model="motivation"
					data-testid="record-finding-motivation"
					:label="t('dossiq', 'Motivation')"
					resize="vertical" />
				<p class="record-finding__note">
					{{
						t(
							'dossiq',
							'The finding is kept on the case. You still pick the result when you close the case.',
						)
					}}
				</p>
			</template>
			<p
				v-if="error"
				class="record-finding__error"
				role="alert"
				data-testid="record-finding-error">
				{{ error }}
			</p>
		</div>
		<template #actions>
			<NcButton data-testid="record-finding-cancel" @click="$emit('close')">
				{{ t('dossiq', 'Cancel') }}
			</NcButton>
			<NcButton
				data-testid="record-finding-submit"
				:disabled="!canSubmit || saving"
				variant="primary"
				@click="submit">
				<template #icon>
					<Gavel :size="20" />
				</template>
				{{ saving ? t('dossiq', 'Saving …') : t('dossiq', 'Record') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import Gavel from 'vue-material-design-icons/Gavel.vue'

export default {
	name: 'RecordFindingDialog',

	components: { Gavel, NcButton, CnDialog, NcSelect, NcTextArea },

	props: {
		/** The case uuid the finding is recorded on. */
		caseId: { type: String, required: true },
		/** A verdict key to start with, e.g. the one picked on the overview card; ignored when the case type does not offer it. */
		initialVerdict: { type: String, default: '' },
	},

	emits: ['close', 'done'],

	data() {
		return {
			verdicts: [],
			verdict: null,
			motivation: '',
			loading: false,
			saving: false,
			error: '',
		}
	},

	computed: {
		/**
		 * Whether a verdict is chosen and a motivation written.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		canSubmit() {
			return this.verdict !== null && this.motivation.trim() !== ''
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		t,

		/**
		 * The case's findings route.
		 *
		 * @return {string}
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		url() {
			return generateUrl(
				`/apps/dossiq/api/cases/${encodeURIComponent(this.caseId)}/findings`,
			)
		},

		/**
		 * Read the verdicts the case type offers.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const { data } = await axios.get(this.url())
				this.verdicts = Array.isArray(data?.verdicts) ? data.verdicts : []
				if (
					this.verdict === null
					&& this.verdicts.some(
						(option) => option.key === this.initialVerdict,
					)
				) {
					this.verdict = this.initialVerdict
				}
			} catch (e) {
				this.verdicts = []
				this.error =
					e?.response?.data?.message
					|| t(
						'dossiq',
						'The verdicts of this case type could not be read.',
					)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Post the verdict and its motivation; a refusal stays in the dialog.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		async submit() {
			if (!this.canSubmit) {
				return
			}
			this.saving = true
			this.error = ''
			try {
				const { data } = await axios.post(this.url(), {
					verdict: this.verdict,
					motivation: this.motivation.trim(),
				})
				showSuccess(t('dossiq', 'Finding recorded.'))
				this.$emit('done', data)
				this.$emit('close')
			} catch (e) {
				this.error =
					e?.response?.data?.message
					|| t('dossiq', 'The finding could not be recorded.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.record-finding {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.record-finding__note {
	color: var(--color-text-maxcontrast);
}

.record-finding__error {
	color: var(--color-error-text);
}
</style>
