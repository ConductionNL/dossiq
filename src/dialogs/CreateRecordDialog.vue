<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Create one record with values the manifest fixes, after the reader confirms.

  A notice on the page names what to create (the register, the schema and the
  values, `@subject.` tokens already filled by the banner); this dialog says
  what will happen, writes the record through OpenRegister and refreshes the
  page so the lists that show it pick it up. It decides nothing: the schema's
  own rules (its lifecycle, its validation) answer the write. Used for the
  board DqTender's "Rectificatie aanmaken", a draft corrigendum for the tender.

  @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
-->
<template>
	<CnDialog
		width="form"
		:name="t('dossiq', title)"
		data-testid="create-record-dialog"
		@closing="$emit('close')">
		<p v-if="text" class="create-record__text">
			{{ t('dossiq', text) }}
		</p>
		<p
			v-if="error"
			class="create-record__error"
			role="alert"
			data-testid="create-record-error">
			{{ error }}
		</p>
		<template #actions>
			<NcButton data-testid="create-record-cancel" @click="$emit('close')">
				{{ t('dossiq', 'Cancel') }}
			</NcButton>
			<NcButton
				data-testid="create-record-submit"
				:disabled="saving"
				variant="primary"
				@click="create">
				{{ saving ? t('dossiq', 'Creating …') : t('dossiq', confirmLabel) }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'

/** The signal every list on the page refetches on. */
const PAGE_REFRESH_CHANNEL = 'cn:page:refresh'

export default {
	name: 'CreateRecordDialog',

	components: { NcButton, CnDialog },

	props: {
		/** The register the record is written to. */
		register: { type: String, default: 'dossiq' },
		/** The schema of the record. */
		schema: { type: String, required: true },
		/** The values the record is created with. */
		values: { type: Object, default: () => ({}) },
		/** The dialog's heading, an English source string. */
		title: { type: String, default: 'Create a record' },
		/** What creating it does, an English source string. */
		text: { type: String, default: '' },
		/** The primary button's label, an English source string. */
		confirmLabel: { type: String, default: 'Create' },
		/** The confirmation shown once the record exists, an English source string. */
		successText: { type: String, default: 'Created' },
	},

	emits: ['close', 'done'],

	data() {
		return { saving: false, error: '' }
	},

	methods: {
		t,

		/**
		 * Write the record, tell the page, close.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
		 */
		async create() {
			this.saving = true
			this.error = ''
			try {
				const url = generateUrl(
					`/apps/openregister/api/objects/${encodeURIComponent(this.register)}/${encodeURIComponent(this.schema)}`,
				)
				const { data } = await axios.post(url, { ...this.values })
				showSuccess(t('dossiq', this.successText))
				emit(PAGE_REFRESH_CHANNEL, {})
				this.$emit('done', data)
				this.$emit('close')
			} catch (e) {
				this.error =
					e?.response?.data?.message
					|| t('dossiq', 'The record could not be created.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.create-record__text {
	margin-block-end: calc(var(--default-grid-baseline) * 2);
}

.create-record__error {
	color: var(--color-error-text);
}
</style>
